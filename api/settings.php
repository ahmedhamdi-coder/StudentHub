<?php
require_once __DIR__ . '/helpers.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $statement = $pdo->prepare('SELECT student_name AS studentName, theme FROM settings WHERE user_id = :user_id');
    $statement->execute([':user_id' => $userId]);
    $settings = $statement->fetch();
    if (!$settings) {
        $settings = ['studentName' => '', 'theme' => 'light'];
        $insert = $pdo->prepare('INSERT INTO settings (user_id, student_name, theme) VALUES (:user_id, :name, :theme)');
        $insert->execute([':user_id' => $userId, ':name' => '', ':theme' => 'light']);
    }
    respond(['success' => true, 'settings' => $settings]);
}

requireCsrf();
$data = readJson();
$name = cleanText($data, 'studentName', 50);
$theme = cleanText($data, 'theme', 10);
if (!in_array($theme, ['light','dark'], true)) respond(['success' => false, 'message' => 'Choose a valid theme.'], 422);

$statement = $pdo->prepare('UPDATE settings SET student_name = :name, theme = :theme WHERE user_id = :user_id');
$statement->execute([':name' => $name, ':theme' => $theme, ':user_id' => $userId]);
respond(['success' => true, 'message' => 'Settings saved.']);
