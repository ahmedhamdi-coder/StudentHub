<?php
// This file opens the SQLite database with PDO and creates tables automatically.
// A PDO object represents the database connection used by every API endpoint.

declare(strict_types=1);

// Dates ("today", upcoming exams) are calculated in the student's timezone.
date_default_timezone_set(getenv('STUDENTHUB_TIMEZONE') ?: 'Africa/Cairo');

// Security headers: block MIME sniffing, clickjacking, referrer leaks, and any script not served by this site.
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

$sessionLifetime = 60 * 60 * 24 * 30;
ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');

session_set_cookie_params([
    'lifetime' => $sessionLifetime,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)) ?: dirname(__DIR__);
$configuredDatabaseDirectory = getenv('STUDENTHUB_DATA_DIR');
$databaseDirectory = $configuredDatabaseDirectory !== false && trim($configuredDatabaseDirectory) !== ''
    ? $configuredDatabaseDirectory
    : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . '.studenthub-data';
$databaseDirectory = rtrim($databaseDirectory, DIRECTORY_SEPARATOR);

if (!is_dir($databaseDirectory) && !mkdir($databaseDirectory, 0700, true) && !is_dir($databaseDirectory)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Private database directory is unavailable. Make the folder next to your web folder writable, or set the STUDENTHUB_DATA_DIR environment variable to another writable folder outside the web root.']);
    exit;
}

$databaseDirectory = realpath($databaseDirectory) ?: $databaseDirectory;
$normalizedDocumentRoot = rtrim($documentRoot, DIRECTORY_SEPARATOR);
$normalizedDatabaseDirectory = rtrim($databaseDirectory, DIRECTORY_SEPARATOR);
if (DIRECTORY_SEPARATOR === '\\') {
    $normalizedDocumentRoot = strtolower($normalizedDocumentRoot);
    $normalizedDatabaseDirectory = strtolower($normalizedDatabaseDirectory);
}
if ($normalizedDatabaseDirectory === $normalizedDocumentRoot || str_starts_with($normalizedDatabaseDirectory . DIRECTORY_SEPARATOR, $normalizedDocumentRoot . DIRECTORY_SEPARATOR)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Database storage must be outside the web document root.']);
    exit;
}

$databaseFile = $databaseDirectory . DIRECTORY_SEPARATOR . 'studenthub.sqlite';
$legacyDatabaseFiles = [
    dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.studenthub-data' . DIRECTORY_SEPARATOR . 'studenthub.sqlite',
    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'studenthub.sqlite'
];
if (!is_file($databaseFile)) {
    foreach ($legacyDatabaseFiles as $legacyDatabaseFile) {
        if (is_file($legacyDatabaseFile)) {
            if (!rename($legacyDatabaseFile, $databaseFile)) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Existing database could not be moved to private storage.']);
                exit;
            }
            break;
        }
    }
}
if (is_file($databaseFile)) {
    @chmod($databaseFile, 0600);
}

try {
    $pdo = new PDO('sqlite:' . $databaseFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    // CREATE TABLE IF NOT EXISTS makes the app ready on a fresh installation.
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        user_id INTEGER PRIMARY KEY,
        student_name TEXT NOT NULL DEFAULT '',
        theme TEXT NOT NULL DEFAULT 'light',
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS tasks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        title TEXT NOT NULL,
        due_date TEXT,
        priority TEXT NOT NULL,
        category TEXT NOT NULL,
        completed INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        code TEXT NOT NULL,
        credits INTEGER NOT NULL DEFAULT 0,
        instructor TEXT NOT NULL DEFAULT '',
        progress INTEGER NOT NULL DEFAULT 0,
        color TEXT NOT NULL DEFAULT '#3158d4',
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS schedule_entries (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        course TEXT NOT NULL,
        day TEXT NOT NULL,
        location TEXT NOT NULL DEFAULT '',
        start_time TEXT NOT NULL,
        end_time TEXT NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS exams (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        title TEXT NOT NULL,
        course TEXT NOT NULL DEFAULT '',
        date TEXT NOT NULL,
        time TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // Failed login attempts per email + IP address, used to slow down password guessing.
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        attempt_key TEXT PRIMARY KEY,
        failures INTEGER NOT NULL DEFAULT 0,
        last_failure INTEGER NOT NULL DEFAULT 0,
        locked_until INTEGER NOT NULL DEFAULT 0
    )");

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_tasks_user ON tasks(user_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_courses_user ON courses(user_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_schedule_user ON schedule_entries(user_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_exams_user ON exams(user_id)');
} catch (PDOException $exception) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}
