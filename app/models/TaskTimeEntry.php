<?php
declare(strict_types=1);

final class TaskTimeEntry
{
    public static function forTask(int $taskId, ?int $studentId = null): array
    {
        $sql = 'SELECT e.*, CONCAT(u.first_name, " ", u.last_name) AS student_name FROM task_time_entries e JOIN users u ON u.id=e.student_id WHERE e.task_id=?';
        $params = [$taskId];
        if ($studentId !== null) { $sql .= ' AND e.student_id=?'; $params[] = $studentId; }
        $sql .= ' ORDER BY e.work_date, e.id';
        $q = db()->prepare($sql); $q->execute($params); return $q->fetchAll();
    }
    public static function totalMinutes(int $taskId, ?int $studentId = null): int
    {
        $sql = 'SELECT COALESCE(SUM(minutes),0) FROM task_time_entries WHERE task_id=?'; $params = [$taskId];
        if ($studentId !== null) { $sql .= ' AND student_id=?'; $params[] = $studentId; }
        $q = db()->prepare($sql); $q->execute($params); return (int) $q->fetchColumn();
    }
    public static function save(int $taskId, int $studentId, string $date, int $minutes, string $note): void
    {
        if ($minutes < 1 || $minutes > 1440) throw new InvalidArgumentException('El tiempo debe estar entre 1 y 1440 minutos.');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('La fecha no es válida.');
        $today = new DateTimeImmutable('today');
        if ($d > $today) throw new InvalidArgumentException('No puedes registrar tiempo en una fecha futura.');
        $range = db()->prepare('SELECT p.start_date, p.end_date FROM project_tasks t JOIN projects p ON p.id=t.project_id WHERE t.id=? AND t.deleted_at IS NULL AND p.deleted_at IS NULL');
        $range->execute([$taskId]); $project = $range->fetch();
        if (!$project) throw new InvalidArgumentException('La tarea no está disponible.');
        if ($date < $project['start_date'] || $date > $project['end_date']) {
            throw new InvalidArgumentException('La fecha debe estar dentro del periodo del proyecto.');
        }
        $q = db()->prepare('INSERT INTO task_time_entries (task_id,student_id,work_date,minutes,note) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE minutes=VALUES(minutes), note=VALUES(note)');
        $q->execute([$taskId, $studentId, $date, $minutes, $note !== '' ? mb_substr($note, 0, 500) : null]);
    }
    public static function delete(int $id, int $studentId): void
    { $q = db()->prepare('DELETE FROM task_time_entries WHERE id=? AND student_id=?'); $q->execute([$id, $studentId]); }
}
