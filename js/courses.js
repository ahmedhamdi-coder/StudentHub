// Courses module: Fetch API replaces LocalStorage for every course operation.
const Courses = (() => {
  let cachedCourses = [];

  async function getAll() {
    const data = await StorageManager.request("api/courses.php");
    cachedCourses = data.courses || [];
    return cachedCourses;
  }
  async function create(course) { return StorageManager.request("api/courses.php?method=create", { method: "POST", body: course }); }
  async function update(id, updates) { return StorageManager.request("api/courses.php?method=update", { method: "POST", body: { id, ...updates } }); }
  async function remove(id) { return StorageManager.request("api/courses.php?method=delete", { method: "POST", body: { id } }); }

  async function render() {
    const list = document.querySelector("#courses-list");
    if (!list) return;
    let courses;
    try { courses = await getAll(); }
    catch (error) { list.innerHTML = `<div class="empty-state"><div><strong>Could not load courses</strong><span>${escapeHTML(error.message)}</span></div></div>`; return; }
    if (courses.length === 0) {
      list.innerHTML = `<div class="empty-state"><div><strong>No courses yet</strong><span>Add a course to organize your studies.</span></div></div>`; return;
    }
    list.innerHTML = courses.map((course) => `
      <article class="course-card" style="--course-color:${escapeHTML(course.color || "#3158d4")}">
        <h3>${escapeHTML(course.name)}</h3><p><strong>${escapeHTML(course.code || "No code")}</strong></p>
        <p>${escapeHTML(course.instructor || "Instructor not set")}</p><p>${escapeHTML(course.credits || "0")} credits · ${escapeHTML(course.progress || 0)}% complete</p>
        <div class="record-actions"><button class="icon-button" type="button" data-course-edit="${course.id}" aria-label="Edit ${escapeHTML(course.name)}">✎</button><button class="icon-button" type="button" data-course-delete="${course.id}" aria-label="Delete ${escapeHTML(course.name)}">×</button></div>
      </article>`).join("");
  }
  return { getAll, create, update, remove, render };
})();
