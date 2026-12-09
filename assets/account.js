import {
  createUserWithEmailAndPassword,
  sendEmailVerification,
  sendPasswordResetEmail,
  signInWithEmailAndPassword,
  signOut,
} from "https://www.gstatic.com/firebasejs/10.12.0/firebase-auth.js";
import { auth } from "./firebase-config.js";

const accountForm = document.getElementById("account-form");
const accountStatus = document.getElementById("account-status");
const resendVerificationButton = document.getElementById("resend-verification");
const forgotPasswordForm = document.getElementById("forgot-password-form");
let pendingVerificationEmail = "";
let pendingVerificationPassword = "";

function setMessage(node, text, state) {
  if (!node) return;
  node.textContent = text;
  node.dataset.state = state;
}

function showResendVerification(email, password = "") {
  pendingVerificationEmail = email || "";
  pendingVerificationPassword = password;
  if (resendVerificationButton) resendVerificationButton.hidden = false;
}

function getDestination(user) {
  return user.role === "admin" || user.role === "mechanic"
    ? "frontend/index.html"
    : "dashboard.php";
}

function firebaseErrorMessage(error) {
  const messages = {
    "auth/email-already-in-use": "Ky email është regjistruar tashmë. Provo të kyçesh.",
    "auth/invalid-email": "Shkruaj një adresë emaili të vlefshme.",
    "auth/weak-password": "Fjalëkalimi duhet të ketë të paktën 6 karaktere.",
    "auth/user-disabled": "Kjo llogari është çaktivizuar.",
    "auth/too-many-requests": "U bënë shumë përpjekje. Provo përsëri më vonë.",
    "auth/network-request-failed": "Lidhja me Firebase dështoi. Kontrollo internetin dhe provo përsëri.",
    "auth/invalid-credential": "Emaili ose fjalëkalimi nuk është i saktë.",
    "auth/user-not-found": "Emaili ose fjalëkalimi nuk është i saktë.",
  };
  return messages[error?.code] || error?.message || "Kërkesa nuk u plotësua.";
}

async function finishPhpLogin() {
  const { user } = await AutoProAPI.getSession();
  if (!user) throw new Error("Hyrja u krye, por sesioni nuk u gjet. Provo përsëri.");
  window.location.assign(getDestination(user));
}

async function registerWithFirebase(details) {
  const credential = await createUserWithEmailAndPassword(auth, details.email, details.password);
  showResendVerification(details.email);
  await sendEmailVerification(credential.user);
  const idToken = await credential.user.getIdToken(true);
  await AutoProAPI.registerFirebase({
    first_name: details.first_name,
    last_name: details.last_name,
    phone: details.phone,
    email: details.email,
    firebase_uid: credential.user.uid,
    id_token: idToken,
  });
  setMessage(
    accountStatus,
    "Regjistrimi u krye! Hapni Gmail-in tuaj (kontrolloni edhe dosjen Spam) dhe klikoni linkun e verifikimit përpara se të kyçeni.",
    "success"
  );
}

async function loginWithFirebase(details) {
  let credential;
  try {
    credential = await signInWithEmailAndPassword(auth, details.email, details.password);
  } catch (error) {
    if (["auth/user-not-found", "auth/invalid-credential"].includes(error?.code)) {
      await signOut(auth).catch(() => {});
      await AutoProAPI.loginAdminFallback(details.email, details.password);
      await finishPhpLogin();
      return;
    }
    throw error;
  }

  const firebaseUser = credential.user;
  await firebaseUser.reload();
  if (!firebaseUser.emailVerified) {
    showResendVerification(details.email, details.password);
    await signOut(auth);
    setMessage(
      accountStatus,
      "Email-i juaj nuk është verifikuar ende. Klikoni linkun e dërguar në Gmail",
      "error"
    );
    return;
  }

  try {
    const idToken = await firebaseUser.getIdToken(true);
    await AutoProAPI.loginFirebase({
      email: firebaseUser.email,
      firebase_uid: firebaseUser.uid,
      id_token: idToken,
    });
    await finishPhpLogin();
  } catch (error) {
    await signOut(auth).catch(() => {});
    throw error;
  }
}

if (accountForm) {
  accountForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!accountForm.checkValidity()) {
      accountForm.reportValidity();
      return;
    }

    const button = accountForm.querySelector('button[type="submit"]');
    const originalText = button.textContent;
    button.disabled = true;
    button.textContent = "Duke procesuar...";
    setMessage(accountStatus, "", "pending");

    const details = Object.fromEntries(new FormData(accountForm));
    try {
      if (accountForm.dataset.action === "login") {
        await loginWithFirebase(details);
      } else if (accountForm.dataset.action === "register") {
        await registerWithFirebase(details);
      } else {
        throw new Error("Veprimi i formularit nuk njihet.");
      }
    } catch (error) {
      const message = window.AutoProApiError && error instanceof window.AutoProApiError
        ? error.message
        : firebaseErrorMessage(error);
      setMessage(accountStatus, message, "error");
    } finally {
      button.disabled = false;
      button.textContent = originalText;
    }
  });
}

resendVerificationButton?.addEventListener("click", async () => {
  const button = resendVerificationButton;
  button.disabled = true;
  let signedInForResend = false;
  try {
    if (!pendingVerificationEmail) throw new Error("Shkruaj emailin dhe provo përsëri.");
    let user = auth.currentUser;
    if (!user || user.email?.toLowerCase() !== pendingVerificationEmail.toLowerCase()) {
      if (!pendingVerificationPassword) throw new Error("Kyçu përsëri për të ridërguar linkun.");
      user = (await signInWithEmailAndPassword(
        auth,
        pendingVerificationEmail,
        pendingVerificationPassword
      )).user;
      signedInForResend = true;
    }
    await user.reload();
    if (user.emailVerified) {
      setMessage(accountStatus, "Emaili është verifikuar. Mund të kyçeni tani.", "success");
      return;
    }
    await sendEmailVerification(user);
    setMessage(accountStatus, "Linku i verifikimit u ridërgua në Gmail-in tuaj.", "success");
  } catch (error) {
    setMessage(accountStatus, firebaseErrorMessage(error), "error");
  } finally {
    if (signedInForResend) await signOut(auth).catch(() => {});
    button.disabled = false;
  }
});

const forgotPasswordLink = document.getElementById("forgot-password-link");
if (forgotPasswordLink && forgotPasswordForm) {
  forgotPasswordLink.addEventListener("click", () => {
    const currentEmail = document.getElementById("email")?.value.trim();
    if (currentEmail) forgotPasswordForm.elements.email.value = currentEmail;
    forgotPasswordForm.hidden = false;
    forgotPasswordForm.elements.email.focus();
  });

  forgotPasswordForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = forgotPasswordForm.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      const email = forgotPasswordForm.elements.email.value.trim();
      await sendPasswordResetEmail(auth, email);
      setMessage(accountStatus, "Linku për rivendosjen e fjalëkalimit u dërgua në Gmail-in tuaj.", "success");
    } catch (error) {
      setMessage(accountStatus, firebaseErrorMessage(error), "error");
    } finally {
      button.disabled = false;
    }
  });
}

window.addEventListener("DOMContentLoaded", () => {
  AutoProAPI.getSession()
    .then(({ user }) => {
      if (user) window.location.replace(getDestination(user));
    })
    .catch((error) => {
      console.error("Could not check the current Auto Pro session:", error);
    });
}, { once: true });
