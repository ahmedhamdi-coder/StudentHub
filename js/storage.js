// StorageManager now communicates with PHP APIs. No application records are stored in LocalStorage.
const StorageManager = (() => {
  let csrfToken = "";
  let apiBase = window.STUDENTHUB_API_BASE || "";

  function apiCandidates() {
    const candidates = [apiBase, "api/"];
    const currentDirectory = window.location.pathname.replace(/[^/]*$/, "");
    if (/\/login\/?$/i.test(currentDirectory)) candidates.unshift("../StudentHub/api/");
    candidates.push("../StudentHub/api/", "/StudentHub/api/");
    return [...new Set(candidates.filter(Boolean))];
  }

  function apiUrl(path) {
    const endpoint = path.replace(/^\/?api\//, "");
    return new URL(`${apiBase}${endpoint}`, document.baseURI).toString();
  }

  function applicationUrl(page) {
    if (!apiBase) return new URL(page, document.baseURI).toString();
    const apiPath = new URL(apiBase, document.baseURI);
    apiPath.pathname = apiPath.pathname.replace(/api\/?$/, "") + page;
    apiPath.search = "";
    return apiPath.toString();
  }

  async function request(url, options = {}) {
    const settings = { credentials: "same-origin", headers: { "Accept": "application/json", ...(options.headers || {}) }, ...options };
    if (settings.body && typeof settings.body !== "string") {
      settings.headers["Content-Type"] = "application/json";
      settings.body = JSON.stringify(settings.body);
    }
    if (settings.method && settings.method !== "GET") {
      settings.headers["X-CSRF-Token"] = csrfToken;
      if (settings.body) {
        const body = JSON.parse(settings.body);
        body.csrf_token = csrfToken;
        settings.body = JSON.stringify(body);
      }
    }

    let response;
    try {
      response = await fetch(apiUrl(url), settings);
    } catch (error) {
      throw new Error("Cannot reach the StudentHub PHP API. Start the PHP server and open the site using its http://localhost address.");
    }

    const contentType = response.headers.get("Content-Type") || "";
    if (!contentType.toLowerCase().includes("application/json")) {
      throw new Error("The StudentHub API did not return JSON. Confirm the PHP server document root includes the StudentHub folder and open the site from that server URL.");
    }

    let data;
    try { data = await response.json(); }
    catch (error) { throw new Error("The server returned an invalid response."); }
    if (!response.ok) throw new Error(data.message || "The request could not be completed.");
    if (data.csrf_token) csrfToken = data.csrf_token;
    return data;
  }

  async function getSession() {
    if (apiBase) {
      const data = await request("api/auth.php?action=session");
      csrfToken = data.csrf_token || csrfToken;
      return data;
    }

    let lastError;
    for (const candidate of apiCandidates()) {
      apiBase = candidate;
      try {
        const data = await request("api/auth.php?action=session");
        csrfToken = data.csrf_token || csrfToken;
        return data;
      } catch (error) {
        lastError = error;
        apiBase = "";
      }
    }
    throw lastError || new Error("Could not locate the StudentHub PHP API.");
  }

  async function register(name, email, password, passwordConfirmation) {
    await getSession();
    const data = await request("api/auth.php?action=register", { method: "POST", body: { name, email, password, password_confirmation: passwordConfirmation } });
    csrfToken = data.csrf_token || csrfToken;
    return data;
  }

  async function login(email, password) {
    await getSession();
    const data = await request("api/auth.php?action=login", { method: "POST", body: { email, password } });
    csrfToken = data.csrf_token || csrfToken;
    return data;
  }

  async function logout() {
    return request("api/auth.php?action=logout", { method: "POST", body: {} });
  }

  function getCsrfToken() { return csrfToken; }

  function getDashboardUrl() {
    const dashboard = new URL(applicationUrl("index.php"));
    const appRoot = new URL(apiBase, document.baseURI).pathname.replace(/api\/?$/, "");
    const appLoginPath = `${appRoot}login.html`.toLowerCase();
    if (window.location.pathname.toLowerCase() !== appLoginPath) {
      dashboard.searchParams.set("studenthub_login", window.location.pathname);
    }
    return dashboard.toString();
  }
  function getLoginUrl() { return applicationUrl("login.html"); }

  return { request, getSession, register, login, logout, getCsrfToken, getDashboardUrl, getLoginUrl };
})();
