// Authentication page: registration and login happen here, separate from the dashboard.
document.addEventListener("DOMContentLoaded", () => {
  let mode = "login";
  const form = document.querySelector("#auth-form");
  const switchButton = document.querySelector("#auth-switch");
  const errorElement = document.querySelector("#auth-error");
  const nameInput = document.querySelector("#auth-name");
  const emailInput = document.querySelector("#auth-email");
  const passwordInput = document.querySelector("#auth-password");
  const passwordConfirmationInput = document.querySelector("#auth-password-confirmation");
  const submitButton = document.querySelector("#auth-submit");
  let submitting = false;

  document.querySelectorAll("[data-password-toggle]").forEach((button) => {
    button.addEventListener("click", () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      const visible = input.type === "password";
      input.type = visible ? "text" : "password";
      button.setAttribute("aria-pressed", String(visible));
      button.setAttribute("aria-label", visible ? "Hide password" : "Show password");
      button.title = visible ? "Hide password" : "Show password";
      button.querySelector("[data-eye-open]").hidden = visible;
      button.querySelector("[data-eye-closed]").hidden = !visible;
    });
  });

  switchButton.addEventListener("click", () => {
    mode = mode === "login" ? "register" : "login";
    const registering = mode === "register";

    document.querySelector("#auth-name-field").hidden = !registering;
    document.querySelector("#auth-password-confirmation-field").hidden = !registering;
    nameInput.required = registering;
    passwordConfirmationInput.required = registering;
    document.querySelector("#auth-title").textContent = registering ? "Create Account" : "Welcome back";
    document.querySelector("#auth-description").textContent = registering
      ? "Enter your name, email, and password to create an account."
      : "Enter your email and password to log in.";
    document.querySelector("#auth-submit").textContent = registering ? "Create account" : "Log in";
    switchButton.textContent = registering ? "I already have an account" : "Create a new account";
    passwordInput.autocomplete = registering ? "new-password" : "current-password";
    errorElement.textContent = "";
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (submitting) return;
    errorElement.textContent = "";

    const name = nameInput.value.trim();
    const email = emailInput.value.trim();
    const password = passwordInput.value;
    const passwordConfirmation = passwordConfirmationInput.value;

    if (mode === "register" && !name) {
      errorElement.textContent = "Please enter your name.";
      nameInput.focus();
      return;
    }

    if (!email) {
      errorElement.textContent = "Please enter your email.";
      emailInput.focus();
      return;
    }

    // The regular expression accepts normal email formats such as name@example.com.
    const validEmailFormat = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!validEmailFormat.test(email)) {
      errorElement.textContent = "Please enter a valid email address, for example name@example.com.";
      emailInput.focus();
      return;
    }

    if (!password) {
      errorElement.textContent = "Please enter your password.";
      passwordInput.focus();
      return;
    }

    if (mode === "register" && password.length < 8) {
      errorElement.textContent = "Password must contain at least 8 characters.";
      passwordInput.focus();
      return;
    }

    if (mode === "register" && password !== passwordConfirmation) {
      errorElement.textContent = "The passwords do not match.";
      passwordConfirmationInput.focus();
      return;
    }

    try {
      submitting = true;
      submitButton.disabled = true;
      if (mode === "register") {
        await StorageManager.register(name, email, password, passwordConfirmation);
      } else {
        await StorageManager.login(email, password);
      }
      window.location.replace(StorageManager.getDashboardUrl());
    } catch (error) {
      errorElement.textContent = error.message;
    } finally {
      submitting = false;
      submitButton.disabled = false;
    }
  });

  checkExistingSession();
  window.addEventListener("pageshow", (event) => {
    if (event.persisted) checkExistingSession();
  });

  async function checkExistingSession() {
    try {
      const session = await StorageManager.getSession();
      if (session.authenticated) {
        window.location.replace(StorageManager.getDashboardUrl());
      }
    } catch (error) {
      errorElement.textContent = error.message || "Could not contact the PHP server. Open StudentHub using its PHP server URL.";
    }
  }
});
