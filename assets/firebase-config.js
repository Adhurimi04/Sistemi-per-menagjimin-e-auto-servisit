import { initializeApp } from "https://www.gstatic.com/firebasejs/10.12.0/firebase-app.js";
import { getAuth } from "https://www.gstatic.com/firebasejs/10.12.0/firebase-auth.js";

const firebaseConfig = {
  // Values are copied from Firebase Console > Project settings > Your apps.
  apiKey: "AIzaSyAXDNRFzPHg9HUogrNATKqwZdSJdhLv6ts",
  authDomain: "autopro-3b62a.firebaseapp.com",
  projectId: "autopro-3b62a",
  storageBucket: "autopro-3b62a.firebasestorage.app",
  messagingSenderId: "1035239357947",
  appId: "1:1035239357947:web:3a4fac48dd6d954786df5e",
  measurementId: "G-W5YTMTEG3Q",
};

const app = initializeApp(firebaseConfig);
export const auth = getAuth(app);
