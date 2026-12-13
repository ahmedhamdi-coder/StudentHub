<?php
require_once __DIR__ . '/helpers.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $filter = $_GET['filter'] ?? 'all';
    $sql = 'SELECT id, title, due_date AS dueDate, priority, category, completed FROM tasks WHERE user_id = :user_id';
    if ($filter === 'pending') $sql .= ' AND completed = 0';
    if ($filter === 'completed') $sql .= ' AND completed = 1';
    $sql .= ' ORDER BY (due_date IS NULL), due_date ASC, id DESC';
    $statement = $pdo->prepare($sql);
    $statement->execute([':user_id' => $userId]);
    $tasks = $statement->fetchAll();
    foreach ($tasks as &$task) $task['completed'] = (bool) $task['completed'];
    respond(['success' => true, 'tasks' => $tasks]);
}

requireCsrf();
$data = readJson();
$method = $_GET['method'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'create') {
    $title = cleanText($data, 'title', 150);
    $category = cleanText($data, 'category', 80) ?: 'General';
    $priority = cleanText($data, 'priority', 20);
    $dueDate = cleanText($data, 'dueDate', 10);
    if ($title === '' || !in_array($priority, ['Low', 'Medium', 'High'], true)) respond(['success' => false, 'message' => 'A title and valid priority are required.'], 422);
    if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) respond(['success' => false, 'message' => 'Enter a valid due date.'], 422);
    $statement = $pdo->prepare('INSERT INTO tasks (user_id, title, due_date, priority, category) VALUES (:user_id, :title, :due_date, :priority, :category)');
    $statement->execute([':user_id' => $userId, ':title' => $title, ':due_date' => $dueDate ?: null, ':priority' => $priority, ':category' => $category]);
    respond(['success' => true, 'message' => 'Task added.', 'id' => (int) $pdo->lastInsertId()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'update') {
    $id = (int) ($data['id'] ?? 0);
    $title = cleanText($data, 'title', 150);
    $category = cleanText($data, 'category', 80) ?: 'General';
    $priority = cleanText($data, 'priority', 20);
    $dueDate = cleanText($data, 'dueDate', 10);
    if ($id < 1 || $title === '' || !in_array($priority, ['Low', 'Medium', 'High'], true)) respond(['success' => false, 'message' => 'Invalid task data.'], 422);
    if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) respond(['success' => false, 'message' => 'Enter a valid due date.'], 422);
    $statement = $pdo->prepare('UPDATE tasks SET title = :title, due_date = :due_date, priority = :priority, category = :category WHERE id = :id AND user_id = :user_id');
    $statement->execute([':title' => $title, ':due_date' => $dueDate ?: null, ':priority' => $priority, ':category' => $category, ':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Task was not found.'], 404);
    respond(['success' => true, 'message' => 'Task updated.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'toggle') {
    $id = (int) ($data['id'] ?? 0);
    if ($id < 1) respond(['success' => false, 'message' => 'Invalid task ID.'], 422);
    $statement = $pdo->prepare('UPDATE tasks SET completed = CASE WHEN completed = 1 THEN 0 ELSE 1 END WHERE id = :id AND user_id = :user_id');
    $statement->execute([':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Task was not found.'], 404);
    respond(['success' => true, 'message' => 'Task status updated.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $method === 'delete') {
    $id = (int) ($data['id'] ?? 0);
    if ($id < 1) respond(['success' => false, 'message' => 'Invalid task ID.'], 422);
    $statement = $pdo->prepare('DELETE FROM tasks WHERE id = :id AND user_id = :user_id');
    $statement->execute([':id' => $id, ':user_id' => $userId]);
    if ($statement->rowCount() === 0) respond(['success' => false, 'message' => 'Task was not found.'], 404);
    respond(['success' => true, 'message' => 'Task deleted.']);
}

respond(['success' => false, 'message' => 'Unknown tasks operation.'], 404);
