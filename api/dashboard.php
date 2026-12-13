<?php
require_once __DIR__ . '/helpers.php';
$userId = requireLogin();

$taskCount = $pdo->prepare('SELECT COUNT(*) AS count FROM tasks WHERE user_id = :user_id');
$taskCount->execute([':user_id' => $userId]);
$tasksTotal = (int) $taskCount->fetch()['count'];

$completed = $pdo->prepare('SELECT COUNT(*) AS count FROM tasks WHERE user_id = :user_id AND completed = 1');
$completed->execute([':user_id' => $userId]);
$tasksCompleted = (int) $completed->fetch()['count'];

$courseCount = $pdo->prepare('SELECT COUNT(*) AS count FROM courses WHERE user_id = :user_id');
$courseCount->execute([':user_id' => $userId]);
$coursesTotal = (int) $courseCount->fetch()['count'];

$courseProgress = $pdo->prepare('SELECT COALESCE(AVG(progress), 0) AS average FROM courses WHERE user_id = :user_id');
$courseProgress->execute([':user_id' => $userId]);
$courseAverage = (int) round((float) $courseProgress->fetch()['average']);

$scheduleCount = $pdo->prepare('SELECT COUNT(*) AS count FROM schedule_entries WHERE user_id = :user_id');
$scheduleCount->execute([':user_id' => $userId]);
$classesTotal = (int) $scheduleCount->fetch()['count'];

$today = date('Y-m-d');
$upcomingExamCount = $pdo->prepare("SELECT COUNT(*) AS count FROM exams WHERE user_id = :user_id AND date >= :today");
$upcomingExamCount->execute([':user_id' => $userId, ':today' => $today]);
$examsUpcoming = (int) $upcomingExamCount->fetch()['count'];

$taskUpcoming = $pdo->prepare("SELECT id, title, due_date AS date, 'Task' AS type, '' AS time FROM tasks WHERE user_id = :user_id AND completed = 0 AND due_date IS NOT NULL AND due_date >= :today ORDER BY due_date ASC LIMIT 5");
$taskUpcoming->execute([':user_id' => $userId, ':today' => $today]);
$tasksUpcoming = $taskUpcoming->fetchAll();

$examUpcoming = $pdo->prepare("SELECT id, title, date, 'Exam' AS type, COALESCE(time, '') AS time FROM exams WHERE user_id = :user_id AND date >= :today ORDER BY date ASC, time ASC LIMIT 5");
$examUpcoming->execute([':user_id' => $userId, ':today' => $today]);
$exams = $examUpcoming->fetchAll();

$upcoming = array_merge($tasksUpcoming, $exams);
usort($upcoming, function(array $a, array $b): int {
    return strcmp(($a['date'] ?? '') . ($a['time'] ?? ''), ($b['date'] ?? '') . ($b['time'] ?? ''));
});
$upcoming = array_slice($upcoming, 0, 5);

respond([
    'success' => true,
    'stats' => [
        'tasks' => $tasksTotal,
        'courses' => $coursesTotal,
        'classes' => $classesTotal,
        'exams' => $examsUpcoming,
        'taskProgress' => $tasksTotal ? (int) round(($tasksCompleted / $tasksTotal) * 100) : 0,
        'courseProgress' => $courseAverage
    ],
    'upcoming' => $upcoming
]);
