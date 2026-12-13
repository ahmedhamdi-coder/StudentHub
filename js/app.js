// Application entry point coordinates the authenticated dashboard only.
document.addEventListener("DOMContentLoaded", async () => {
  await checkSession();
});

let applicationInitialized = false;

window.addEventListener("pageshow", (event) => {
  if (event.persisted) {
    document.querySelector("#app-shell").hidden = true;
    checkSession(true);
  }
});

let activeModalType = null;
let activeEditId = null;

async function checkSession(restoringFromHistory = false) {
  let session;
  try {
    session = await StorageManager.getSession();
  } catch (error) {
    showToast("Could not verify your session. Check your connection and refresh.", "error");
    return;
  }

  if (!session.authenticated) {
    window.location.replace(getLoginRedirectUrl());
    return;
  }

  if (!applicationInitialized) {
    try {
      await enterApplication(session.user);
      applicationInitialized = true;
    } catch (error) {
      showToast("Your session is active, but dashboard data could not be loaded. Refresh to try again.", "error");
      return;
    }
  }

  if (restoringFromHistory) document.querySelector("#app-shell").hidden = false;
}

async function enterApplication(user) {
  setupNavigation();
  setupSidebar();
  setupModals();
  setupSettings();
  setupRecordActions();
  setupLogout();
  Tasks.init();
  await loadApplicationData();
  showPage(location.hash.replace("#", "") || "dashboard");
  if (user?.name) document.querySelector("[data-sidebar-name]").textContent = user.name;
}

async function loadApplicationData() {
  await Promise.all([Tasks.render(), Courses.render(), Schedule.render(), Exams.render(), Dashboard.render(), applySettings()]);
}

function getLoginRedirectUrl() {
  const returnPath = new URLSearchParams(window.location.search).get("studenthub_login");
  if (returnPath && returnPath.startsWith("/") && /\/login\.html$/i.test(returnPath)) {
    const loginUrl = new URL(returnPath, window.location.origin);
    if (loginUrl.origin === window.location.origin) return loginUrl.toString();
  }
  return StorageManager.getLoginUrl();
}

function setupLogout() {
  document.querySelector("#logout-button").addEventListener("click", async () => {
    try {
      await StorageManager.logout();
      document.querySelector("#app-shell").hidden = true;
      window.location.replace(getLoginRedirectUrl());
    } catch (error) {
      showToast(error.message, "error");
    }
  });
}

// Navigation and page display functions
function setupNavigation() {
  document.querySelectorAll("[data-page-link]").forEach((link) => {
    link.addEventListener("click", (event) => {
      event.preventDefault();
      const page = link.dataset.pageLink;
      history.pushState(null, "", `#${page}`);
      showPage(page);
    });
  });
  window.addEventListener("popstate", () => showPage(location.hash.replace("#", "") || "dashboard"));
}

function showPage(pageName) {
  const validPage = document.querySelector(`[data-page="${pageName}"]`) ? pageName : "dashboard";
  document.querySelectorAll(".page").forEach((page) => page.classList.toggle("active", page.dataset.page === validPage));
  document.querySelectorAll("[data-page-link]").forEach((link) => {
    const active = link.dataset.pageLink === validPage;
    link.classList.toggle("active", active);
    if (active) link.setAttribute("aria-current", "page"); else link.removeAttribute("aria-current");
  });
  closeSidebar();
  document.title = `StudentHub | ${validPage.charAt(0).toUpperCase()}${validPage.slice(1)}`;
}

// Sidebar setup and control
function setupSidebar() {
  const sidebar = document.querySelector("#sidebar");
  const overlay = document.querySelector("#sidebar-overlay");
  const menuButton = document.querySelector("#menu-button");
  menuButton.addEventListener("click", () => {
    sidebar.classList.add("open"); overlay.classList.add("open"); menuButton.setAttribute("aria-expanded", "true");
  });
  document.querySelector("#sidebar-close").addEventListener("click", closeSidebar);
  overlay.addEventListener("click", closeSidebar);
}

function closeSidebar() {
  document.querySelector("#sidebar").classList.remove("open");
  document.querySelector("#sidebar-overlay").classList.remove("open");
  document.querySelector("#menu-button").setAttribute("aria-expanded", "false");
}

// Modal setup and record handling
function setupModals() {
  document.querySelectorAll("[data-open-modal]").forEach((button) => button.addEventListener("click", () => openRecordModal(button.dataset.openModal)));
  document.querySelectorAll("[data-close-modal]").forEach((button) => button.addEventListener("click", closeRecordModal));
  document.querySelector("#record-form").addEventListener("submit", saveRecord);
}

