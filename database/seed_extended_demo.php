<?php
declare(strict_types=1);

/** Amplía los datos de demostración con 20 docentes, 100 estudiantes y sus proyectos. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$sessionPath = dirname(__DIR__) . '/storage/sessions';
if (!is_dir($sessionPath)) mkdir($sessionPath, 0775, true);
ini_set('session.save_path', $sessionPath);
require __DIR__ . '/../app/bootstrap.php';

function extendedDemoUser(string $role, string $first, string $last, string $email): int {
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

$pdo = db();
$teacherNames = [
    ['Patricia','Molina'], ['Alvaro','Castillo'], ['Mónica','Nava'], ['Eduardo','Crespo'], ['Karina','Mora'],
    ['Sergio','Velasco'], ['Ruth','Camacho'], ['Nelson','Ibañez'], ['Teresa','Villarroel'], ['Fabian','Montes'],
    ['Ximena','Orellana'], ['Ramiro','Cossio'], ['Liliana','Zeballos'], ['Hugo','Barrientos'], ['Diana','Aguirre'],
    ['Mauricio','Beltran'], ['Susana','Ledezma'], ['Roberto','Arandia'], ['Martha','Torrico'], ['Gilberto','Poma'],
];
$studentFirst = ['Abigail','Boris','Cintia','Dario','Erika','Fabio','Grecia','Hernan','Ines','Josue','Kiara','Leonardo','Melisa','Nestor','Olga','Pedro','Quenia','Rodrigo','Sabrina','Thiago'];
$studentLast = ['Aponte','Blanco','Cespedes','Delgado','Escobar','Fernandez','Galindo','Huanca','Iriarte','Jimenez'];
$careers = ['Ingeniería de Sistemas','Ingeniería Informática','Administración de Empresas','Contaduría Pública','Diseño Gráfico','Ingeniería Comercial','Comunicación Social','Ingeniería Industrial'];
$subjects = ['Desarrollo de Aplicaciones','Modelado de Datos','Gestión Ágil','Programación Orientada a Objetos','Experiencia de Usuario','Calidad de Software','Análisis de Negocios','Infraestructura Tecnológica'];
$taskTemplates = [
    ['Plan de trabajo y alcance', 'todo', 'high', 4],
    ['Investigación y referencias', 'todo', 'medium', 7],
    ['Construcción del prototipo', 'doing', 'urgent', 11],
    ['Integración de funcionalidades', 'doing', 'high', 16],
    ['Entrega parcial para revisión', 'review', 'high', 2],
    ['Informe y presentación final', 'done', 'medium', -4],
];
$today = new DateTimeImmutable('today', new DateTimeZone((string) config('app.timezone', 'America/La_Paz')));

$teacherIds = [];
foreach ($teacherNames as $offset => [$first, $last]) {
    $teacherIds[] = extendedDemoUser('docente', $first, $last, sprintf('docente%02d@demo.local', $offset + 11));
}
$studentIds = [];
for ($i = 0; $i < 100; $i++) {
    $studentIds[] = extendedDemoUser(
        'estudiante',
        $studentFirst[$i % count($studentFirst)],
        $studentLast[intdiv($i, count($studentFirst))],
        sprintf('estudiante%03d@demo.local', $i + 51)
    );
}
$adminId = (int) $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code='admin' ORDER BY u.id LIMIT 1")->fetchColumn();
$classInsert = $pdo->prepare('INSERT INTO classrooms (external_code, subject, career, semester_number, group_name, period, teacher_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
$memberInsert = $pdo->prepare('INSERT INTO classroom_members (classroom_id, student_id, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_active=1');

foreach ($teacherIds as $index => $teacherId) {
    $code = sprintf('AMPL-%02d-2026', $index + 1);
    $findClass = $pdo->prepare('SELECT id FROM classrooms WHERE external_code=?');
    $findClass->execute([$code]);
    $classId = (int) $findClass->fetchColumn();
    $career = $careers[$index % count($careers)];
    $subject = $subjects[$index % count($subjects)];
    $semester = ($index % 8) + 1;
    $group = 'Grupo ' . chr(65 + ($index % 4));
    if ($classId === 0) {
        $classInsert->execute([$code, $subject, $career, $semester, $group, '2026-II', $teacherId]);
        $classId = (int) $pdo->lastInsertId();
    }
    $members = array_slice($studentIds, $index * 5, 5);
    foreach ($members as $studentId) $memberInsert->execute([$classId, $studentId]);

    for ($projectNumber = 1; $projectNumber <= 2; $projectNumber++) {
        $title = ($projectNumber === 1 ? 'Solución digital colaborativa' : 'Caso aplicado de innovación') . " — $career — $group";
        $findProject = $pdo->prepare('SELECT id FROM projects WHERE title=? AND classroom_id=?');
        $findProject->execute([$title, $classId]);
        $projectId = (int) $findProject->fetchColumn();
        if ($projectId === 0) {
            $projectId = Project::create([
                'title' => $title,
                'description' => "Proyecto interdisciplinario de $subject para el $semester.º semestre.",
                'objectives' => 'Planificar, desarrollar, validar y presentar una solución aplicable al contexto profesional.',
                'start_date' => $today->modify('-18 days')->format('Y-m-d'),
                'end_date' => $today->modify('58 days')->format('Y-m-d'),
                'responsible_teacher_id' => $teacherId,
                'created_by_id' => $adminId,
                'classroom_id' => $classId,
            ], $members);
        }
        foreach ($taskTemplates as $taskIndex => [$taskName, $status, $priority, $days]) {
            $titleTask = "$taskName — Fase $projectNumber";
            $findTask = $pdo->prepare('SELECT id FROM project_tasks WHERE project_id=? AND title=?');
            $findTask->execute([$projectId, $titleTask]);
            $taskId = (int) $findTask->fetchColumn();
            $studentId = $members[($taskIndex + $projectNumber) % 5];
            if ($taskId === 0) {
                $insertTask = $pdo->prepare('INSERT INTO project_tasks (project_id, title, description, assigned_student_id, points, priority, status, due_date, grade_result, grade_comment) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $grade = $status === 'done' ? 88 + ($index % 10) : null;
                $feedback = $status === 'done' ? 'Entrega aprobada. Se valoró la claridad, la evidencia y la calidad del resultado.' : null;
                $insertTask->execute([$projectId, $titleTask, 'Actividad programada con entregables, responsable asignado y criterios de revisión.', $studentId, 10 + $taskIndex * 3, $priority, $status, $today->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d'), $grade, $feedback]);
                $taskId = (int) $pdo->lastInsertId();
            }
            $checkComment = $pdo->prepare('SELECT id FROM project_comments WHERE task_id=? AND parent_id IS NULL LIMIT 1');
            $checkComment->execute([$taskId]);
            if (!(int) $checkComment->fetchColumn()) {
                $comment = $pdo->prepare('INSERT INTO project_comments (project_id, task_id, parent_id, author_id, body, is_anonymous, visibility) VALUES (?, ?, NULL, ?, ?, 0, "project")');
                $comment->execute([$projectId, $taskId, $teacherId, 'Recuerden adjuntar evidencia del avance y comunicar cualquier bloqueo con anticipación.']);
                $rootId = (int) $pdo->lastInsertId();
                $reply = $pdo->prepare('INSERT INTO project_comments (project_id, task_id, parent_id, author_id, body, is_anonymous, visibility) VALUES (?, ?, ?, ?, ?, 0, "project")');
                $reply->execute([$projectId, $taskId, $rootId, $studentId, 'Avance registrado. El equipo está revisando los puntos pendientes para la siguiente entrega.']);
            }
        }
        ProjectMetrics::record($projectId);
    }
}

echo "Poblado extendido listo: 20 docentes, 100 estudiantes, 20 clases, 40 proyectos y 240 tareas adicionales.\n";
