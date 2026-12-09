const adminServicePanel = document.getElementById("admin-services");
const serviceForm = document.getElementById("admin-service-form");
const promotionForm = document.getElementById("admin-promotion-form");
let adminServiceData = [];
let promotionData = [];

function setAdminStatus(id, message, state = "") {
  const node = document.getElementById(id);
  node.textContent = message;
  node.dataset.state = state;
}

function renderAdminServices() {
  const list = document.getElementById("admin-service-list");
  const serviceSelect = document.getElementById("admin-promotion-service");
  list.replaceChildren();
  serviceSelect.replaceChildren(new Option("Zgjedh shërbimin", ""));

  for (const service of adminServiceData) {
    serviceSelect.add(new Option(service.name, service.id));
    const row = document.createElement("article");
    row.className = "admin-record";
    const details = document.createElement("div");
    const title = document.createElement("strong");
    title.textContent = service.name;
    const summary = document.createElement("p");
    summary.textContent = `${Number(service.price).toFixed(2)} EUR · ${Number(service.active) === 1 ? "Aktiv" : "Joaktiv"}`;
    details.append(title, summary);
    const actions = document.createElement("div");
    actions.className = "admin-record-actions";
    const edit = document.createElement("button");
    edit.type = "button";
    edit.className = "btn btn-outline";
    edit.textContent = "Ndrysho";
    edit.addEventListener("click", () => {
      serviceForm.elements.id.value = service.id;
      serviceForm.elements.name.value = service.name;
      serviceForm.elements.description.value = service.description || "";
      serviceForm.elements.price.value = Number(service.price).toFixed(2);
      serviceForm.elements.active.checked = Number(service.active) === 1;
      document.getElementById("admin-service-form-title").textContent = "Ndrysho shërbimin";
      document.getElementById("admin-service-cancel").hidden = false;
      serviceForm.scrollIntoView({ behavior: "smooth", block: "center" });
    });
    const remove = document.createElement("button");
    remove.type = "button";
    remove.className = "btn btn-outline";
    remove.textContent = "Fshi";
    remove.addEventListener("click", async () => {
      if (!window.confirm(`Të fshihet shërbimi "${service.name}"?`)) return;
      try {
        await AutoProAPI.deleteAdminService(service.id);
        await loadAdminServices();
        window.dispatchEvent(new Event("auto-pro-services-updated"));
      } catch (error) {
        setAdminStatus("admin-service-status", error.message || "Shërbimi nuk u fshi.", "error");
      }
    });
    actions.append(edit, remove);
    row.append(details, actions);
    list.append(row);
  }
}

function renderPromotions() {
  const list = document.getElementById("admin-promotion-list");
  list.replaceChildren();
  for (const promotion of promotionData) {
    const row = document.createElement("article");
    row.className = "admin-record";
    const details = document.createElement("div");
    const title = document.createElement("strong");
    title.textContent = promotion.title;
    const terms = document.createElement("p");
    const discount = promotion.discount_percent
      ? `${promotion.discount_percent}% zbritje`
      : `${Number(promotion.offer_price).toFixed(2)} EUR`;
    terms.textContent = `${promotion.service_name} · ${discount} · deri ${promotion.ends_at}`;
    details.append(title, terms);
    const actions = document.createElement("div");
    actions.className = "admin-record-actions";
    const toggle = document.createElement("button");
    toggle.type = "button";
    toggle.className = "btn btn-outline";
    toggle.textContent = Number(promotion.active) === 1 ? "Çaktivizo" : "Aktivizo";
    toggle.addEventListener("click", async () => {
      try {
        await AutoProAPI.updatePromotion({ id: promotion.id, active: Number(promotion.active) !== 1 });
        await loadAdminServices();
        window.dispatchEvent(new Event("auto-pro-services-updated"));
      } catch (error) {
        setAdminStatus("admin-promotion-status", error.message || "Oferta nuk u përditësua.", "error");
      }
    });
    const remove = document.createElement("button");
    remove.type = "button";
    remove.className = "btn btn-outline";
    remove.textContent = "Fshi";
    remove.addEventListener("click", async () => {
      try {
        await AutoProAPI.deletePromotion(promotion.id);
        await loadAdminServices();
        window.dispatchEvent(new Event("auto-pro-services-updated"));
      } catch (error) {
        setAdminStatus("admin-promotion-status", error.message || "Oferta nuk u fshi.", "error");
      }
    });
    actions.append(toggle, remove);
    row.append(details, actions);
    list.append(row);
  }
}

async function loadAdminServices() {
  const result = await AutoProAPI.getAdminServices();
  adminServiceData = result.services || [];
  promotionData = result.promotions || [];
  renderAdminServices();
  renderPromotions();
}