const modalFields = {
  task: [["title","Task title","text","e.g. Finish research report",true,"full-width"],["dueDate","Due date","date","",false,""],["priority","Priority","select","Low|Medium|High",true,""],["category","Category","text","e.g. Assignment",true,""]],
  course: [["name","Course name","text","e.g. Web Development",true,"full-width"],["code","Course code","text","e.g. CS101",true,""],["credits","Credits","number","3",true,""],["instructor","Instructor","text","Instructor name",false,""],["progress","Progress (%)","number","0",true,""],["color","Course color","color","#3158d4",true,""]],
  schedule: [["course","Course name","text","e.g. Web Development",true,"full-width"],["day","Day","select","Sunday|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday",true,""],["location","Location","text","e.g. Room 204",false,""],["startTime","Start time","time","",true,""],["endTime","End time","time","",true,""]],
  exam: [["title","Exam or deadline title","text","e.g. Midterm exam",true,"full-width"],["course","Course","text","e.g. Web Development",true,""],["date","Date","date","",true,""],["time","Time","time","",false,""]]
};

async function openRecordModal(type, id = null) {
  activeModalType = type;
  activeEditId = id;
  const names = { task: "Task", course: "Course", schedule: "Class", exam: "Exam or Deadline" };
  document.querySelector("#modal-title").textContent = `${id ? "Edit" : "Add"} ${names[type]}`;
  document.querySelector("#record-error").textContent = "";
  let record = null;
  if (id) {
    const collections = { task: await Tasks.getAll(), course: await Courses.getAll(), schedule: await Schedule.getAll(), exam: await Exams.getAll() };
    record = (collections[type] || []).find((item) => item.id === Number(id) || item.id === id);
  }
  document.querySelector("#modal-fields").innerHTML = modalFields[type].map(([name,label,inputType,placeholder,required,width]) => {
    if (inputType === "select") {
      const options = placeholder.split("|").map((option) => `<option value="${escapeHTML(option)}"${record && record[name] === option ? " selected" : ""}>${escapeHTML(option)}</option>`).join("");
      return `<div class="form-field ${width}"><label for="field-${name}">${label}</label><select id="field-${name}" name="${name}" ${required ? "required" : ""}>${options}</select></div>`;
    }
    const value = record ? record[name] || "" : inputType === "color" ? "#3158d4" : inputType === "number" && name === "credits" ? "3" : inputType === "number" && name === "progress" ? "0" : "";
    const numberAttrs = inputType === "number" ? (name === "progress" ? ' min="0" max="100"' : ' min="0" max="30"') : "";
    return `<div class="form-field ${width}"><label for="field-${name}">${label}</label><input id="field-${name}" name="${name}" type="${inputType}" value="${escapeHTML(value)}" placeholder="${escapeHTML(placeholder)}" ${required ? "required" : ""}${numberAttrs}></div>`;
  }).join("");
  document.querySelector("#record-modal").showModal();
  document.querySelector("#modal-fields input, #modal-fields select")?.focus();
}

function closeRecordModal() {
  document.querySelector("#record-modal").close(); activeModalType = null; activeEditId = null;
}

async function saveRecord(event) {
  event.preventDefault();
  const form = event.currentTarget;
  const values = Object.fromEntries(new FormData(form).entries());
  const errorElement = document.querySelector("#record-error");
  form.querySelectorAll(".invalid").forEach((field) => field.classList.remove("invalid"));
  const missing = modalFields[activeModalType].filter(([name,label,inputType,placeholder,required]) => required && !String(values[name] || "").trim());
  if (missing.length) {
    missing.forEach(([name]) => form.querySelector(`[name="${name}"]`)?.classList.add("invalid"));
    errorElement.textContent = `Please complete: ${missing.map((item) => item[1]).join(", ")}.`; return;
  }
  if (activeModalType === "course") {
    values.credits = Number(values.credits); values.progress = Number(values.progress);
    if (values.credits < 0 || values.progress < 0 || values.progress > 100) { errorElement.textContent = "Credits must be zero or more and progress must be between 0 and 100."; return; }
  }
  if (activeModalType === "schedule" && values.endTime <= values.startTime) {
    errorElement.textContent = "End time must be later than start time."; form.querySelector('[name="endTime"]').classList.add("invalid"); return;
  }

  try {
    let result;
    if (activeModalType === "task") result = activeEditId ? await Tasks.update(Number(activeEditId), values) : await Tasks.create(values);
    if (activeModalType === "course") result = activeEditId ? await Courses.update(Number(activeEditId), values) : await Courses.create(values);
    if (activeModalType === "schedule") result = activeEditId ? await Schedule.update(Number(activeEditId), values) : await Schedule.create(values);
    if (activeModalType === "exam") result = activeEditId ? await Exams.update(Number(activeEditId), values) : await Exams.create(values);
    const wasEdit = Boolean(activeEditId);
    closeRecordModal(); await refreshAll();
    showToast(result.message || `${wasEdit ? "Updated" : "Added"} successfully.`, "success");
  } catch (error) {
    errorElement.textContent = error.message;
  }
}

