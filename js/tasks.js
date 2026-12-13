// Tasks module: Fetch API replaces LocalStorage for every task operation.
const Tasks = (() => {
  let cachedTasks = [];
  const priorityRank = { High: 0, Medium: 1, Low: 2 };

  async function getAll(filter = "all") {
    const data = await StorageManager.request(`api/tasks.php?filter=${encodeURIComponent(filter)}`);
    cachedTasks = data.tasks || [];
    return cachedTasks;
  }

  async function create(task) {
    return StorageManager.request("api/tasks.php?method=create", { method: "POST", body: task });
  }

  async function update(id, updates) {
    return StorageManager.request("api/tasks.php?method=update", { method: "POST", body: { id, ...updates } });
  }

  async function remove(id) {
    return StorageManager.request("api/tasks.php?method=delete", { method: "POST", body: { id } });
  }

  async function toggleCompleted(id) {
    return StorageManager.request("api/tasks.php?method=toggle", { method: "POST", body: { id } });
  }

  // Today's date as YYYY-MM-DD in the browser's local time zone.
  function todayISO() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
  }

  function isOverdue(task, today = todayISO()) {
    return !task.completed && Boolean(task.dueDate) && task.dueDate < today;
  }

  // Search and sorting run in the browser on the tasks already loaded from the API.
  function applyViewOptions(tasks) {
    const query = (document.querySelector("#task-search")?.value || "").trim().toLowerCase();
    const sort = document.querySelector("#task-sort")?.value || "due";
    const result = query ? tasks.filter((task) => `${task.title} ${task.category}`.toLowerCase().includes(query)) : tasks.slice();
    const dueKey = (task) => task.dueDate || "9999-12-31";

    if (sort === "priority") result.sort((a, b) => (priorityRank[a.priority] ?? 1) - (priorityRank[b.priority] ?? 1) || dueKey(a).localeCompare(dueKey(b)));
    else if (sort === "newest") result.sort((a, b) => b.id - a.id);
    else if (sort === "title") result.sort((a, b) => a.title.localeCompare(b.title));
    return result;
  }

  function draw(tasks, filter) {
    const list = document.querySelector("#tasks-list");
    if (!list) return;

    const visible = applyViewOptions(tasks);
    if (visible.length === 0) {
      const searching = Boolean((document.querySelector("#task-search")?.value || "").trim());
      const hint = searching ? "No task matches your search." : filter === "all" ? "Add your first task to get started." : "Try choosing a different filter.";
      list.innerHTML = `<div class="empty-state"><div><strong>No tasks found</strong><span>${hint}</span></div></div>`;
      return;
    }

    const today = todayISO();
    list.innerHTML = visible.map((task) => {
      const overdue = isOverdue(task, today);
      return `
      <article class="record-card ${task.completed ? "completed" : ""} ${overdue ? "overdue" : ""}">
        <button class="check-button ${task.completed ? "checked" : ""}" type="button" data-task-toggle="${task.id}" aria-label="${task.completed ? "Mark task pending" : "Mark task complete"}" aria-pressed="${task.completed}">${task.completed ? "✓" : ""}</button>
        <div class="record-main"><h3>${escapeHTML(task.title)}</h3><p>${task.dueDate ? `Due ${escapeHTML(task.dueDate)}` : "No due date"} · ${escapeHTML(task.priority || "Medium")} priority</p><span class="badge ${task.priority === "High" ? "danger" : task.priority === "Low" ? "warning" : ""}">${escapeHTML(task.category || "General")}</span>${overdue ? ' <span class="badge danger overdue-badge">Overdue</span>' : ""}</div>
        <div class="record-actions"><button class="icon-button" type="button" data-task-edit="${task.id}" aria-label="Edit ${escapeHTML(task.title)}">✎</button><button class="icon-button" type="button" data-task-delete="${task.id}" aria-label="Delete ${escapeHTML(task.title)}">×</button></div>
      </article>`;
    }).join("");
  }

  async function render(filter = "all") {
    const list = document.querySelector("#tasks-list");
    if (!list) return;
    let tasks;
    try { tasks = await getAll(filter); }
    catch (error) { list.innerHTML = `<div class="empty-state"><div><strong>Could not load tasks</strong><span>${escapeHTML(error.message)}</span></div></div>`; return; }
    draw(tasks, filter);
  }

  function init() {
    const filterSelect = document.querySelector("#task-filter");
    filterSelect.addEventListener("change", (event) => render(event.target.value));
    document.querySelector("#task-search")?.addEventListener("input", () => draw(cachedTasks, filterSelect.value));
    document.querySelector("#task-sort")?.addEventListener("change", () => draw(cachedTasks, filterSelect.value));
  }

  return { getAll, create, update, remove, toggleCompleted, render, init, isOverdue };
})();
