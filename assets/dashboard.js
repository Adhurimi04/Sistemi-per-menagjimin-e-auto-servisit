const STATUS_LABELS = {
  pending: "Në pritje",
  confirmed: "E konfirmuar",
  in_progress: "Në proces",
  completed: "Përfunduar",
  cancelled: "Anuluar",
};

let currentUser;

function element(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function formatDate(value) {
  const date = new Date(`${value}T00:00:00`);
  return new Intl.DateTimeFormat("sq-XK", {
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(date);
}

function makeStat(label, value) {
  const card = element("article", "dashboard-stat");
  card.append(element("span", "", label), element("strong", "", String(value)));
  return card;
}

function renderStats(bookings) {
  const stats = document.getElementById("dashboard-stats");
  stats.replaceChildren();
  const pending = bookings.filter((booking) => booking.status === "pending").length;
  const active = bookings.filter((booking) =>
    ["confirmed", "in_progress"].includes(booking.status)
  ).length;
  stats.append(
    makeStat(currentUser.role === "admin" ? "Gjithsej rezervime" : "Rezervimet e tua", bookings.length),
    makeStat("Në pritje", pending),
    makeStat("Në proces", active)
  );
}

function appendDetail(card, label, value) {
  const row = element("p", "booking-detail");
  row.append(element("strong", "", `${label}: `), document.createTextNode(value || "—"));
  card.append(row);
}

function renderBookings(bookings) {
  renderStats(bookings);
  const list = document.getElementById("bookings-list");
  list.replaceChildren();
  if (!bookings.length) {
    list.append(element("p", "empty-state", "Nuk ka ende rezervime. Kërko termin tënd të parë më sipër."));
    return;
  }

  for (const booking of bookings) {
    const card = element("article", "booking-card");
    const heading = element("div", "booking-card-heading");
    const title = element("div");
    title.append(
      element("h3", "", booking.service_name),
      element("span", "booking-reference", `Rezervimi #${booking.id}`)
    );
    heading.append(title, element("span", `status-badge status-${booking.status}`, STATUS_LABELS[booking.status] || booking.status));
    card.append(heading);

    if (currentUser.role === "admin") {
      appendDetail(card, "Klienti", booking.customer_name);
      appendDetail(card, "Emaili", booking.customer_email);
      appendDetail(card, "Telefoni", booking.customer_phone);
    }
    appendDetail(card, "Data e preferuar", formatDate(booking.booking_date));
    appendDetail(card, "Vetura", booking.vehicle);
    appendDetail(card, "Kërkesa", booking.message);
    if (booking.admin_note) appendDetail(card, "Shënim nga servisi", booking.admin_note);
    appendDetail(card, "Krijuar më", new Date(booking.created_at).toLocaleString("sq-XK"));

    if (currentUser.role === "admin") {
      const controls = element("form", "booking-admin-controls");
      controls.dataset.bookingId = booking.id;
      const statusLabel = element("label", "", "Statusi");
      const status = element("select");
      status.name = "status";
      for (const [value, label] of Object.entries(STATUS_LABELS)) {
        const option = element("option", "", label);
        option.value = value;
        option.selected = booking.status === value;
        status.append(option);
      }
      statusLabel.append(status);
      const noteLabel = element("label", "", "Shënim për klientin");
      const note = element("textarea");
      note.name = "admin_note";
      note.rows = 2;
      note.maxLength = 3000;
      note.value = booking.admin_note || "";
      noteLabel.append(note);
      const save = element("button", "btn btn-primary", "Ruaj përditësimin");
      save.type = "submit";
      controls.append(statusLabel, noteLabel, save);
      card.append(controls);
    }
    list.append(card);
  }
}

function renderServices(services) {
  const select = document.getElementById("booking-service");
  select.replaceChildren(new Option("Zgjedh shërbimin", ""));
  for (const service of services.filter((item) => Number(item.active) === 1)) {
    select.add(new Option(service.name, service.id));
  }

  const adminList = document.getElementById("services-list");
  if (!adminList) return;
  adminList.replaceChildren();
  for (const service of services) {
    const row = element("div", "service-admin-row");
    const info = element("div");
    const nameInput = element("input");
    nameInput.value = service.name;
    nameInput.dataset.editServiceName = service.id;
    const descInput = element("input");
    descInput.value = service.description || "";
    descInput.dataset.editServiceDescription = service.id;
    const priceInput = element("input");
    priceInput.type = "number";
    priceInput.min = "0";
    priceInput.step = "0.01";
    priceInput.value = service.price || "0";
    priceInput.dataset.editServicePrice = service.id;
    const save = element("button", "btn btn-primary btn-small", "Ruaj");
    save.type = "button";
    save.dataset.editServiceId = service.id;
    info.append(
      element("strong", "", service.name),
      element("p", "", service.description || "Pa përshkrim"),
      element("span", "service-state", `Çmimi: ${Number(service.price || 0).toFixed(2)} €`),
      element("span", "service-state", Number(service.active) === 1 ? "Aktiv" : "Joaktiv")
    );
    const toggle = element("button", "btn btn-outline btn-small",
      Number(service.active) === 1 ? "Çaktivizo" : "Aktivizo");
    toggle.type = "button";
    toggle.dataset.serviceId = service.id;
    toggle.dataset.active = Number(service.active) === 1 ? "false" : "true";
    const edit = element("div", "service-edit-controls");
    edit.append(
      nameInput,
      descInput,
      priceInput,
      save
    );
    row.append(info, edit, toggle);
    adminList.append(row);
  }

  const promotionSelect = document.getElementById("promotion-service");
  if (promotionSelect) {
    promotionSelect.replaceChildren(new Option("Zgjedh shërbimin", ""));
    for (const service of services) {
      promotionSelect.add(new Option(service.name, service.id));
    }
  }
}

function renderPromotions(promotions) {
  const list = document.getElementById("promotions-list");
  if (!list) return;
  list.replaceChildren();
  if (!promotions.length) {
    list.append(element("p", "empty-state", "Nuk ka oferta."));
    return;
  }
  for (const promotion of promotions) {
    const row = element("div", "service-admin-row");
    row.append(
      element("div"),
    );
    const info = row.firstElementChild;
    info.append(
      element("strong", "", promotion.title),
      element("p", "", `${promotion.service_name} · ${promotion.discount_percent ? `${promotion.discount_percent}% zbritje` : `${promotion.offer_price} € ofertë`}`),
      element("span", "service-state", `${promotion.starts_at} – ${promotion.ends_at} · ${Number(promotion.active) === 1 ? "Aktive" : "Joaktive"}`)
    );
    const toggle = element("button", "btn btn-outline btn-small",
      Number(promotion.active) === 1 ? "Çaktivizo" : "Aktivizo");
    toggle.type = "button";
    toggle.dataset.promotionToggleId = promotion.id;
    toggle.dataset.promotionActive = Number(promotion.active) === 1 ? "false" : "true";
    const remove = element("button", "btn btn-outline btn-small", "Fshi");
    remove.type = "button";
    remove.dataset.promotionDeleteId = promotion.id;
    row.append(toggle, remove);
    list.append(row);
  }
}

function renderUsers(users) {
  const container = document.getElementById("clients-list");
  container.replaceChildren();
  const table = element("table", "data-table");
  const head = element("thead");
  const headerRow = element("tr");
  for (const label of ["Përdoruesi", "Emaili", "Telefoni", "Roli", "Targa", "Vetura #", "Regjistruar", "Veprimi"]) {
    headerRow.append(element("th", "", label));
  }
  head.append(headerRow);
  const body = element("tbody");
  for (const user of users) {
    const row = element("tr");
    for (const value of [
      user.name,
      user.email,
      user.phone,
      user.role === "admin" ? "Administrator" : user.role === "mechanic" ? "Mekanik" : "Klient",
    ]) {
      row.append(element("td", "", value));
    }
    const plateCell = element("td");
    if (user.role === "client") {
      const plateInput = element("input");
      plateInput.type = "text";
      plateInput.maxLength = 30;
      plateInput.value = user.vehicle_plate || "";
      plateInput.dataset.userPlateId = user.id;
      plateInput.setAttribute("aria-label", `Targa e veturës së ${user.name}`);
      plateCell.append(plateInput);
    } else {
      plateCell.textContent = "—";
    }
    row.append(plateCell);
    const vehicleCell = element("td");
    const vehicleInput = element("input");
    vehicleInput.type = "number";
    vehicleInput.min = "1";
    vehicleInput.value = user.vehicle_id || "";
    vehicleInput.dataset.userVehicleId = user.id;
    vehicleInput.setAttribute("aria-label", `ID e veturës së ${user.name}`);
    vehicleCell.append(vehicleInput);
    row.append(vehicleCell);
    row.append(element("td", "", new Date(user.created_at).toLocaleDateString("sq-XK")));
    const action = element("td");
    if (Number(user.id) === Number(currentUser.id)) {
      action.textContent = "Llogaria jote";
    } else {
      const controls = element("div", "user-actions");
      const role = element("select");
      role.dataset.userId = user.id;
      role.setAttribute("aria-label", `Roli i ${user.name}`);
      role.add(new Option("Klient", "client", false, user.role === "client"));
      role.add(new Option("Administrator", "admin", false, user.role === "admin"));
      role.add(new Option("Mekanik", "mechanic", false, user.role === "mechanic"));
      controls.append(role);
      const activeButton = element(
        "button",
        "btn btn-outline btn-small",
        Number(user.is_active) === 1 ? "Çaktivizo" : "Aktivizo"
      );
      activeButton.type = "button";
      activeButton.dataset.userActiveId = user.id;
      activeButton.dataset.active = Number(user.is_active) === 1 ? "false" : "true";
      controls.append(activeButton);
      action.append(controls);
    }
    row.append(action);
    body.append(row);
  }
  table.append(head, body);
  container.append(table);
}

async function reloadUsers() {
  const { users } = await AutoProAPI.getUsers();
  renderUsers(users);
}

function setMessage(node, text, state) {
  node.textContent = text;
  node.dataset.state = state;
}

function showDashboardError(node, error) {
  if (error instanceof AutoProApiError && error.status === 401) {
    window.location.replace("login.php");
    return;
  }
  setMessage(
    node,
    error instanceof Error ? error.message : "Kërkesa nuk u plotësua.",
    "error"
  );
}

async function initializeDashboard() {
  const { user } = await AutoProAPI.getSession();
  if (!user) {
    window.location.replace("login.php");
    return;
  }
  currentUser = user;
  document.getElementById("dashboard-name").textContent = user.name.split(" ")[0];
  document.getElementById("dashboard-role").textContent =
    user.role === "admin" ? "PANELI I ADMINISTRATORIT" : "LLOGARIA E KLIENTIT";
  document.getElementById("dashboard-intro").textContent =
    user.role === "admin"
      ? "Menaxho klientët, shërbimet dhe të gjitha rezervimet e autoservisit."
      : `Llogaria jote: ${user.email} · ${user.phone}. Kërko termin dhe ndiq përditësimet.`;
  document.getElementById("history-title").textContent =
    user.role === "admin" ? "Të gjitha rezervimet" : "Historiku yt";
  document.querySelector(".dashboard-task-link").textContent =
    user.role === "admin"
      ? "Hap punët e servisit për të regjistruar punën dhe faturën ↗"
      : "Shiko punët e servisit dhe faturat PDF ↗";

  if (user.role === "admin") {
    document.getElementById("booking-panel").hidden = true;
    document.querySelectorAll(".admin-only").forEach((panel) => { panel.hidden = false; });
  }

  const [bookingsResult, servicesResult] = await Promise.all([
    AutoProAPI.getBookings(),
    user.role === "admin" ? AutoProAPI.getAdminServices() : AutoProAPI.getServices(),
  ]);
  renderBookings(bookingsResult.bookings);
  renderServices(servicesResult.services);

  if (user.role === "admin") {
    renderPromotions(Array.isArray(servicesResult.promotions) ? servicesResult.promotions : []);
    await reloadUsers();
  }
}

document.getElementById("create-user-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = form.querySelector('button[type="submit"]');
  const status = document.getElementById("create-user-status");
  const payload = Object.fromEntries(new FormData(form));
  button.disabled = true;
  setMessage(status, "Duke krijuar llogarinë...", "pending");
  try {
    await AutoProAPI.createUser(payload);
    form.reset();
    await reloadUsers();
    setMessage(status, "Llogaria u krijua me sukses.", "success");
  } catch (error) {
    showDashboardError(status, error);
  } finally {
    button.disabled = false;
  }
});

document.getElementById("user-role").addEventListener("change", (event) => {
  const plate = document.getElementById("user-plate");
  const isClient = event.target.value === "client";
  plate.disabled = !isClient;
  if (!isClient) plate.value = "";
});

document.getElementById("dashboard-booking-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = form.querySelector('button[type="submit"]');
  const status = document.getElementById("booking-status");
  button.disabled = true;
  setMessage(status, "Duke regjistruar rezervimin...", "pending");
  try {
    const payload = Object.fromEntries(new FormData(form));
    payload.service_id = Number(payload.service_id);
    const result = await AutoProAPI.createBooking(payload);

    let emailSent = false;
    if (window.emailjs) {
      try {
        await emailjs.send(
          "service_gm23eth",
          "template_bfr4xku",
          {
            to_email: "adhurimmehmetii2006@gmail.com",
            name: result.booking.name,
            email: result.booking.email,
            phone: result.booking.phone,
            service: result.booking.service,
            date: result.booking.date,
            car: result.booking.car,
            message: result.booking.message,
          },
          { publicKey: "E8qxRPZZ8vkyPirDz" }
        );
        emailSent = true;
      } catch (error) {
        console.error("EmailJS booking notification failed:", error);
      }
    }

    form.reset();
    setMessage(
      status,
      emailSent
        ? `${result.message} Njoftimi u dërgua edhe me email.`
        : `${result.message} Njoftimi me email nuk u dërgua; kërkesa është ruajtur në llogari.`,
      emailSent ? "success" : "pending"
    );
    const bookingsResult = await AutoProAPI.getBookings();
    renderBookings(bookingsResult.bookings);
  } catch (error) {
    showDashboardError(status, error);
  } finally {
    button.disabled = false;
  }
});

document.getElementById("bookings-list").addEventListener("submit", async (event) => {
  if (!event.target.matches(".booking-admin-controls")) return;
  event.preventDefault();
  const form = event.target;
  const button = form.querySelector('button[type="submit"]');
  button.disabled = true;
  try {
    const nextStatus = form.elements.status.value;
    await AutoProAPI.updateBooking({
      id: Number(form.dataset.bookingId),
      status: nextStatus,
      admin_note: form.elements.admin_note.value.trim(),
    });
    let message = "Rezervimi u përditësua.";
    if (nextStatus === "completed") {
      const { data: tasks } = await AutoProAPI.getTasks();
      const linkedTask = tasks.find(
        (task) => Number(task.booking_id) === Number(form.dataset.bookingId)
      );
      if (linkedTask && linkedTask.status !== "DONE") {
        await AutoProAPI.updateTaskStatus(Number(linkedTask.id), "DONE");
        message = "Rezervimi dhe puna u shënuan si të përfunduara; fatura është e disponueshme për klientin.";
      } else if (!linkedTask) {
        message += " Regjistro punën dhe çmimin në panelin e punëve për ta krijuar faturën.";
      }
    }
    const { bookings } = await AutoProAPI.getBookings();
    renderBookings(bookings);
    setMessage(document.getElementById("dashboard-status"), message, "success");
  } catch (error) {
    showDashboardError(document.getElementById("dashboard-status"), error);
    button.disabled = false;
  }
});

document.getElementById("service-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = form.querySelector('button[type="submit"]');
  button.disabled = true;
  try {
    const payload = Object.fromEntries(new FormData(form));
    payload.price = Number(payload.price);
    await AutoProAPI.createAdminService(payload);
    form.reset();
    const { services, promotions } = await AutoProAPI.getAdminServices();
    renderServices(services);
    renderPromotions(promotions);
    setMessage(document.getElementById("dashboard-status"), "Shërbimi u shtua.", "success");
  } catch (error) {
    showDashboardError(document.getElementById("dashboard-status"), error);
  } finally {
    button.disabled = false;
  }
});

