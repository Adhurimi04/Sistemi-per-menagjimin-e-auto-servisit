const API_SCRIPT_URL = new URL(document.currentScript.src);
const API_BASE = new URL("../../backend/api/", API_SCRIPT_URL);
let csrfTokenPromise = null;

class AutoProApiError extends Error {
  constructor(message, status, data = null) {
    super(message);
    this.name = "AutoProApiError";
    this.status = status;
    this.data = data;
  }
}

async function request(endpoint, { method = "GET", body, cache = "no-store" } = {}) {
  const requestMethod = method.toUpperCase();
  const headers = { Accept: "application/json" };

  if (body !== undefined) {
    headers["Content-Type"] = "application/json";
  }
  if (requestMethod !== "GET") {
    headers["X-CSRF-Token"] = await getCsrfToken();
  }

  let response;
  try {
    response = await fetch(new URL(endpoint, API_BASE), {
      method: requestMethod,
      credentials: "same-origin",
      redirect: "error",
      referrerPolicy: "same-origin",
      cache,
      headers,
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
  } catch {
    throw new AutoProApiError(
      "Nuk u lidh me API-në. Kontrollo lidhjen, serverin dhe që frontend-i e backend-i të jenë në të njëjtin origin.",
      0
    );
  }

  let data;
  try {
    data = await response.json();
  } catch {
    throw new AutoProApiError(
      "Serveri ktheu një përgjigje që nuk është JSON e vlefshme.",
      response.status
    );
  }

  if (!response.ok || data?.success === false) {
    throw new AutoProApiError(
      data?.error || data?.message || `Gabim nga serveri (${response.status}).`,
      response.status,
      data
    );
  }

  return data;
}

async function getCsrfToken() {
  if (!csrfTokenPromise) {
    csrfTokenPromise = request("auth.php?action=csrf");
  }

  try {
    const result = await csrfTokenPromise;
    if (typeof result.csrfToken !== "string" || result.csrfToken === "") {
      throw new AutoProApiError("Serveri nuk ktheu token CSRF të vlefshëm.", 500, result);
    }
    return result.csrfToken;
  } catch (error) {
    csrfTokenPromise = null;
    throw error;
  }
}

function resetCsrfToken() {
  csrfTokenPromise = null;
}

const AutoProAPI = Object.freeze({
  getSession: () => request("auth.php?action=me"),
  loginFirebase: async (details) => {
    const result = await request("auth.php?action=login_firebase", {
      method: "POST",
      body: details,
    });
    resetCsrfToken();
    return result;
  },
  loginAdminFallback: async (email, password) => {
    const result = await request("auth.php?action=login_admin_fallback", {
      method: "POST",
      body: { email, password },
    });
    resetCsrfToken();
    return result;
  },
  registerFirebase: async (details) => {
    const result = await request("auth.php?action=register_firebase", {
      method: "POST",
      body: details,
    });
    resetCsrfToken();
    return result;
  },
  logout: async () => {
    const result = await request("auth.php?action=logout", {
      method: "POST",
      body: {},
    });
    resetCsrfToken();
    return result;
  },
  getTasks: () => request("tasks.php"),
  getServicePricing: () => request("tasks.php?action=pricing"),
  createTask: (task) => request("tasks.php", { method: "POST", body: task }),
  updateTaskStatus: (id, status) =>
    request("tasks.php", { method: "PUT", body: { id, status } }),
  updateTask: (task) => request("tasks.php", { method: "PUT", body: task }),
  updateMechanicBooking: (booking) =>
    request("tasks.php", { method: "PUT", body: { ...booking, resource: "booking" } }),
  deleteTask: (id) => request("tasks.php", { method: "DELETE", body: { id } }),
  getServices: () => request("services.php"),
  createService: (service) =>
    request("services.php", { method: "POST", body: service }),
  setServiceActive: (id, active) =>
    request("services.php", { method: "PATCH", body: { id, active } }),
  getBookings: () => request("bookings.php"),
  createBooking: (booking) =>
    request("bookings.php", { method: "POST", body: booking }),
  updateBooking: (booking) =>
    request("bookings.php", { method: "PATCH", body: booking }),
  deleteBooking: (id) =>
    request("bookings.php", { method: "DELETE", body: { id } }),
  getUsers: () => request("users.php"),
  createUser: (user) => request("users.php", { method: "POST", body: user }),
  updateUser: (user) => request("users.php", { method: "PATCH", body: user }),
  getAdminServices: () =>
    request("services_admin.php"),
  createAdminService: (service) =>
    request("services_admin.php", { method: "POST", body: { ...service, resource: "service" } }),
  updateAdminService: (service) =>
    request("services_admin.php", { method: "PUT", body: { ...service, resource: "service" } }),
  deleteAdminService: (id) =>
    request("services_admin.php", { method: "DELETE", body: { id, resource: "service" } }),
  createPromotion: (promotion) =>
    request("services_admin.php", { method: "POST", body: { ...promotion, resource: "promotion" } }),
  updatePromotion: (promotion) =>
    request("services_admin.php", { method: "PATCH", body: { ...promotion, resource: "promotion" } }),
  deletePromotion: (id) =>
    request("services_admin.php", { method: "DELETE", body: { id, resource: "promotion" } }),
  getChatbotUsage: () => request("chatbot.php"),
  askChatbot: (message) =>
    request("chatbot.php", { method: "POST", body: { message } }),
});

window.AutoProAPI = AutoProAPI;
window.AutoProApiError = AutoProApiError;
