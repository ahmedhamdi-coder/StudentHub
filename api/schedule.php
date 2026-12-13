<?php
require_once __DIR__ . '/helpers.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $statement = $pdo->prepare("SELECT id, course, day, location, start_time AS startTime, end_time AS endTime FROM schedule_entries WHERE user_id = :user_id ORDER BY CASE day WHEN 'Sunday' THEN 1 WHEN 'Monday' THEN 2 WHEN 'Tuesday' THEN 3 WHEN 'Wednesday' THEN 4 WHEN 'Thursday' THEN 5 WHEN 'Friday' THEN 6 WHEN 'Saturday' THEN 7 END, start_time");
    $statement->execute([':user_id' => $userId]);
    respond(['success' => true, 'schedule' => $statement->fetchAll()]);
}

requireCsrf();
$data = readJson();
$method = $_GET['method'] ?? '';
$days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($method, ['create','update'], true)) {
    $id = (int) ($data['id'] ?? 0);
    $course = cleanText($data, 'course', 150);
    $day = cleanText($data, 'day', 20);
    $location = cleanText($data, 'location', 120);
    $startTime = cleanText($data, 'startTime', 5);
    $endTime = cleanText($data, 'endTime', 5);
    if ($course === '' || !in_array($day, $days, true) || $startTime === '' || $endTime === '' || $endTime <= $startTime) respond(['success' => false, 'message' => 'Enter a valid course, day, and time range.'], 422);

    if ($method === 'create') {
        $statement = $pdo->prepare('INSERT INTO schedule_entries (user_id, course, day, location, start_time, end_time) VALUES (:user_id, :course, :day, :location, :start_time, :end_time)');
        $statement->execute([':user_id' => $userId, ':course' => $course, ':day' => $day, ':location' => $location, ':start_time' => $startTime, ':end_time' => $endTime]);
        respond(['success' => true, 'message' => 'Class added.', 'id' => (int) $pdo->lastInsertId()]);
    }
    if ($id < 1) respond(['success' => false, 'message' => 'Invalid class ID.'], 422);
    $statement = $pdo->prepare('UPDATE schedule_entries SET course = :course, day = :day, location = :location, start_time = :start_time, end_time = :end_time WHERE id = :id AND user_id = :user_id');
    $statement->execute([':course' => $course, ':day' => $day, ':location' => $location, ':start_time' => $startTime, ':end_time' => $endTime, ':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Class was not found.'], 404);
    respond(['success' => true, 'message' => 'Class updated.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'delete') {
    $id = (int) ($data['id'] ?? 0);
    $statement = $pdo->prepare('DELETE FROM schedule_entries WHERE id = :id AND user_id = :user_id');
    $statement->execute([':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Class was not found.'], 404);
    respond(['success' => true, 'message' => 'Class deleted.']);
}
respond(['success' => false, 'message' => 'Unknown schedule operation.'], 404);