document.getElementById("services-list").addEventListener("click", async (event) => {
  const editButton = event.target.closest("button[data-edit-service-id]");
  if (editButton) {
    const id = Number(editButton.dataset.editServiceId);
    const row = editButton.closest(".service-admin-row");
    const name = row.querySelector(`[data-edit-service-name="${id}"]`).value.trim();
    const description = row.querySelector(`[data-edit-service-description="${id}"]`).value.trim();
    const price = Number(row.querySelector(`[data-edit-service-price="${id}"]`).value);
    const activeText = row.querySelector(".service-state")?.textContent;
    const service = (await AutoProAPI.getAdminServices()).services.find((item) => Number(item.id) === id);
    try {
      await AutoProAPI.updateAdminService({
        id,
        name,
        description,
        price,
        active: service ? Number(service.active) === 1 : true,
      });
      const result = await AutoProAPI.getAdminServices();
      renderServices(result.services);
      renderPromotions(result.promotions);
      setMessage(document.getElementById("dashboard-status"), "Shërbimi u përditësua.", "success");
    } catch (error) {
      showDashboardError(document.getElementById("dashboard-status"), error);
    }
    return;
  }
  const button = event.target.closest("button[data-service-id]");
  if (!button) return;
  button.disabled = true;
  try {
    const id = Number(button.dataset.serviceId);
    const result = await AutoProAPI.getAdminServices();
    const service = result.services.find((item) => Number(item.id) === id);
    await AutoProAPI.updateAdminService({
      id,
      name: service.name,
      description: service.description,
      price: Number(service.price),
      active: button.dataset.active === "true",
    });
    const refreshed = await AutoProAPI.getAdminServices();
    const { services } = refreshed;
    renderServices(services);
    renderPromotions(refreshed.promotions);
  } catch (error) {
    showDashboardError(document.getElementById("dashboard-status"), error);
    button.disabled = false;
  }
});

