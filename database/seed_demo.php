<?php
declare(strict_types=1);

/** Carga un entorno demostrativo completo para MiniJira. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$sessionPath = dirname(__DIR__) . '/storage/sessions';
if (!is_dir($sessionPath)) { mkdir($sessionPath, 0775, true); }
ini_set('session.save_path', $sessionPath);
require __DIR__ . '/../app/bootstrap.php';

$pdo = db();
$roleIds = [];
foreach ($pdo->query('SELECT id, code FROM roles') as $role) {
    $roleIds[$role['code']] = (int) $role['id'];
}

function demoUser(string $role, string $first, string $last, string $email): int {
    $existing = User::findByEmail($email);
    if ($existing !== null) return (int) $existing['id'];
    return User::create([
        'role_code' => $role,
        'first_name' => $first,
        'last_name' => $last,
        'email' => $email,
        'password_hash' => password_hash('Demo.2026!', password_algo()),
    ]);
}

$teachers = [
    ['Ana', 'Torres'], ['Carlos', 'Mendoza'], ['Lucia', 'Vargas'], ['Diego', 'Rojas'], ['Mariana', 'Flores'],
    ['Jorge', 'Quispe'], ['Paola', 'Herrera'], ['Ricardo', 'Soto'], ['Veronica', 'Medina'], ['Hector', 'Salazar'],
];
$students = [
    ['Sofia', 'Arce'], ['Mateo', 'Lopez'], ['Valentina', 'Mamani'], ['Nicolas', 'Paredes'], ['Camila', 'Guzman'],
    ['Andres', 'Nina'], ['Daniela', 'Choque'], ['Martin', 'Aguilar'], ['Fernanda', 'Cruz'], ['Javier', 'Ramos'],
    ['Carla', 'Rivera'], ['Bruno', 'Alvarez'], ['Natalia', 'Sanchez'], ['Kevin', 'Condori'], ['Elena', 'Castro'],
    ['Pablo', 'Mendez'], ['Gabriela', 'Morales'], ['Ivan', 'Villegas'], ['Andrea', 'Navarro'], ['Samuel', 'Rios'],
    ['Maria', 'Cabrera'], ['Luis', 'Valdez'], ['Paula', 'Arias'], ['Diego', 'Caceres'], ['Rocio', 'Lima'],
    ['Marco', 'Pinto'], ['Elisa', 'Molina'], ['Renzo', 'Serrano'], ['Ariana', 'Vega'], ['Tomas', 'Lara'],
    ['Isabel', 'Ramos'], ['Felipe', 'Mora'], ['Noelia', 'Bravo'], ['Oscar', 'Tito'], ['Julia', 'Ponce'],
    ['Raul', 'Siles'], ['Claudia', 'Ayala'], ['Esteban', 'Rocha'], ['Milena', 'Tapia'], ['Gonzalo', 'Suarez'],
    ['Laura', 'Miranda'], ['Cristian', 'Peña'], ['Silvia', 'Bautista'], ['Adrian', 'Cortez'], ['Beatriz', 'Mendoza'],
    ['Cesar', 'Ortiz'], ['Alejandra', 'Paz'], ['Mario', 'Calle'], ['Patricia', 'Leon'], ['David', 'Espinoza'],
];

$teacherIds = [];
foreach ($teachers as $index => [$first, $last]) {
    $teacherIds[] = demoUser('docente', $first, $last, sprintf('docente%02d@demo.local', $index + 1));
}
$studentIds = [];
foreach ($students as $index => [$first, $last]) {
    $studentIds[] = demoUser('estudiante', $first, $last, sprintf('estudiante%02d@demo.local', $index + 1));
}

$adminId = (int) $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code='admin' ORDER BY u.id LIMIT 1")->fetchColumn();
$today = new DateTimeImmutable('today', new DateTimeZone((string) config('app.timezone', 'America/La_Paz')));
$subjects = ['Ingenieria de Software', 'Bases de Datos', 'Programacion Web', 'Redes de Computadoras', 'Analisis de Sistemas', 'Arquitectura de Software', 'Seguridad Informatica', 'Inteligencia Artificial', 'Gestion de Proyectos', 'Sistemas Distribuidos'];
$projectThemes = ['Plataforma de gestion academica', 'Panel de indicadores para estudiantes'];
$taskTemplates = [
    ['Levantamiento de requisitos', 'todo', 'high', 3],
    ['Diseño de interfaz y prototipo', 'todo', 'medium', 6],
    ['Implementación del módulo principal', 'doing', 'urgent', 10],
    ['Pruebas unitarias y correcciones', 'doing', 'high', 14],
    ['Entrega para revisión docente', 'review', 'high', 1],
    ['Documentación final', 'done', 'medium', -3],
];

$classStmt = $pdo->prepare('INSERT INTO classrooms (external_code, subject, career, semester_number, group_name, period, teacher_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
$memberStmt = $pdo->prepare('INSERT INTO classroom_members (classroom_id, student_id, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_active=1');

foreach ($teacherIds as $index => $teacherId) {
    $code = sprintf('DEMO-%02d-2026', $index + 1);
    $findClass = $pdo->prepare('SELECT id FROM classrooms WHERE external_code=?');
    $findClass->execute([$code]);
    $classId = (int) $findClass->fetchColumn();
    if ($classId === 0) {
        $classStmt->execute([$code, $subjects[$index], 'Ingeniería de Sistemas', 5 + ($index % 3), 'Grupo ' . chr(65 + ($index % 3)), '2026-II', $teacherId]);
        $classId = (int) $pdo->lastInsertId();
    }
    $groupStudents = array_slice($studentIds, $index * 5, 5);
    foreach ($groupStudents as $studentId) $memberStmt->execute([$classId, $studentId]);

    foreach ($projectThemes as $projectIndex => $theme) {
        $projectTitle = $theme . ' — ' . $subjects[$index] . ' ' . ($projectIndex + 1);
        $projectFind = $pdo->prepare('SELECT id FROM projects WHERE title=? AND classroom_id=?');
        $projectFind->execute([$projectTitle, $classId]);
        $projectId = (int) $projectFind->fetchColumn();
        if ($projectId === 0) {
            $projectId = Project::create([
                'title' => $projectTitle,
                'description' => 'Proyecto demostrativo para practicar planificación, desarrollo colaborativo y seguimiento de entregas.',
                'objectives' => 'Aplicar el contenido de la asignatura, documentar decisiones y entregar un producto funcional.',
                'start_date' => $today->modify('-14 days')->format('Y-m-d'),
                'end_date' => $today->modify('45 days')->format('Y-m-d'),
                'responsible_teacher_id' => $teacherId,
                'created_by_id' => $adminId,
                'classroom_id' => $classId,
            ], $groupStudents);
        }

        $eventCheck = $pdo->prepare('SELECT id FROM project_events WHERE project_id=? AND title=?');
        $eventTitle = 'Revisión de avance ' . ($projectIndex + 1);
        $eventCheck->execute([$projectId, $eventTitle]);
        if (!(int) $eventCheck->fetchColumn()) {
            $event = $pdo->prepare('INSERT INTO project_events (project_id, title, description, event_date, event_time, event_type, created_by_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $event->execute([$projectId, $eventTitle, 'Sesión de revisión de los avances del equipo.', $today->modify('+' . (8 + $projectIndex * 7) . ' days')->format('Y-m-d'), '10:00:00', 'milestone', $teacherId]);
        }

        foreach ($taskTemplates as $taskIndex => [$title, $status, $priority, $days]) {
            $taskTitle = $title . ' — Entrega ' . ($projectIndex + 1);
            $taskFind = $pdo->prepare('SELECT id FROM project_tasks WHERE project_id=? AND title=?');
            $taskFind->execute([$projectId, $taskTitle]);
            $taskId = (int) $taskFind->fetchColumn();
            $studentId = $groupStudents[($taskIndex + $projectIndex) % count($groupStudents)];
            if ($taskId === 0) {
                $insertTask = $pdo->prepare('INSERT INTO project_tasks (project_id, title, description, assigned_student_id, points, priority, status, due_date, grade_result, grade_comment) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $grade = $status === 'done' ? 92 : null;
                $gradeComment = $status === 'done' ? 'Excelente entrega: cumple los criterios técnicos y está bien documentada.' : null;
                $insertTask->execute([$projectId, $taskTitle, 'Actividad del proyecto con criterios de calidad, evidencia y seguimiento del equipo.', $studentId, 10 + ($taskIndex * 2), $priority, $status, $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d'), $grade, $gradeComment]);
                $taskId = (int) $pdo->lastInsertId();
            }

            $commentFind = $pdo->prepare('SELECT id FROM project_comments WHERE task_id=? AND parent_id IS NULL LIMIT 1');
            $commentFind->execute([$taskId]);
            $commentId = (int) $commentFind->fetchColumn();
            if ($commentId === 0) {
                $comment = $pdo->prepare('INSERT INTO project_comments (project_id, task_id, parent_id, author_id, body, is_anonymous, visibility) VALUES (?, ?, NULL, ?, ?, 0, "project")');
                $comment->execute([$projectId, $taskId, $teacherId, 'Revisen los criterios de entrega y registren los avances antes de la fecha límite.']);
                $commentId = (int) $pdo->lastInsertId();
                $reply = $pdo->prepare('INSERT INTO project_comments (project_id, task_id, parent_id, author_id, body, is_anonymous, visibility) VALUES (?, ?, ?, ?, ?, 0, "project")');
                $reply->execute([$projectId, $taskId, $commentId, $studentId, 'Entendido. Ya organicé las actividades y compartiré el avance con el equipo.']);
            }
        }
        ProjectMetrics::record($projectId);
    }
}

echo "Datos demo cargados: 10 docentes, 50 estudiantes, 10 clases, 20 proyectos y 120 tareas.\n";
