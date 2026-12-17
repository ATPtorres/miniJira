<?php
declare(strict_types=1);

/** Entrega in-app atomica. La clave persiste aunque el usuario borre el aviso. */
final class ReminderService
{
    public static function run(?DateTimeImmutable $today = null): int
    {
        $pdo = db();
        $lockName = 'minijira-reminders-'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,24);
        $lock = $pdo->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Ya hay una ejecucion de recordatorios activa');
        try {
            $today ??= new DateTimeImmutable('today');
            $tomorrow = $today->modify('+1 day')->format('Y-m-d');
            $emailEnabled = ReminderEmailService::enabled();
            $count = 0;
            $emails = [];
            foreach (self::candidates($tomorrow) as $reminder) {
                $count += (int) self::deliver(...$reminder);
                if ($emailEnabled) $emails[] = $reminder;
            }
            if ($emailEnabled) {
                ReminderEmailService::process($today->format('Y-m-d'), $tomorrow, self::candidates($today->format('Y-m-d')), $emails);
            }
            return $count;
        } finally {
            $stmt=$pdo->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->execute([$lockName]);
        }
    }

    private static function candidates(string $date): iterable
    {
        $pdo = db();
        $tasks = $pdo->prepare('SELECT t.*,p.title AS project_title FROM project_tasks t JOIN projects p ON p.id=t.project_id JOIN users u ON u.id=t.assigned_student_id
                WHERE t.due_date=? AND t.status IN ("todo","doing") AND t.deleted_at IS NULL AND p.deleted_at IS NULL AND u.is_active=1
                AND EXISTS(SELECT 1 FROM project_students ps WHERE ps.project_id=p.id AND ps.student_id=t.assigned_student_id)');
        $tasks->execute([$date]);
        foreach ($tasks as $task) {
            $projectId = (int) $task['project_id'];
            $studentId = (int) $task['assigned_student_id'];
            if (!Project::userCanAccess($projectId, $studentId)) continue;
            yield ["task:{$task['id']}:$studentId:$date", $studentId, 'task_deadline_reminder', 'Tarea vence mañana',
                "La tarea «{$task['title']}» de «{$task['project_title']}» vence el $date.", "projects/board.php?id=$projectId"];
        }
        $events = $pdo->prepare('SELECT e.* FROM project_events e JOIN projects p ON p.id=e.project_id WHERE e.event_date=? AND e.deleted_at IS NULL AND p.deleted_at IS NULL');
        $events->execute([$date]);
        foreach ($events as $event) {
            $projectId = (int) $event['project_id'];
            foreach (self::recipients($projectId) as $userId) {
                yield ["event:{$event['id']}:$userId:$date", $userId, 'event_deadline_reminder', 'Evento mañana',
                    "El evento «{$event['title']}» es el $date.", "projects/calendar.php?id=$projectId"];
            }
        }
        $projects = $pdo->prepare('SELECT id,title FROM projects WHERE end_date=? AND deleted_at IS NULL');
        $projects->execute([$date]);
        foreach ($projects as $project) {
            $projectId = (int) $project['id'];
            if (ProjectMetrics::forProject($projectId)['completed']) continue;
            foreach (self::recipients($projectId) as $userId) {
                yield ["project:$projectId:$userId:$date", $userId, 'project_deadline_reminder', 'Proyecto vence mañana',
                    "El proyecto «{$project['title']}» vence el $date.", "projects/dashboard.php?id=$projectId"];
            }
        }
    }

    private static function recipients(int $projectId): array
    {
        $stmt=db()->prepare('SELECT u.id FROM users u WHERE u.is_active=1 AND (u.id=(SELECT responsible_teacher_id FROM projects WHERE id=?) OR EXISTS(SELECT 1 FROM project_students ps WHERE ps.project_id=? AND ps.student_id=u.id))');
        $stmt->execute([$projectId,$projectId]);
        return array_values(array_filter(array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN)),fn($id)=>Project::userCanAccess($projectId,$id)));
    }

    private static function deliver(string $key,int $uid,string $type,string $title,string $message,string $link): bool
    {
        $projectId=Notification::projectFromLink($link);
        if ($projectId===null || !Project::userCanAccess($projectId,$uid)) return false;
        $pdo=db();
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('INSERT INTO notification_deliveries(dedupe_key,user_id) VALUES(?,?)');
            try { $stmt->execute([$key,$uid]); }
            catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) throw $e;
                $pdo->rollBack();
                return false;
            }
            Notification::create($uid,$type,$title,$message,$link);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