document.getElementById("clients-list").addEventListener("change", async (event) => {
  if (event.target.matches("input[data-user-vehicle-id], input[data-user-plate-id]")) {
    const input = event.target;
    input.disabled = true;
    try {
      const payload = { id: Number(input.dataset.userVehicleId || input.dataset.userPlateId) };
      if (input.matches("[data-user-vehicle-id]")) {
        payload.vehicle_id = input.value === "" ? null : Number(input.value);
      } else {
        payload.vehicle_plate = input.value.trim();
      }
      await AutoProAPI.updateUser(payload);
      await reloadUsers();
      setMessage(document.getElementById("dashboard-status"), "Të dhënat e përdoruesit u përditësuan.", "success");
    } catch (error) {
      showDashboardError(document.getElementById("dashboard-status"), error);
      input.disabled = false;
    }
    return;
  }
  if (!event.target.matches("select[data-user-id]")) return;
  const select = event.target;
  select.disabled = true;
  try {
    await AutoProAPI.updateUser({ id: Number(select.dataset.userId), role: select.value });
    await reloadUsers();
    setMessage(document.getElementById("dashboard-status"), "Roli u përditësua.", "success");
  } catch (error) {
    showDashboardError(document.getElementById("dashboard-status"), error);
    select.disabled = false;
  }
});

