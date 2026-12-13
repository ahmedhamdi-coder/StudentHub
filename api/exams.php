<?php
require_once __DIR__ . '/helpers.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $statement = $pdo->prepare('SELECT id, title, course, date, time FROM exams WHERE user_id = :user_id ORDER BY date ASC, time ASC');
    $statement->execute([':user_id' => $userId]);
    respond(['success' => true, 'exams' => $statement->fetchAll()]);
}

requireCsrf();
$data = readJson();
$method = $_GET['method'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($method, ['create','update'], true)) {
    $id = (int) ($data['id'] ?? 0);
    $title = cleanText($data, 'title', 150);
    $course = cleanText($data, 'course', 150);
    $date = cleanText($data, 'date', 10);
    $time = cleanText($data, 'time', 5);
    if ($title === '' || $date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) respond(['success' => false, 'message' => 'Enter a title and valid date.'], 422);
    if ($time !== '' && !preg_match('/^\d{2}:\d{2}$/', $time)) respond(['success' => false, 'message' => 'Enter a valid time.'], 422);

    if ($method === 'create') {
        $statement = $pdo->prepare('INSERT INTO exams (user_id, title, course, date, time) VALUES (:user_id, :title, :course, :date, :time)');
        $statement->execute([':user_id' => $userId, ':title' => $title, ':course' => $course, ':date' => $date, ':time' => $time ?: null]);
        respond(['success' => true, 'message' => 'Exam or deadline added.', 'id' => (int) $pdo->lastInsertId()]);
    }
    if ($id < 1) respond(['success' => false, 'message' => 'Invalid exam ID.'], 422);
    $statement = $pdo->prepare('UPDATE exams SET title = :title, course = :course, date = :date, time = :time WHERE id = :id AND user_id = :user_id');
    $statement->execute([':title' => $title, ':course' => $course, ':date' => $date, ':time' => $time ?: null, ':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Exam or deadline was not found.'], 404);
    respond(['success' => true, 'message' => 'Exam or deadline updated.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'delete') {
    $id = (int) ($data['id'] ?? 0);
    $statement = $pdo->prepare('DELETE FROM exams WHERE id = :id AND user_id = :user_id');
    $statement->execute([':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Exam or deadline was not found.'], 404);
    respond(['success' => true, 'message' => 'Exam or deadline deleted.']);
}
respond(['success' => false, 'message' => 'Unknown exams operation.'], 404);
