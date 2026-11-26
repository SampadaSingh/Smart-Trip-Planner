(function () {
  "use strict";

  const menuToggle = document.querySelector(".menu-toggle");
  const publicNav = document.querySelector(".public-nav");

  if (menuToggle && publicNav) {
    menuToggle.addEventListener("click", function () {
      const isOpen = publicNav.classList.toggle("open");
      menuToggle.setAttribute("aria-expanded", String(isOpen));
      menuToggle.setAttribute("aria-label", isOpen ? "Close menu" : "Open menu");
    });

    publicNav.querySelectorAll("a").forEach(function (link) {
      link.addEventListener("click", function () {
        publicNav.classList.remove("open");
        menuToggle.setAttribute("aria-expanded", "false");
      });
    });
  }

  document.querySelectorAll(".faq-question").forEach(function (button) {
    button.addEventListener("click", function () {
      const item = button.closest(".faq-item");
      const isOpen = item.classList.contains("open");

      document.querySelectorAll(".faq-item.open").forEach(function (openItem) {
        openItem.classList.remove("open");
        openItem.querySelector(".faq-question").setAttribute("aria-expanded", "false");
      });

      if (!isOpen) {
        item.classList.add("open");
        button.setAttribute("aria-expanded", "true");
      }
    });
  });

  const tripForm = document.querySelector("#trip-search-form");
  const toast = document.querySelector("#demo-toast");
  const toastText = document.querySelector("#demo-toast-text");

  if (tripForm) {
    tripForm.addEventListener("submit", function (event) {
      event.preventDefault();
      const destination = tripForm.querySelector("#destination").value.trim();
      const date = tripForm.querySelector("#travel-date").value;

      if (!destination) {
        tripForm.querySelector("#destination").focus();
        toastText.textContent = "Add a destination to start planning.";
      } else {
        const dateText = date ? " · " + new Date(date + "T00:00:00").toLocaleDateString(undefined, {
          day: "numeric",
          month: "short"
        }) : "";
        toastText.textContent = "Trip setup prepared for " + destination + dateText + " (demo).";
      }

      toast.classList.add("show");
      window.clearTimeout(window.smartTripToastTimer);
      window.smartTripToastTimer = window.setTimeout(function () {
        toast.classList.remove("show");
      }, 3400);
    });
  }
})();
