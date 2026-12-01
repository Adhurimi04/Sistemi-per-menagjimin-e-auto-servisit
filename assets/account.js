const accountForm = document.getElementById("account-form");
const accountStatus = document.getElementById("account-status");

function getDestination(user) {
  return user.role === "admin" || user.role === "mechanic"
    ? "frontend/index.html"
    : "dashboard.php";
}

async function submitAccountForm(event) {
  event.preventDefault();
  event.stopImmediatePropagation();
  if (!accountForm.checkValidity()) {
    accountForm.reportValidity();
    return;
  }
  const button = accountForm.querySelector('button[type="submit"]');
  const originalText = button.textContent;
  button.disabled = true;
  button.textContent = "Duke procesuar...";
  accountStatus.textContent = "";
  accountStatus.dataset.state = "pending";

  try {
    const details = Object.fromEntries(new FormData(accountForm));
    if (accountForm.dataset.action === "login") {
      await AutoProAPI.login(details.email, details.password);
      const { user } = await AutoProAPI.getSession();
      if (!user) {
        throw new Error("Hyrja u krye, por sesioni nuk u gjet. Provo përsëri.");
      }
      window.location.assign(getDestination(user));
    } else if (accountForm.dataset.action === "register") {
      await AutoProAPI.register(details);
      window.location.assign("dashboard.php");
    } else {
      throw new Error("Veprimi i formularit nuk njihet.");
    }
  } catch (error) {
    accountStatus.textContent =
      error instanceof Error ? error.message : "Kërkesa nuk u plotësua.";
    accountStatus.dataset.state = "error";
  } finally {
    button.disabled = false;
    button.textContent = originalText;
  }
}

accountForm.addEventListener("submit", submitAccountForm);

AutoProAPI.getSession()
  .then(({ user }) => {
    if (user) {
      window.location.replace(getDestination(user));
    }
  })
  .catch((error) => {
    console.error("Could not check the current Auto Pro session:", error);
  });
