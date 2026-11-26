(function () {
  "use strict";

  const toast = document.getElementById("workspace-toast");
  const toastText = document.getElementById("workspace-toast-text");
  let toastTimer;

  function showToast(message) {
    if (!toast || !toastText) return;
    toastText.textContent = message;
    toast.classList.add("show");
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(function () {
      toast.classList.remove("show");
    }, 3200);
  }

  document.querySelectorAll("[data-open-dialog]").forEach(function (button) {
    button.addEventListener("click", function () {
      const dialog = document.getElementById(button.getAttribute("data-open-dialog"));
      if (dialog && typeof dialog.showModal === "function") dialog.showModal();
    });
  });

  document.querySelectorAll("[data-close-dialog]").forEach(function (button) {
    button.addEventListener("click", function () {
      const dialog = button.closest("dialog");
      if (dialog) dialog.close();
    });
  });

  document.querySelectorAll("dialog").forEach(function (dialog) {
    dialog.addEventListener("click", function (event) {
      if (event.target === dialog) dialog.close();
    });
  });

  const placeDialog = document.getElementById("place-dialog");
  const placeDialogTitle = document.getElementById("place-dialog-title");
  const placeDialogDescription = document.getElementById("place-dialog-description");
  let selectedPlace = "";

  document.querySelectorAll(".discovery-image[data-place]").forEach(function (link) {
    link.addEventListener("click", function (event) {
      event.preventDefault();
      selectedPlace = link.dataset.place;
      placeDialogTitle.textContent = selectedPlace;
      placeDialogDescription.textContent = "Sample destination information for " + selectedPlace + ". Route details and availability are not live in this frontend demonstration.";
      if (placeDialog && typeof placeDialog.showModal === "function") placeDialog.showModal();
    });
  });

  const addPlaceButton = document.getElementById("place-add-to-trip");
  if (addPlaceButton) {
    addPlaceButton.addEventListener("click", function () {
      if (placeDialog) placeDialog.close();
      const newTripDialog = document.getElementById("new-trip-dialog");
      if (newTripDialog && typeof newTripDialog.showModal === "function") {
        newTripDialog.showModal();
        const destinationInput = newTripDialog.querySelector("[name='destination']");
        const tripTitleInput = newTripDialog.querySelector("[name='title']");
        if (destinationInput) destinationInput.value = selectedPlace;
        if (tripTitleInput && !tripTitleInput.value) tripTitleInput.value = "A trip to " + selectedPlace;
      }
    });
  }

  const menuToggle = document.querySelector(".workspace-menu-toggle");
  const navigation = document.getElementById("workspace-nav");

  if (menuToggle && navigation) {
    menuToggle.addEventListener("click", function () {
      const expanded = navigation.classList.toggle("open");
      menuToggle.setAttribute("aria-expanded", String(expanded));
      menuToggle.setAttribute("aria-label", expanded ? "Close menu" : "Open menu");
    });

    navigation.querySelectorAll("a").forEach(function (link) {
      link.addEventListener("click", function () {
        navigation.classList.remove("open");
        menuToggle.setAttribute("aria-expanded", "false");
      });
    });
  }

  document.querySelectorAll(".save-toggle").forEach(function (button) {
    button.addEventListener("click", function () {
      const saved = button.getAttribute("aria-pressed") !== "true";
      button.setAttribute("aria-pressed", String(saved));
      button.classList.toggle("saved", saved);
      const icon = button.querySelector("i");
      if (icon) icon.className = saved ? "bi bi-bookmark-heart-fill" : "bi bi-bookmark";
      const place = button.closest(".saved-place, .discovery-card");
      const nameElement = place ? place.querySelector("strong, h3") : null;
      const name = nameElement ? nameElement.textContent : "Place";

      if (button.closest(".saved-place") && !saved) {
        place.remove();
        const savedList = document.getElementById("saved-list");
        if (savedList && !savedList.querySelector(".saved-place")) {
          const emptyState = document.createElement("p");
          emptyState.className = "saved-empty";
          emptyState.textContent = "Your saved places will appear here. Save a destination below to get started.";
          savedList.appendChild(emptyState);
        }
        showToast(name + " removed from your saved places.");
      } else {
        showToast(saved ? name + " saved for later." : name + " removed from saved places.");
      }
    });
  });

  const search = document.getElementById("destination-search");
  const filterButtons = document.querySelectorAll(".filter-chip");
  const cards = document.querySelectorAll(".discovery-card");
  const emptySearch = document.getElementById("empty-search");
  let activeFilter = "all";

  function filterDestinations() {
    const query = search ? search.value.trim().toLowerCase() : "";
    let visibleCount = 0;

    cards.forEach(function (card) {
      const matchesType = activeFilter === "all" || card.dataset.type === activeFilter;
      const matchesText = !query || card.dataset.name.toLowerCase().includes(query);
      const visible = matchesType && matchesText;
      card.hidden = !visible;
      if (visible) visibleCount++;
    });

    if (emptySearch) emptySearch.hidden = visibleCount > 0;
  }

  filterButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      activeFilter = button.dataset.filter;
      filterButtons.forEach(function (item) {
        const active = item === button;
        item.classList.toggle("active", active);
        item.setAttribute("aria-pressed", String(active));
      });
      filterDestinations();
    });
  });

  if (search) search.addEventListener("input", filterDestinations);

  const tripForm = document.getElementById("new-trip-form");
  if (tripForm) {
    const startDate = tripForm.elements.start_date;
    startDate.min = new Date().toISOString().slice(0, 10);

    tripForm.addEventListener("submit", function (event) {
      event.preventDefault();
      if (!tripForm.reportValidity()) return;

      const title = tripForm.elements.title.value.trim();
      const destination = tripForm.elements.destination.value.trim();
      const type = tripForm.elements.trip_type.value;
      const date = new Date(startDate.value + "T00:00:00");
      const dateLabel = date.toLocaleDateString(undefined, { day: "numeric", month: "short" });
      const item = document.createElement("article");
      item.className = "trip-list-item";

      const image = document.createElement("div");
      image.className = "trip-list-image";
      image.innerHTML = '<span class="draft-trip-icon"><i class="bi bi-map"></i></span>';

      const info = document.createElement("div");
      info.className = "trip-list-info";
      const titleLine = document.createElement("div");
      titleLine.className = "trip-list-title";
      const titleElement = document.createElement("h3");
      titleElement.textContent = title;
      const status = document.createElement("span");
      status.className = "mini-status mini-status-blue";
      status.textContent = "Draft · Demo";
      titleLine.append(titleElement, status);
      const detail = document.createElement("p");
      detail.innerHTML = '<i class="bi bi-calendar3"></i> ' + dateLabel + ' · ' + type;
      const destinationLine = document.createElement("p");
      destinationLine.className = "new-trip-destination";
      destinationLine.textContent = destination;
      info.append(titleLine, detail, destinationLine);

      const cost = document.createElement("div");
      cost.className = "trip-list-cost";
      cost.innerHTML = "<small>Budget</small><strong>Not set</strong>";

      const action = document.createElement("button");
      action.className = "icon-action";
      action.type = "button";
      action.setAttribute("aria-label", "Sample draft added");
      action.innerHTML = '<i class="bi bi-check2"></i>';

      item.append(image, info, cost, action);
      document.getElementById("trip-list").prepend(item);
      tripForm.reset();
      document.getElementById("new-trip-dialog").close();
      showToast("Sample trip draft added to your list. It is not saved to a server.");
      document.getElementById("trips").scrollIntoView({ behavior: "smooth", block: "start" });
    });
  }
})();