if (adminServicePanel) {
  AutoProAPI.getSession().then(({ user }) => {
    if (!user || user.role !== "admin") return;
    adminServicePanel.hidden = false;
    document.getElementById("frontend-admin-services-link").hidden = false;
    loadAdminServices().catch((error) => {
      setAdminStatus("admin-service-status", error.message || "Paneli nuk u ngarkua.", "error");
    });
  }).catch((error) => console.error("Could not authorize admin service panel:", error));

  serviceForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = new FormData(serviceForm);
    const id = String(form.get("id") || "");
    const service = {
      id: id ? Number(id) : undefined,
      name: String(form.get("name")).trim(),
      description: String(form.get("description") || "").trim(),
      price: Number(form.get("price")),
      active: serviceForm.elements.active.checked,
    };
    try {
      if (id) await AutoProAPI.updateAdminService(service);
      else await AutoProAPI.createAdminService(service);
      serviceForm.reset();
      serviceForm.elements.id.value = "";
      serviceForm.elements.active.checked = true;
      document.getElementById("admin-service-form-title").textContent = "Shto shërbim";
      document.getElementById("admin-service-cancel").hidden = true;
      setAdminStatus("admin-service-status", "Shërbimi u ruajt.", "success");
      await loadAdminServices();
      window.dispatchEvent(new Event("auto-pro-services-updated"));
    } catch (error) {
      setAdminStatus("admin-service-status", error.message || "Shërbimi nuk u ruajt.", "error");
    }
  });

  document.getElementById("admin-service-cancel").addEventListener("click", () => {
    serviceForm.reset();
    serviceForm.elements.id.value = "";
    serviceForm.elements.active.checked = true;
    document.getElementById("admin-service-form-title").textContent = "Shto shërbim";
    document.getElementById("admin-service-cancel").hidden = true;
  });

  promotionForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = new FormData(promotionForm);
    const discount = String(form.get("discount_percent") || "");
    const offerPrice = String(form.get("offer_price") || "");
    const promotion = {
      service_id: Number(form.get("service_id")),
      title: String(form.get("title")).trim(),
      discount_percent: discount ? Number(discount) : null,
      offer_price: offerPrice ? Number(offerPrice) : null,
      starts_at: String(form.get("starts_at")).replace("T", " ") + ":00",
      ends_at: String(form.get("ends_at")).replace("T", " ") + ":00",
      active: promotionForm.elements.active.checked,
    };
    try {
      await AutoProAPI.createPromotion(promotion);
      promotionForm.reset();
      promotionForm.elements.active.checked = true;
      setAdminStatus("admin-promotion-status", "Oferta u krijua.", "success");
      await loadAdminServices();
      window.dispatchEvent(new Event("auto-pro-services-updated"));
    } catch (error) {
      setAdminStatus("admin-promotion-status", error.message || "Oferta nuk u krijua.", "error");
    }
  });
}

const chatToggle = document.getElementById("chat-toggle");
const chatPanel = document.getElementById("chat-panel");
const chatForm = document.getElementById("chat-form");
const chatMessages = document.getElementById("chat-messages");
const chatRemaining = document.getElementById("chat-remaining");

function updateChatRemaining(data) {
  chatRemaining.textContent = `${data.remaining}/${data.limit} pyetje të mbetura sot`;
  chatForm.elements.message.disabled = Number(data.remaining) <= 0;
  chatForm.querySelector('button[type="submit"]').disabled = Number(data.remaining) <= 0;
}

function addChatMessage(text, role) {
  const message = document.createElement("p");
  message.className = `chat-message ${role}`;
  message.textContent = text;
  chatMessages.append(message);
  chatMessages.scrollTop = chatMessages.scrollHeight;
}

chatToggle.addEventListener("click", async () => {
  chatPanel.hidden = false;
  chatToggle.setAttribute("aria-expanded", "true");
  chatToggle.hidden = true;
  try {
    updateChatRemaining(await AutoProAPI.getChatbotUsage());
  } catch (error) {
    chatRemaining.textContent = error.message || "Limiti nuk u ngarkua.";
  }
});

document.getElementById("chat-close").addEventListener("click", () => {
  chatPanel.hidden = true;
  chatToggle.hidden = false;
  chatToggle.setAttribute("aria-expanded", "false");
});

chatForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const input = chatForm.elements.message;
  const message = input.value.trim();
  if (!message) return;
  addChatMessage(message, "user");
  input.value = "";
  input.disabled = true;
  chatForm.querySelector('button[type="submit"]').disabled = true;
  try {
    const result = await AutoProAPI.askChatbot(message);
    addChatMessage(result.answer, "assistant");
    updateChatRemaining(result);
  } catch (error) {
    addChatMessage(error.message || "Nuk mundëm ta përpunojmë pyetjen.", "assistant");
    if (error.data?.remaining !== undefined) {
      updateChatRemaining({ ...error.data, limit: error.data.limit || 3 });
    }
  } finally {
    if (Number(chatRemaining.textContent.match(/^(\d+)/)?.[1] || 1) > 0) {
      input.disabled = false;
      chatForm.querySelector('button[type="submit"]').disabled = false;
    }
    input.focus();
  }
});