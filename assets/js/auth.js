(function () {
  "use strict";

  document.querySelectorAll(".password-toggle").forEach(function (button) {
    button.addEventListener("click", function () {
      const targetId = button.getAttribute("data-target");
      const input = document.getElementById(targetId);
      const icon = button.querySelector("i");

      if (!input) return;
      const reveal = input.type === "password";
      input.type = reveal ? "text" : "password";
      button.setAttribute("aria-label", reveal ? "Hide password" : "Show password");
      icon.className = reveal ? "bi bi-eye-slash" : "bi bi-eye";
    });
  });

  function setFieldError(input, message) {
    const field = input.closest(".form-field");
    const shell = input.closest(".input-shell");
    const error = field ? field.querySelector(".field-error") : null;

    if (shell) shell.classList.toggle("invalid", Boolean(message));
    if (error) {
      error.textContent = message || "";
    } else if (input.type === "checkbox") {
      const termsError = input.closest(".auth-form").querySelector(".terms-error");
      if (termsError) termsError.textContent = message || "";
    }
    input.setAttribute("aria-invalid", message ? "true" : "false");
  }

  function isEmail(value) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
  }

  document.querySelectorAll(".auth-form").forEach(function (form) {
    form.addEventListener("submit", function (event) {
      event.preventDefault();
      let valid = true;

      form.querySelectorAll("input[required]").forEach(function (input) {
        let message = "";

        if (!input.value.trim()) {
          message = "This field is required.";
        } else if (input.type === "email" && !isEmail(input.value.trim())) {
          message = "Enter a valid email address.";
        } else if (input.name === "password" && input.value.length < 8) {
          message = "Use at least 8 characters.";
        } else if (input.name === "confirm_password") {
          const password = form.querySelector("[name='password']");
          if (password && input.value !== password.value) {
            message = "Passwords do not match.";
          }
        } else if (input.type === "checkbox" && !input.checked) {
          message = "Please accept the terms to continue.";
        }

        setFieldError(input, message);
        if (message) valid = false;
      });

      if (!valid) {
        const firstInvalid = form.querySelector("[aria-invalid='true']");
        if (firstInvalid) firstInvalid.focus();
        return;
      }

      const alert = form.closest(".auth-card").querySelector(".auth-alert");
      if (alert) alert.classList.add("show");
    });

    form.querySelectorAll("input").forEach(function (input) {
      input.addEventListener("input", function () {
        if (input.getAttribute("aria-invalid") === "true") setFieldError(input, "");
      });
    });
  });

  const password = document.getElementById("signup-password");
  const strength = document.querySelector(".password-strength");

  if (password && strength) {
    password.addEventListener("input", function () {
      let level = 0;
      if (password.value.length >= 8) level++;
      if (/[a-z]/.test(password.value) && /[A-Z]/.test(password.value)) level++;
      if (/\d/.test(password.value)) level++;
      if (/[^A-Za-z0-9]/.test(password.value)) level++;
      strength.dataset.level = String(level);
    });
  }

  document.querySelectorAll('a[href="#password-reset"]').forEach(function (link) {
    link.addEventListener("click", function (event) {
      event.preventDefault();
      const alert = link.closest(".auth-card").querySelector(".auth-alert");
      const alertText = alert ? alert.querySelector("span") : null;

      if (alert && alertText) {
        alertText.textContent = "Password reset will be available when email delivery is configured.";
        alert.classList.add("show");
      }
    });
  });
})();
