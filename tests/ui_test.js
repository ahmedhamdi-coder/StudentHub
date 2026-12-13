// StudentHub UI test: loads the real pages in jsdom and clicks through them against a running PHP server.
//   cd tests && npm install && node ui_test.js [http://127.0.0.1:8000/StudentHub/]
const { JSDOM, CookieJar, VirtualConsole } = require("jsdom");

const BASE = (process.argv[2] || "http://127.0.0.1:8000/StudentHub/").replace(/\/?$/, "/");
const EMAIL = `ui-${Date.now()}@test.com`;
const jar = new CookieJar();
const errors = [];
const results = [];
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const check = (name, ok, detail = "") => { results.push(Boolean(ok)); console.log((ok ? "PASS " : "FAIL ") + name + (ok ? "" : `  -> ${detail}`)); };

function cookieFetch(win) {
  return async (url, options = {}) => {
    const target = new URL(url, win.location.href).toString();
    const headers = { ...(options.headers || {}) };
    const cookies = jar.getCookieStringSync(target);
    if (cookies) headers.Cookie = cookies;
    const response = await fetch(target, { ...options, headers, redirect: "manual" });
    (response.headers.getSetCookie?.() || []).forEach((cookie) => jar.setCookieSync(cookie, target));
    return response;
  };
}

async function load(path) {
  const virtualConsole = new VirtualConsole();
  virtualConsole.on("jsdomError", (error) => { if (!/Not implemented: navigation/.test(error.message)) errors.push(`${path}: ${error.message}`); });
  const dom = await JSDOM.fromURL(BASE + path, {
    runScripts: "dangerously", resources: "usable", cookieJar: jar, virtualConsole, pretendToBeVisual: true,
    beforeParse(win) {
      win.fetch = cookieFetch(win);
      win.HTMLDialogElement.prototype.showModal = function () { this.setAttribute("open", ""); this.open = true; };
      win.HTMLDialogElement.prototype.close = function () { this.removeAttribute("open"); this.open = false; this.dispatchEvent(new win.Event("close")); };
    },
  });
  await sleep(1200);
  return dom;
}

const setValue = (dom, selector, value) => { const el = dom.window.document.querySelector(selector); el.value = value; el.dispatchEvent(new dom.window.Event("input", { bubbles: true })); };
const fire = (dom, selector, type) => dom.window.document.querySelector(selector).dispatchEvent(new dom.window.Event(type, { bubbles: true, cancelable: true }));
const click = (dom, selector) => dom.window.document.querySelector(selector).click();

async function addTask(dom, title, due, priority, category) {
  click(dom, '[data-open-modal="task"]'); await sleep(250);
  setValue(dom, "#field-title", title); setValue(dom, "#field-dueDate", due); setValue(dom, "#field-priority", priority); setValue(dom, "#field-category", category);
  fire(dom, "#record-form", "submit"); await sleep(900);
}
const taskTitles = (doc) => [...doc.querySelectorAll("#tasks-list .record-card h3")].map((el) => el.textContent);