// Record action setup and handling
function setupRecordActions() {
  document.addEventListener("click", async (event) => {
    const taskToggle = event.target.closest("[data-task-toggle]");
    if (taskToggle) {
      try { await Tasks.toggleCompleted(Number(taskToggle.dataset.taskToggle)); await Tasks.render(document.querySelector("#task-filter").value); await refreshAll(); showToast("Task status updated.", "success"); }
      catch (error) { showToast(error.message, "error"); } return;
    }
    const taskEdit = event.target.closest("[data-task-edit]"); if (taskEdit) { openRecordModal("task", taskEdit.dataset.taskEdit); return; }
    const courseEdit = event.target.closest("[data-course-edit]"); if (courseEdit) { openRecordModal("course", courseEdit.dataset.courseEdit); return; }
    const scheduleEdit = event.target.closest("[data-schedule-edit]"); if (scheduleEdit) { openRecordModal("schedule", scheduleEdit.dataset.scheduleEdit); return; }
    const examEdit = event.target.closest("[data-exam-edit]"); if (examEdit) { openRecordModal("exam", examEdit.dataset.examEdit); return; }

    const taskDelete = event.target.closest("[data-task-delete]");
    if (taskDelete) confirmDelete("Delete task?", "This task will be permanently removed.", async () => { await Tasks.remove(Number(taskDelete.dataset.taskDelete)); await refreshAll(); showToast("Task deleted.", "success"); });
    const courseDelete = event.target.closest("[data-course-delete]");
    if (courseDelete) confirmDelete("Delete course?", "This course will be permanently removed.", async () => { await Courses.remove(Number(courseDelete.dataset.courseDelete)); await refreshAll(); showToast("Course deleted.", "success"); });
    const scheduleDelete = event.target.closest("[data-schedule-delete]");
    if (scheduleDelete) confirmDelete("Delete class?", "This class will be removed from the schedule.", async () => { await Schedule.remove(Number(scheduleDelete.dataset.scheduleDelete)); await refreshAll(); showToast("Class deleted.", "success"); });
    const examDelete = event.target.closest("[data-exam-delete]");
    if (examDelete) confirmDelete("Delete exam or deadline?", "This date will be permanently removed.", async () => { await Exams.remove(Number(examDelete.dataset.examDelete)); await refreshAll(); showToast("Exam or deadline deleted.", "success"); });
  });
}

function confirmDelete(title, message, onConfirm) {
  const dialog = document.querySelector("#confirm-modal");
  document.querySelector("#confirm-title").textContent = title;
  document.querySelector("#confirm-message").textContent = message;
  dialog.showModal();
  const cancel = document.querySelector("#confirm-cancel");
  const remove = document.querySelector("#confirm-delete");
  const cleanup = () => {
    cancel.removeEventListener("click", closeDialog);
    remove.removeEventListener("click", confirm);
    dialog.removeEventListener("close", cleanup);
  };
  const closeDialog = () => {
    cleanup();
    dialog.close();
  };
  const confirm = () => {
    cleanup();
    dialog.close();
    onConfirm();
  };
  cancel.addEventListener("click", closeDialog);
  remove.addEventListener("click", confirm);
  dialog.addEventListener("close", cleanup);
}

// Settings setup and application
async function setupSettings() {
  try {
    const data = await StorageManager.request("api/settings.php");
    const settings = data.settings;
    document.querySelector("#student-name").value = settings.studentName || "";
    document.querySelector("#theme-select").value = settings.theme || "light";
  } catch (error) {
    document.querySelector("#settings-error").textContent = error.message;
  }

  document.querySelector("#settings-form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const nameInput = document.querySelector("#student-name");
    const name = nameInput.value.trim();
    if (name.length > 50) {
      document.querySelector("#settings-error").textContent = "Student name must be 50 characters or fewer.";
      nameInput.classList.add("invalid");
      return;
    }
    try {
      await StorageManager.request("api/settings.php", { method: "POST", body: { studentName: name, theme: document.querySelector("#theme-select").value } });
      document.querySelector("#settings-error").textContent = "";
      nameInput.classList.remove("invalid");
      await applySettings();
      await Dashboard.render();
      showToast("Settings saved successfully.", "success");
    } catch (error) {
      document.querySelector("#settings-error").textContent = error.message;
    }
  });
}

async function applySettings() {
  try {
    const data = await StorageManager.request("api/settings.php");
    const settings = data.settings;
    document.body.classList.toggle("dark-theme", settings.theme === "dark");
    document.querySelector("[data-sidebar-name]").textContent = settings.studentName || "My Workspace";
  } catch (error) {
    document.body.classList.remove("dark-theme");
  }
}

async function refreshAll() {
  await Promise.all([
    Tasks.render(document.querySelector("#task-filter")?.value || "all"),
    Courses.render(), Schedule.render(), Exams.render(), Dashboard.render()
  ]);
}

function showToast(message, type = "success") {
  const region = document.querySelector("#toast-region");
  const toast = document.createElement("div"); toast.className = `toast ${type}`; toast.setAttribute("role", type === "error" ? "alert" : "status"); toast.textContent = message;
  region.appendChild(toast); window.setTimeout(() => toast.remove(), 3500);
}