document.getElementById("clients-list").addEventListener("click", async (event) => {
  const button = event.target.closest("button[data-user-active-id]");
  if (!button) return;
  button.disabled = true;
  try {
    await AutoProAPI.updateUser({
      id: Number(button.dataset.userActiveId),
      is_active: button.dataset.active === "true",
    });
    await reloadUsers();
    setMessage(
      document.getElementById("dashboard-status"),
      button.dataset.active === "true" ? "Llogaria u aktivizua." : "Llogaria u çaktivizua.",
      "success"
    );
  } catch (error) {
    showDashboardError(document.getElementById("dashboard-status"), error);
    button.disabled = false;
  }
});

document.getElementById("logout-button").addEventListener("click", async (event) => {
  const button = event.currentTarget;
  button.disabled = true;
  try {
    await AutoProAPI.logout();
    window.location.replace("login.php");
  } catch (error) {
    showDashboardError(document.getElementById("dashboard-status"), error);
    button.disabled = false;
  }
});

const bookingDate = document.getElementById("booking-date");
const now = new Date();
bookingDate.min = new Date(now.getTime() - now.getTimezoneOffset() * 60000)
  .toISOString()
  .slice(0, 10);

initializeDashboard().catch((error) => {
  console.error("Could not load Auto Pro dashboard:", error);
  showDashboardError(document.getElementById("dashboard-status"), error);
});
