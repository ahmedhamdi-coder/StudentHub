// Schedule module: Fetch API replaces LocalStorage for weekly classes.
const Schedule = (() => {
  const days = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
  let cachedSchedule = [];

  async function getAll() {
    const data = await StorageManager.request("api/schedule.php");
    cachedSchedule = data.schedule || [];
    return cachedSchedule;
  }
  async function create(entry) { return StorageManager.request("api/schedule.php?method=create", { method: "POST", body: entry }); }
  async function update(id, updates) { return StorageManager.request("api/schedule.php?method=update", { method: "POST", body: { id, ...updates } }); }
  async function remove(id) { return StorageManager.request("api/schedule.php?method=delete", { method: "POST", body: { id } }); }

  async function render() {
    const grid = document.querySelector("#schedule-grid");
    if (!grid) return;
    let schedule;
    try { schedule = await getAll(); }
    catch (error) { grid.innerHTML = `<div class="empty-state"><div><strong>Could not load schedule</strong><span>${escapeHTML(error.message)}</span></div></div>`; return; }
    grid.innerHTML = days.map((day) => {
      const entries = schedule.filter((entry) => entry.day === day);
      const content = entries.length ? entries.map((entry) => `<div class="schedule-item"><strong>${escapeHTML(entry.course)}</strong><span>${escapeHTML(entry.startTime)}–${escapeHTML(entry.endTime)}</span><span>${escapeHTML(entry.location || "No location")}</span><button type="button" data-schedule-edit="${entry.id}">Edit</button><button type="button" data-schedule-delete="${entry.id}">Delete</button></div>`).join("") : `<span class="record-main"><p>No classes</p></span>`;
      return `<article class="schedule-day"><h3>${day}</h3>${content}</article>`;
    }).join("");
  }
  return { days, getAll, create, update, remove, render };
})();
