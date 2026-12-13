# StudentHub Full-Stack Migration

StudentHub now uses PHP 8+, SQLite, PDO, PHP sessions, and the JavaScript Fetch API.
The existing HTML, CSS, and JavaScript dashboard design is preserved.

## Project Structure

- `index.php` - authenticated dashboard entry point
- `index.html` - compatibility redirect to the protected PHP dashboard
- `css/` - existing visual and responsive styles
- `js/` - vanilla JavaScript modules (`utils.js` holds shared helpers such as `escapeHTML`)
- `api/` - PHP JSON endpoints
- `config/database.php` - SQLite connection, schema creation, and session cookie settings
- SQLite database - created or migrated to a private directory outside the web document root
- `assets/` - images and icons
- `tests/` - API and UI test suites

## Run with PHP's Built-in Server

1. Install PHP 8 or newer.
2. Enable `pdo_sqlite` and `sqlite3` in `php.ini`.
3. Open a terminal in the `web` folder that contains `StudentHub`.
4. Run:

```powershell
php -S 127.0.0.1:8000 -t .
```

5. Open `http://127.0.0.1:8000/StudentHub/login.html` (or `http://127.0.0.1:8000/StudentHub/`). The PHP dashboard entry point is `index.php`. Do not use Live Server or `file://`.

## Run with XAMPP

1. Install XAMPP with PHP 8+.
2. Copy this project into `C:\xampp\htdocs\StudentHub`.
3. Open `C:\xampp\php\php.ini` and ensure these lines are enabled:

```ini
extension=pdo_sqlite
extension=sqlite3
```

4. Start Apache from the XAMPP Control Panel.
5. Open `http://localhost/StudentHub/`.

## Database

The SQLite file is stored in `.studenthub-data/studenthub.sqlite` beside the `web` folder, outside its document root. On first API request after this update, an existing `.studenthub-data/studenthub.sqlite` under `web` (or `StudentHub/database/studenthub.sqlite`) is moved there without recreating the database. Set `STUDENTHUB_DATA_DIR` to use another private writable directory outside the web root.

The tables are created in `config/database.php` when a PHP endpoint is first accessed:

- `users`
- `settings`
- `tasks`
- `courses`
- `schedule_entries`
- `exams`

## Beginner PHP Concepts

- **PDO** is the connection object used to communicate with SQLite.
- **Prepared statements** use placeholders such as `:user_id`. SQLite substitutes values safely, preventing SQL injection.
- **PHP sessions** store the logged-in user ID using a secure cookie.
- **password_hash()** creates a one-way password hash.
- **password_verify()** compares a typed password with a stored hash.
- **CSRF tokens** ensure a mutating POST request came from the StudentHub page.
- **Fetch API** sends JSON requests from JavaScript to the PHP endpoints.
- **Foreign keys** ensure settings and records are deleted when their user is deleted.

## Authentication

Create an account on the login screen. Each account receives its own tasks, courses, schedule, exams, and settings.

## Separate Authentication Page

Authentication is not embedded in the dashboard:

- `login.html` contains registration and login.
- `js/auth.js` manages authentication page interactions.
- `index.php` checks the PHP session before returning dashboard markup.
- `index.html` redirects to the protected PHP entry point; unauthenticated requests are redirected to `login.html`.
- Logout redirects to `login.html`.

When Login is kept in a sibling `Login` folder on the same host, its API lookup falls back to `../StudentHub/api/`; the dashboard target is derived from the resolved API root. Keep both folders under the same PHP host so the browser sends the same PHP session cookie. The standard Login page inside `StudentHub` continues to use its local relative paths.

## API Files

- `api/auth.php` - session, registration, login, and logout
- `api/tasks.php` - task CRUD and completion status
- `api/courses.php` - course CRUD
- `api/schedule.php` - weekly class CRUD
- `api/exams.php` - exam/deadline CRUD
- `api/settings.php` - student name and theme settings
- `api/dashboard.php` - dashboard statistics and upcoming work

## Testing Checklist

1. Register a new account.
2. Logout and log back in.
3. Add, edit, complete, filter, and delete tasks.
4. Add, edit, and delete courses.
5. Add, edit, and delete schedule classes.
6. Add, edit, and delete exams/deadlines.
7. Reload the browser and confirm SQLite data persists.
8. Save dark mode and confirm it returns after login/reload.
9. Try invalid form values and confirm clear errors are shown.

## Security

- **Login throttling:** after 5 wrong passwords the email + IP pair is locked for 2 minutes (HTTP 429 with `Retry-After`). Attempts are stored in the `login_attempts` table.
- **Security headers:** `config/database.php` sends `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, and a Content-Security-Policy that only allows scripts served by this site. The static `login.html` gets the first three from `.htaccess` on Apache; PHP's built-in server only adds headers to PHP responses.
- **Apache:** `.htaccess` files block directory listing and direct access to `config/`, `tests/`, and `.md/.sql/.sqlite` files.
- Set `STUDENTHUB_TIMEZONE` (default `Africa/Cairo`) to change how "today" is calculated on the server.

## Tasks page

The Tasks page has a search box (title or category), sorting (due date, priority, newest, title), and a red **Overdue** highlight for unfinished tasks whose due date has passed.

## Tests

See `tests/README.md`. Run `python tests/api_test.py` (50 checks) and `cd tests && npm install && node ui_test.js` (35 checks) while the PHP server is running.

## Backup

The original frontend-only project was copied to:

`E:\CIS-MU\1- term\StudentHub_frontend_backup_2026-12-13`
