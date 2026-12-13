<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');

$requestedLoginPath = (string) ($_GET['studenthub_login'] ?? '');
$loginLocation = 'login.html';
if (str_starts_with($requestedLoginPath, '/')
  && !str_starts_with($requestedLoginPath, '//')
  && preg_match('~^/(?:[^?#]*?/)?login\.html$~i', $requestedLoginPath)) {
  $loginLocation = $requestedLoginPath;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId < 1) {
  header('Location: ' . $loginLocation, true, 302);
    exit;
}

$statement = $pdo->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
$statement->execute([':id' => $userId]);
if (!$statement->fetchColumn()) {
    unset($_SESSION['user_id'], $_SESSION['csrf_token']);
    session_regenerate_id(true);
  header('Location: ' . $loginLocation, true, 302);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="StudentHub is a personal dashboard for managing university tasks, courses, schedules, and exams.">
  <title>StudentHub</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="css/responsive.css">
</head>
<body>
  <div class="app-shell" id="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Primary navigation">
      <div class="sidebar-top">
        <a class="brand" href="#dashboard" data-page-link="dashboard" aria-label="StudentHub dashboard">
          <span class="brand-mark" aria-hidden="true">S</span>
          <span class="brand-name">StudentHub</span>
        </a>
        <button class="icon-button sidebar-close" id="sidebar-close" type="button" aria-label="Close navigation">×</button>
      </div>

      <p class="nav-label">Workspace</p>
      <nav class="primary-nav">
        <a class="nav-link active" href="#dashboard" data-page-link="dashboard" aria-current="page"><span class="nav-icon" aria-hidden="true">⌂</span><span>Dashboard</span></a>
        <a class="nav-link" href="#tasks" data-page-link="tasks"><span class="nav-icon" aria-hidden="true">✓</span><span>Tasks</span></a>
        <a class="nav-link" href="#courses" data-page-link="courses"><span class="nav-icon" aria-hidden="true">▦</span><span>Courses</span></a>
        <a class="nav-link" href="#schedule" data-page-link="schedule"><span class="nav-icon" aria-hidden="true">◷</span><span>Schedule</span></a>
        <a class="nav-link" href="#exams" data-page-link="exams"><span class="nav-icon" aria-hidden="true">!</span><span>Exams</span></a>
        <a class="nav-link" href="#settings" data-page-link="settings"><span class="nav-icon" aria-hidden="true">⚙</span><span>Settings</span></a>
      </nav>

      <div class="sidebar-footer"><span data-sidebar-name>My Workspace</span><button class="button secondary logout-button" id="logout-button" type="button">Log out</button></div>
    </aside>

    <div class="sidebar-overlay" id="sidebar-overlay" aria-hidden="true"></div>

    <main class="main-content">
      <header class="mobile-header">
        <button class="icon-button" id="menu-button" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">☰</button>
        <strong>StudentHub</strong>
      </header>

      <section class="page active" id="dashboard-page" data-page="dashboard">
        <header class="page-header"><div><h1>Dashboard</h1><p data-today>Today</p></div></header>
        <section class="stats-grid" aria-label="Academic summary">
          <article class="stat-card"><div class="stat-top"><div class="stat-icon blue" aria-hidden="true">✓</div></div><h2 data-stat="tasks">0</h2><p>Total tasks</p></article>
          <article class="stat-card"><div class="stat-top"><div class="stat-icon purple" aria-hidden="true">▦</div></div><h2 data-stat="courses">0</h2><p>Active courses</p></article>
          <article class="stat-card"><div class="stat-top"><div class="stat-icon green" aria-hidden="true">◷</div></div><h2 data-stat="classes">0</h2><p>Weekly classes</p></article>
          <article class="stat-card"><div class="stat-top"><div class="stat-icon orange" aria-hidden="true">!</div></div><h2 data-stat="exams">0</h2><p>Upcoming exams</p></article>
        </section>
        <div class="dashboard-grid">
          <section class="panel" aria-labelledby="recent-heading"><div class="panel-header"><h2 id="recent-heading">Upcoming work</h2></div><div class="panel-content" id="dashboard-upcoming"><div class="empty-state"><div><strong>No upcoming work</strong><span>Add tasks or exams to see them here.</span></div></div></div></section>
          <section class="panel" aria-labelledby="progress-heading"><div class="panel-header"><h2 id="progress-heading">Progress</h2></div><div class="panel-content"><div class="progress-row"><div class="progress-item"><div class="progress-label"><span>Task completion</span><strong data-progress-label="tasks">0%</strong></div><div class="progress-track" role="progressbar" aria-label="Task completion" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="progress-fill" data-progress="tasks"></div></div></div><div class="progress-item"><div class="progress-label"><span>Course workload</span><strong data-progress-label="courses">0%</strong></div><div class="progress-track course-progress" role="progressbar" aria-label="Course workload" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="progress-fill" data-progress="courses"></div></div></div></div></div></section>
        </div>
      </section>

      <section class="page" id="tasks-page" data-page="tasks">
        <header class="page-header"><div><h1>Tasks</h1><p>Organize assignments and priorities</p></div><button class="button primary" type="button" data-open-modal="task">+ Add task</button></header>
        <section class="panel"><div class="panel-header"><h2>My tasks</h2><div class="filter-group"><label class="sr-only" for="task-search">Search tasks</label><input id="task-search" class="compact-input" type="search" maxlength="60" placeholder="Search tasks"><label class="sr-only" for="task-sort">Sort tasks</label><select id="task-sort" class="compact-select"><option value="due">Sort: Due date</option><option value="priority">Sort: Priority</option><option value="newest">Sort: Newest</option><option value="title">Sort: Title</option></select><label class="sr-only" for="task-filter">Filter tasks</label><select id="task-filter" class="compact-select"><option value="all">All</option><option value="pending">Pending</option><option value="completed">Completed</option></select></div></div><div class="panel-content"><div id="tasks-list" class="record-list"></div></div></section>
      </section>

      <section class="page" id="courses-page" data-page="courses">
        <header class="page-header"><div><h1>Courses</h1><p>Keep track of your enrolled courses</p></div><button class="button primary" type="button" data-open-modal="course">+ Add course</button></header>
        <section class="panel"><div class="panel-header"><h2>My courses</h2></div><div class="panel-content"><div id="courses-list" class="course-grid"></div></div></section>
      </section>

      <section class="page" id="schedule-page" data-page="schedule">
        <header class="page-header"><div><h1>Weekly Schedule</h1><p>Plan classes throughout the week</p></div><button class="button primary" type="button" data-open-modal="schedule">+ Add class</button></header>
        <section class="schedule-panel panel"><div class="schedule-grid" id="schedule-grid"></div></section>
      </section>

      <section class="page" id="exams-page" data-page="exams">
        <header class="page-header"><div><h1>Exams &amp; Deadlines</h1><p>Never miss an important date</p></div><button class="button primary" type="button" data-open-modal="exam">+ Add exam</button></header>
        <section class="panel"><div class="panel-header"><h2>Upcoming dates</h2></div><div class="panel-content"><div id="exams-list" class="record-list"></div></div></section>
      </section>

      <section class="page" id="settings-page" data-page="settings">
        <header class="page-header"><div><h1>Settings</h1><p>Personalize your StudentHub experience</p></div></header>
        <section class="panel settings-panel"><div class="panel-header"><h2>Preferences</h2></div><div class="panel-content"><form id="settings-form" novalidate><div class="form-grid"><div class="form-field"><label for="student-name">Student name</label><input id="student-name" name="studentName" type="text" maxlength="50" autocomplete="name" placeholder="Your name"></div><div class="form-field"><label for="theme-select">Appearance</label><select id="theme-select" name="theme"><option value="light">Light</option><option value="dark">Dark</option></select></div></div><div class="form-actions"><button class="button primary" type="submit">Save settings</button></div><p class="form-error" id="settings-error" role="alert"></p></form></div></section>
      </section>
    </main>
  </div>

  <dialog class="modal" id="record-modal" aria-labelledby="modal-title">
    <form method="dialog" id="record-form" novalidate>
      <div class="modal-header"><h2 id="modal-title">Add record</h2><button class="icon-button modal-close" type="button" data-close-modal aria-label="Close dialog">×</button></div>
      <div class="modal-body" id="modal-fields"></div>
      <p class="form-error" id="record-error" role="alert"></p>
      <div class="modal-actions"><button class="button secondary" type="button" data-close-modal>Cancel</button><button class="button primary" id="modal-submit" type="submit">Save</button></div>
    </form>
  </dialog>

  <dialog class="modal confirm-modal" id="confirm-modal" aria-labelledby="confirm-title">
    <div class="confirm-content"><div class="confirm-icon" aria-hidden="true">!</div><h2 id="confirm-title">Delete record?</h2><p id="confirm-message">This action cannot be undone.</p><div class="modal-actions"><button class="button secondary" type="button" id="confirm-cancel">Cancel</button><button class="button danger" type="button" id="confirm-delete">Delete</button></div></div>
  </dialog>

  <div class="toast-region" id="toast-region" aria-live="polite" aria-atomic="true"></div>

  <script src="js/utils.js"></script>
  <script src="js/storage.js"></script>
  <script src="js/tasks.js"></script>
  <script src="js/courses.js"></script>
  <script src="js/schedule.js"></script>
  <script src="js/exams.js"></script>
  <script src="js/dashboard.js"></script>
  <script src="js/app.js"></script>
</body>
</html>
