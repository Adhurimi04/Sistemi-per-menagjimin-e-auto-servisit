window.currentUser = null;

document.querySelectorAll(".nav-links a").forEach((link) => {
  link.addEventListener("click", () => {
    document.getElementById("menu-toggle").checked = false;
  });
});

const dateInput = document.getElementById("date");
const today = new Date();
const localToday = new Date(today.getTime() - today.getTimezoneOffset() * 60000)
  .toISOString()
  .split("T")[0];
dateInput.min = localToday;

const bookingForm = document.getElementById("booking-form");
const formStatus = document.getElementById("form-status");
const submitButton = bookingForm.querySelector('button[type="submit"]');
const submitButtonText = submitButton.innerHTML;
const bookingAuthRequired = document.getElementById("booking-auth-required");
const serviceSelect = document.getElementById("service");

async function initAuth() {
  const { user } = await AutoProAPI.getSession();
  window.currentUser = user;
  return user;
}

function renderRoleUI() {
  const user = window.currentUser;
  if (!user) {
    bookingAuthRequired.hidden = false;
    bookingForm.hidden = true;
    return;
  }

  document.getElementById("name").value = user.name;
  document.getElementById("phone").value = user.phone;
  bookingAuthRequired.hidden = true;
  bookingForm.hidden = false;
}

async function initializeBookingForm() {
  const [user, servicesData] = await Promise.all([
    initAuth(),
    AutoProAPI.getServices(),
  ]);

  serviceSelect.replaceChildren(new Option("Zgjedh shërbimin", ""));
  for (const service of servicesData.services) {
    serviceSelect.add(new Option(service.name, service.id));
  }

  window.currentUser = user;
  renderRoleUI();
}

initializeBookingForm().catch((error) => {
  console.error("Could not initialize booking form:", error);
  bookingAuthRequired.hidden = false;
  const notice = document.createElement("p");
  notice.className = "form-disclaimer";
  notice.textContent = "Formulari nuk u ngarkua. Rifresko faqen ose kyçu përsëri.";
  bookingAuthRequired.append(notice);
});

bookingForm.addEventListener("submit", async (event) => {
  event.preventDefault();

  const formData = new FormData(bookingForm);
  submitButton.disabled = true;
  submitButton.textContent = "Duke dërguar...";
  formStatus.textContent = "Rezervimi juaj po ruhet...";
  formStatus.dataset.state = "pending";

  try {
    const result = await AutoProAPI.createBooking({
      service_id: Number(formData.get("service")),
      booking_date: formData.get("date"),
      vehicle: String(formData.get("car")).trim(),
      message: String(formData.get("message")).trim(),
    });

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

    formStatus.textContent = emailSent
      ? `Faleminderit, ${result.booking.name}! Rezervimi u ruajt dhe njoftimi u dërgua me email.`
      : "Rezervimi u ruajt me sukses, por njoftimi me email nuk u dërgua. Mund ta shohësh te historiku në llogarinë tënde.";
    formStatus.dataset.state = "success";
    document.getElementById("date").value = "";
    document.getElementById("car").value = "";
    document.getElementById("message").value = "";
    dateInput.min = localToday;
  } catch (error) {
    if (error instanceof AutoProApiError && error.status === 401) {
      bookingAuthRequired.hidden = false;
      bookingForm.hidden = true;
    }
    console.error("Booking submission failed:", error);
    formStatus.textContent =
      error instanceof Error ? error.message : "Rezervimi nuk u dërgua. Provo përsëri.";
    formStatus.dataset.state = "error";
  } finally {
    submitButton.disabled = false;
    submitButton.innerHTML = submitButtonText;
  }
});
