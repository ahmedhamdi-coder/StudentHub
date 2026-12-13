<?php
require_once __DIR__ . '/helpers.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $statement = $pdo->prepare('SELECT id, name, code, credits, instructor, progress, color FROM courses WHERE user_id = :user_id ORDER BY id DESC');
    $statement->execute([':user_id' => $userId]);
    respond(['success' => true, 'courses' => $statement->fetchAll()]);
}

requireCsrf();
$data = readJson();
$method = $_GET['method'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'create') {
    $name = cleanText($data, 'name', 150);
    $code = cleanText($data, 'code', 30);
    $credits = filter_var($data['credits'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 30]]);
    $progress = filter_var($data['progress'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $instructor = cleanText($data, 'instructor', 120);
    $color = cleanText($data, 'color', 20);
    if ($name === '' || $code === '' || $credits === false || $progress === false) respond(['success' => false, 'message' => 'Enter a valid course name, code, credits, and progress.'], 422);
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) $color = '#3158d4';
    $statement = $pdo->prepare('INSERT INTO courses (user_id, name, code, credits, instructor, progress, color) VALUES (:user_id, :name, :code, :credits, :instructor, :progress, :color)');
    $statement->execute([':user_id' => $userId, ':name' => $name, ':code' => $code, ':credits' => $credits, ':instructor' => $instructor, ':progress' => $progress, ':color' => $color]);
    respond(['success' => true, 'message' => 'Course added.', 'id' => (int) $pdo->lastInsertId()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'update') {
    $id = (int) ($data['id'] ?? 0);
    $name = cleanText($data, 'name', 150);
    $code = cleanText($data, 'code', 30);
    $credits = filter_var($data['credits'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 30]]);
    $progress = filter_var($data['progress'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $instructor = cleanText($data, 'instructor', 120);
    $color = cleanText($data, 'color', 20);
    if ($id < 1 || $name === '' || $code === '' || $credits === false || $progress === false) respond(['success' => false, 'message' => 'Invalid course data.'], 422);
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) $color = '#3158d4';
    $statement = $pdo->prepare('UPDATE courses SET name = :name, code = :code, credits = :credits, instructor = :instructor, progress = :progress, color = :color WHERE id = :id AND user_id = :user_id');
    $statement->execute([':name' => $name, ':code' => $code, ':credits' => $credits, ':instructor' => $instructor, ':progress' => $progress, ':color' => $color, ':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Course was not found.'], 404);
    respond(['success' => true, 'message' => 'Course updated.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'delete') {
    $id = (int) ($data['id'] ?? 0);
    $statement = $pdo->prepare('DELETE FROM courses WHERE id = :id AND user_id = :user_id');
    $statement->execute([':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Course was not found.'], 404);
    respond(['success' => true, 'message' => 'Course deleted.']);
}
respond(['success' => false, 'message' => 'Unknown courses operation.'], 404);
