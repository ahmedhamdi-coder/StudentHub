<?php
// Registration, login, logout, and session status are implemented here.

require_once __DIR__ . '/helpers.php';

$action = $_GET['action'] ?? '';

// Login throttling: after MAX_LOGIN_FAILURES wrong passwords the email + IP pair is locked for LOGIN_LOCK_SECONDS.
const MAX_LOGIN_FAILURES = 5;
const LOGIN_LOCK_SECONDS = 120;
const LOGIN_FAILURE_WINDOW = 900;

function loginAttemptKey(string $email): string {
    return hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'session') {
    if (empty($_SESSION['user_id'])) {
        respond(['success' => true, 'authenticated' => false, 'csrf_token' => ensureCsrfToken()]);
    }

    $statement = $pdo->prepare('SELECT id, name, email FROM users WHERE id = :id LIMIT 1');
    $statement->execute([':id' => (int) $_SESSION['user_id']]);
    $user = $statement->fetch();

    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['csrf_token']);
        session_regenerate_id(true);
        respond(['success' => true, 'authenticated' => false, 'csrf_token' => ensureCsrfToken()]);
    }

    respond(['success' => true, 'authenticated' => true, 'user' => $user, 'csrf_token' => ensureCsrfToken()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'register') {
    requireCsrf();
    $data = readJson();
    $name = cleanText($data, 'name', 50);
    $email = strtolower(cleanText($data, 'email', 120));
    $password = (string) ($data['password'] ?? '');
    $passwordConfirmation = (string) ($data['password_confirmation'] ?? '');

    if ($name === '' || $email === '' || $password === '' || $passwordConfirmation === '') {
        respond(['success' => false, 'message' => 'Name, email, password, and password confirmation are required.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['success' => false, 'message' => 'Enter a valid email address.'], 422);
    }
    if (strlen($password) < 8) {
        respond(['success' => false, 'message' => 'Password must contain at least 8 characters.'], 422);
    }
    if (!hash_equals($password, $passwordConfirmation)) {
        respond(['success' => false, 'message' => 'The passwords do not match.'], 422);
    }

    $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $check->execute([':email' => $email]);
    if ($check->fetch()) {
        respond(['success' => false, 'message' => 'An account with this email already exists.'], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :password_hash) ON CONFLICT(email) DO NOTHING');
        $insert->execute([':name' => $name, ':email' => $email, ':password_hash' => $passwordHash]);
        if ($insert->rowCount() === 0) {
            $pdo->rollBack();
            respond(['success' => false, 'message' => 'An account with this email already exists.'], 409);
        }

        $userId = (int) $pdo->lastInsertId();
        $settings = $pdo->prepare('INSERT INTO settings (user_id, student_name, theme) VALUES (:user_id, :name, :theme)');
        $settings->execute([':user_id' => $userId, ':name' => $name, ':theme' => 'light']);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        respond(['success' => false, 'message' => 'Registration could not be completed. Please try again.'], 500);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    respond(['success' => true, 'message' => 'Registration successful.', 'user' => ['id' => $userId, 'name' => $name, 'email' => $email], 'csrf_token' => ensureCsrfToken()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'login') {
    requireCsrf();
    $data = readJson();
    $email = strtolower(cleanText($data, 'email', 120));
    $password = (string) ($data['password'] ?? '');

    if ($email === '' || $password === '') {
        respond(['success' => false, 'message' => 'Email and password are required.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['success' => false, 'message' => 'Enter a valid email address.'], 422);
    }

    $attemptKey = loginAttemptKey($email);
    $now = time();
    $pdo->prepare('DELETE FROM login_attempts WHERE last_failure < :old AND locked_until < :now')->execute([':old' => $now - 86400, ':now' => $now]);

    $lookup = $pdo->prepare('SELECT failures, last_failure, locked_until FROM login_attempts WHERE attempt_key = :key');
    $lookup->execute([':key' => $attemptKey]);
    $attempt = $lookup->fetch();
    if ($attempt && (int) $attempt['locked_until'] > $now) {
        $wait = (int) $attempt['locked_until'] - $now;
        header('Retry-After: ' . $wait);
        respond(['success' => false, 'message' => "Too many failed attempts. Try again in {$wait} seconds.", 'retry_after' => $wait], 429);
    }

    $statement = $pdo->prepare('SELECT id, name, email, password_hash FROM users WHERE email = :email LIMIT 1');
    $statement->execute([':email' => $email]);
    $user = $statement->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $failures = ($attempt && $now - (int) $attempt['last_failure'] < LOGIN_FAILURE_WINDOW) ? (int) $attempt['failures'] + 1 : 1;
        $lockedUntil = $failures >= MAX_LOGIN_FAILURES ? $now + LOGIN_LOCK_SECONDS : 0;
        $record = $pdo->prepare('INSERT INTO login_attempts (attempt_key, failures, last_failure, locked_until) VALUES (:key, :failures, :now, :locked)
            ON CONFLICT(attempt_key) DO UPDATE SET failures = :failures, last_failure = :now, locked_until = :locked');
        $record->execute([':key' => $attemptKey, ':failures' => $lockedUntil ? 0 : $failures, ':now' => $now, ':locked' => $lockedUntil]);
        if ($lockedUntil) {
            header('Retry-After: ' . LOGIN_LOCK_SECONDS);
            respond(['success' => false, 'message' => 'Too many failed attempts. Try again in ' . LOGIN_LOCK_SECONDS . ' seconds.', 'retry_after' => LOGIN_LOCK_SECONDS], 429);
        }
        respond(['success' => false, 'message' => 'The email or password is incorrect.'], 401);
    }

    $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = :key')->execute([':key' => $attemptKey]);

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    respond(['success' => true, 'message' => 'Login successful.', 'user' => ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email']], 'csrf_token' => ensureCsrfToken()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'logout') {
    requireCsrf();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);
    }
    session_destroy();
    respond(['success' => true, 'message' => 'You have been logged out.']);
}

respond(['success' => false, 'message' => 'Unknown authentication action.'], 404);