(async () => {
  // ---- login page ----
  let dom = await load("login.html");
  check("login page loads CSS", dom.window.document.styleSheets.length >= 2);
  check("login page shows no error", dom.window.document.querySelector("#auth-error").textContent === "");
  click(dom, "#auth-switch");
  setValue(dom, "#auth-name", "UI User"); setValue(dom, "#auth-email", EMAIL); setValue(dom, "#auth-password", "12345678"); setValue(dom, "#auth-password-confirmation", "1234567x");
  fire(dom, "#auth-form", "submit"); await sleep(300);
  check("password mismatch error", /do not match/.test(dom.window.document.querySelector("#auth-error").textContent));
  setValue(dom, "#auth-password-confirmation", "12345678"); fire(dom, "#auth-form", "submit"); await sleep(1200);
  check("register clears the old error", dom.window.document.querySelector("#auth-error").textContent === "", dom.window.document.querySelector("#auth-error").textContent);
  check("session cookie set", jar.getCookieStringSync(BASE).includes("PHPSESSID"));
  dom.window.close();

  // ---- dashboard ----
  dom = await load("index.php");
  const doc = dom.window.document;
  check("dashboard loads (no redirect)", doc.querySelector("#app-shell") && !doc.querySelector("#auth-form"));
  check("sidebar shows user name", doc.querySelector("[data-sidebar-name]").textContent === "UI User");

  await addTask(dom, "UI task", "2099-03-03", "High", "Lab");
  check("task added", doc.querySelector("#tasks-list").textContent.includes("UI task"), doc.querySelector("#record-error").textContent);
  check("dashboard task counter", doc.querySelector('[data-stat="tasks"]').textContent === "1");
  click(dom, "[data-task-toggle]"); await sleep(900);
  check("task completed + 100% progress", doc.querySelector(".record-card.completed") && doc.querySelector('[data-progress-label="tasks"]').textContent === "100%");
  click(dom, "[data-task-edit]"); await sleep(500);
  check("edit modal is prefilled", doc.querySelector("#field-title").value === "UI task");
  setValue(dom, "#field-title", "UI task edited"); fire(dom, "#record-form", "submit"); await sleep(900);
  check("task edited", doc.querySelector("#tasks-list").textContent.includes("UI task edited"));
  setValue(dom, "#task-filter", "pending"); fire(dom, "#task-filter", "change"); await sleep(600);
  check("pending filter hides completed task", doc.querySelector("#tasks-list").textContent.includes("No tasks found"));
  setValue(dom, "#task-filter", "all"); fire(dom, "#task-filter", "change"); await sleep(600);

  // ---- search, sort and overdue ----
  await addTask(dom, "Old report", "2020-01-01", "Low", "Assignment");
  await addTask(dom, "Future project", "2099-12-31", "High", "Project");
  await addTask(dom, "Quiz prep", "2099-06-01", "Medium", "Exam");
  check("overdue task is highlighted", doc.querySelectorAll(".record-card.overdue").length === 1 && doc.querySelector(".record-card.overdue h3").textContent === "Old report");
  check("overdue badge shown", doc.querySelectorAll(".overdue-badge").length === 1);
  check("completed task is never overdue", ![...doc.querySelectorAll(".record-card.completed")].some((card) => card.classList.contains("overdue")));
  setValue(dom, "#task-search", "future"); await sleep(200);
  check("search by title", JSON.stringify(taskTitles(doc)) === JSON.stringify(["Future project"]), taskTitles(doc));
  setValue(dom, "#task-search", "exam"); await sleep(200);
  check("search by category", JSON.stringify(taskTitles(doc)) === JSON.stringify(["Quiz prep"]), taskTitles(doc));
  setValue(dom, "#task-search", "zzz"); await sleep(200);
  check("search with no match shows message", doc.querySelector("#tasks-list").textContent.includes("No task matches your search"));
  setValue(dom, "#task-search", "");
  setValue(dom, "#task-sort", "priority"); fire(dom, "#task-sort", "change"); await sleep(200);
  check("sort by priority puts High first, then by date", JSON.stringify(taskTitles(doc)) === JSON.stringify(["UI task edited", "Future project", "Quiz prep", "Old report"]), taskTitles(doc));
  setValue(dom, "#task-sort", "title"); fire(dom, "#task-sort", "change"); await sleep(200);
  check("sort by title", JSON.stringify(taskTitles(doc)) === JSON.stringify([...taskTitles(doc)].sort((a, b) => a.localeCompare(b))), taskTitles(doc));
  setValue(dom, "#task-sort", "due"); fire(dom, "#task-sort", "change"); await sleep(200);
  check("sort by due date puts the oldest first", taskTitles(doc)[0] === "Old report", taskTitles(doc));

  // ---- courses, schedule, exams ----
  click(dom, '[data-open-modal="course"]'); await sleep(250);
  setValue(dom, "#field-name", "UI Course"); setValue(dom, "#field-code", "UI101"); setValue(dom, "#field-credits", "3"); setValue(dom, "#field-instructor", "Dr UI"); setValue(dom, "#field-progress", "50");
  fire(dom, "#record-form", "submit"); await sleep(900);
  check("course added", doc.querySelector("#courses-list").textContent.includes("UI Course"), doc.querySelector("#record-error").textContent);
  check("dashboard course stats", doc.querySelector('[data-stat="courses"]').textContent === "1" && doc.querySelector('[data-progress-label="courses"]').textContent === "50%");

  click(dom, '[data-open-modal="schedule"]'); await sleep(250);
  setValue(dom, "#field-course", "UI Course"); setValue(dom, "#field-day", "Monday"); setValue(dom, "#field-location", "R1"); setValue(dom, "#field-startTime", "09:00"); setValue(dom, "#field-endTime", "10:00");
  fire(dom, "#record-form", "submit"); await sleep(900);
  check("class added", doc.querySelector("#schedule-grid").textContent.includes("UI Course"), doc.querySelector("#record-error").textContent);
  click(dom, '[data-open-modal="schedule"]'); await sleep(250);
  setValue(dom, "#field-course", "X"); setValue(dom, "#field-startTime", "11:00"); setValue(dom, "#field-endTime", "10:00"); fire(dom, "#record-form", "submit"); await sleep(300);
  check("schedule rejects end before start", /End time/.test(doc.querySelector("#record-error").textContent));
  click(dom, "[data-close-modal]"); await sleep(200);

  click(dom, '[data-open-modal="exam"]'); await sleep(250);
  setValue(dom, "#field-title", "UI Exam"); setValue(dom, "#field-course", "UI Course"); setValue(dom, "#field-date", "2099-06-06"); setValue(dom, "#field-time", "12:00");
  fire(dom, "#record-form", "submit"); await sleep(900);
  check("exam added", doc.querySelector("#exams-list").textContent.includes("UI Exam"), doc.querySelector("#record-error").textContent);
  click(dom, "[data-exam-delete]"); await sleep(300); click(dom, "#confirm-delete"); await sleep(900);
  check("exam deleted", !doc.querySelector("#exams-list").textContent.includes("UI Exam"));
  click(dom, "[data-task-delete]"); await sleep(300); click(dom, "#confirm-delete"); await sleep(900);
  check("task deleted through confirm dialog", doc.querySelectorAll("#tasks-list .record-card").length === 3);

  // ---- settings, navigation, logout ----
  setValue(dom, "#student-name", "Renamed"); setValue(dom, "#theme-select", "dark"); fire(dom, "#settings-form", "submit"); await sleep(900);
  check("dark theme applied", doc.body.classList.contains("dark-theme"));
  check("sidebar name updated", doc.querySelector("[data-sidebar-name]").textContent === "Renamed");
  click(dom, '[data-page-link="courses"]'); await sleep(200);
  check("navigation switches page", doc.querySelector("#courses-page").classList.contains("active"));
  click(dom, "#logout-button"); await sleep(800);
  check("logout hides the app", doc.querySelector("#app-shell").hidden === true);
  dom.window.close();
  const redirect = await fetch(BASE + "index.php", { redirect: "manual", headers: { Cookie: jar.getCookieStringSync(BASE) } });
  check("index.php redirects after logout", redirect.status === 302);

  dom = await load("login.html");
  setValue(dom, "#auth-email", EMAIL); setValue(dom, "#auth-password", "12345678"); fire(dom, "#auth-form", "submit"); await sleep(1000);
  dom.window.close();
  dom = await load("index.php");
  check("dark theme persists after login", dom.window.document.body.classList.contains("dark-theme"));
  dom.window.close();

  console.log(`\n${results.filter(Boolean).length}/${results.length} passed`);
  console.log("JS errors:", errors.length ? errors : "none");
  process.exit(results.every(Boolean) && !errors.length ? 0 : 1);
})().catch((error) => { console.error("CRASH", error); process.exit(1); });
