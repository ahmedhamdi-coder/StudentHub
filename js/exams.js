// Exams module: Fetch API replaces LocalStorage for exams and deadlines.
const Exams = (() => {
  let cachedExams = [];

  async function getAll() {
    const data = await StorageManager.request("api/exams.php");
    cachedExams = data.exams || [];
    return cachedExams;
  }
  async function create(exam) { return StorageManager.request("api/exams.php?method=create", { method: "POST", body: exam }); }
  async function update(id, updates) { return StorageManager.request("api/exams.php?method=update", { method: "POST", body: { id, ...updates } }); }
  async function remove(id) { return StorageManager.request("api/exams.php?method=delete", { method: "POST", body: { id } }); }

  async function render() {
    const list = document.querySelector("#exams-list");
    if (!list) return;
    let exams;
    try { exams = await getAll(); }
    catch (error) { list.innerHTML = `<div class="empty-state"><div><strong>Could not load exams</strong><span>${escapeHTML(error.message)}</span></div></div>`; return; }
    if (exams.length === 0) {
      list.innerHTML = `<div class="empty-state"><div><strong>No exams or deadlines</strong><span>Add an important date to stay prepared.</span></div></div>`; return;
    }
    const today = new Date(); today.setHours(0,0,0,0);
    list.innerHTML = exams.map((exam) => {
      const date = new Date(`${exam.date}T${exam.time || "00:00"}`);
      const status = date.getTime() < today.getTime() ? "Past" : date.toDateString() === today.toDateString() ? "Today" : "Upcoming";
      return `<article class="record-card"><div class="check-button" aria-hidden="true">!</div><div class="record-main"><h3>${escapeHTML(exam.title)}</h3><p>${escapeHTML(exam.course || "General")} · ${escapeHTML(exam.date)}${exam.time ? ` at ${escapeHTML(exam.time)}` : ""}</p><span class="badge ${status === "Past" ? "danger" : status === "Today" ? "warning" : ""}">${status}</span></div><div class="record-actions"><button class="icon-button" type="button" data-exam-edit="${exam.id}" aria-label="Edit ${escapeHTML(exam.title)}">✎</button><button class="icon-button" type="button" data-exam-delete="${exam.id}" aria-label="Delete ${escapeHTML(exam.title)}">×</button></div></article>`;
    }).join("");
  }
  return { getAll, create, update, remove, render };
})();
