<?php
declare(strict_types=1);

/** Canal de correo del proceso de recordatorios, ejecutado bajo su candado de base de datos. */
final class ReminderEmailService
{
    public static function enabled(): bool
    {
        return MailService::driver() === 'smtp'
            && filter_var(getenv('SISTEMA_REMINDER_EMAIL_ENABLED') !== false
                ? getenv('SISTEMA_REMINDER_EMAIL_ENABLED')
                : config('mail.reminders_enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function process(string $today, string $tomorrow, iterable $dueToday, array $dueTomorrow): void
    {
        $pdo = db();
        // El candado implica que una fila aún en «sending» pertenece a una ejecución interrumpida.
        $pdo->exec("UPDATE reminder_emails SET status='unconfirmed' WHERE status='sending'");
        $expire = $pdo->prepare("UPDATE reminder_emails SET status='skipped', retry_at=NULL
            WHERE due_date < ? AND (status='pending' OR (status='error' AND retry_at IS NOT NULL))");
        $expire->execute([$today]);
        $enqueue = $pdo->prepare('INSERT INTO reminder_emails(dedupe_key,user_id,due_date) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE dedupe_key=dedupe_key');
        foreach ($dueTomorrow as [$key, $userId]) {
            $enqueue->execute([$key, $userId, $tomorrow]);
        }
        $ready = $pdo->prepare("SELECT dedupe_key FROM reminder_emails WHERE due_date BETWEEN ? AND ?
            AND (status='pending' OR (status='error' AND retry_at<=NOW()))");
        $ready->execute([$today, $tomorrow]);
        $keys = array_fill_keys($ready->fetchAll(PDO::FETCH_COLUMN), true);
        if (!$keys) return;

        $claim = $pdo->prepare("UPDATE reminder_emails SET status='sending', attempts=attempts+1
            WHERE dedupe_key=? AND (status='pending' OR (status='error' AND retry_at<=NOW()))");
        $finish = $pdo->prepare("UPDATE reminder_emails SET status=?,
            retry_at=IF(?=1 AND attempts<3, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NULL),
            sent_at=IF(?=1, NOW(), NULL) WHERE dedupe_key=? AND status='sending'");
        $attempted = 0;
        $deadline = microtime(true) + 20;
        foreach ([$dueToday, $dueTomorrow] as $reminders) {
            foreach ($reminders as [$key, $userId, , $title, $message, $link]) {
                if (!isset($keys[$key])) continue;
                if ($attempted >= 20 || microtime(true) >= $deadline) return;
                $claim->execute([$key]);
                if (!$claim->rowCount()) continue;
                $attempted++;
                self::send($key, $userId, $title, $message, $link, $finish);
            }
        }
    }

    private static function send(string $key, int $userId, string $title, string $message, string $link, PDOStatement $finish): void
    {
        $status = 'skipped';
        $retry = false;
        try {
            $projectId = Notification::projectFromLink($link);
            $user = User::findById($userId);
            $email = (string) ($user['email'] ?? '');
            if ($projectId !== null && !empty($user['is_active']) && Project::userCanAccess($projectId, $userId)
                && filter_var($email, FILTER_VALIDATE_EMAIL)
                && !preg_match('/(?:^|[@.])(?:localhost|local|test|invalid|example)$/i', $email)) {
                $subject = match ($title) {
                    'Tarea vence mañana' => 'Recordatorio de tarea',
                    'Evento mañana' => 'Recordatorio de evento',
                    default => 'Recordatorio de proyecto',
                };
                MailService::sendReminder($email, $subject, $message, base_url($link));
                $status = 'sent';
            }
        } catch (MailDeliveryUncertainException $e) {
            $status = 'unconfirmed';
            log_error("Correo de recordatorio $key sin confirmación SMTP.", 'reminders.log');
        } catch (RuntimeException $e) {
            $status = 'error';
            $retry = !($e instanceof SmtpRejectedException) || $e->getCode() < 500;
            $detail = $e instanceof SmtpRejectedException ? ' SMTP ' . $e->getCode() : '';
            log_error("No se pudo enviar el recordatorio $key.$detail", 'reminders.log');
        }
        $finish->execute([$status, (int) $retry, (int) ($status === 'sent'), $key]);
    }
}
