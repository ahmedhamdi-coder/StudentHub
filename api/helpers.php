<?php
// Shared response and authentication helpers keep the endpoints simple.

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respond(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function readJson(): array {
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function cleanText(array $data, string $key, int $maxLength = 255): string {
    $value = trim((string) ($data[$key] ?? ''));
    return mb_strlen($value) > $maxLength ? mb_substr($value, 0, $maxLength) : $value;
}

function requireLogin(): int {
    if (empty($_SESSION['user_id'])) {
        respond(['success' => false, 'message' => 'Please log in first.'], 401);
    }

    global $pdo;
    $userId = (int) $_SESSION['user_id'];
    $statement = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
    $statement->execute([':id' => $userId]);
    if (!$statement->fetchColumn()) {
        unset($_SESSION['user_id'], $_SESSION['csrf_token']);
        session_regenerate_id(true);
        respond(['success' => false, 'message' => 'Please log in first.'], 401);
    }

    return $userId;
}

function requireCsrf(): void {
    $data = readJson();
    $token = (string) ($data['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        respond(['success' => false, 'message' => 'Invalid security token. Refresh the page and try again.'], 403);
    }
}

function ensureCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
