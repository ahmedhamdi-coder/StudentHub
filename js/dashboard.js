// Dashboard module obtains calculated statistics from the PHP API.
const Dashboard = (() => {

  async function render() {
    let data;
    try { data = await StorageManager.request("api/dashboard.php"); }
    catch (error) { return; }
    const stats = data.stats;
    document.querySelector('[data-stat="tasks"]').textContent = stats.tasks;
    document.querySelector('[data-stat="courses"]').textContent = stats.courses;
    document.querySelector('[data-stat="classes"]').textContent = stats.classes;
    document.querySelector('[data-stat="exams"]').textContent = stats.exams;
    setProgress("tasks", stats.taskProgress);
    setProgress("courses", stats.courseProgress);
    document.querySelector("[data-today]").textContent = new Intl.DateTimeFormat(undefined, { weekday: "long", month: "long", day: "numeric" }).format(new Date());

    const container = document.querySelector("#dashboard-upcoming");
    if (!data.upcoming.length) {
      container.innerHTML = `<div class="empty-state"><div><strong>No upcoming work</strong><span>Add tasks or exams to see them here.</span></div></div>`;
      return;
    }
    container.innerHTML = `<div class="record-list">${data.upcoming.map((item) => `<article class="record-card"><div class="check-button" aria-hidden="true">${item.type === "Task" ? "✓" : "!"}</div><div class="record-main"><h3>${escapeHTML(item.title)}</h3><p>${escapeHTML(item.date)}${item.time ? ` at ${escapeHTML(item.time)}` : ""}</p><span class="badge">${escapeHTML(item.type)}</span></div></article>`).join("")}</div>`;
  }

  function setProgress(type, value) {
    const fill = document.querySelector(`[data-progress="${type}"]`);
    const track = fill.parentElement;
    const label = document.querySelector(`[data-progress-label="${type}"]`);
    fill.style.width = `${value}%`;
    track.setAttribute("aria-valuenow", String(value));
    label.textContent = `${value}%`;
  }

  return { render };
})();
