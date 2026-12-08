// Registers the service worker and subscribes the current staff member to
// Web Push, once per browser. Skipped on the login page since there's no
// authenticated user yet to attach the subscription to.
(function () {
  if (!("serviceWorker" in navigator) || !("PushManager" in window)) return;
  if (window.location.pathname.replace(/\/$/, "").endsWith("/login")) return;

  const vapidKey = document.querySelector('meta[name="vapid-public-key"]')?.content;
  if (!vapidKey) return;

  function urlBase64ToUint8Array(base64String) {
    const padding = "=".repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, "+").replace(/_/g, "/");
    const rawData = window.atob(base64);
    return Uint8Array.from([...rawData].map((c) => c.charCodeAt(0)));
  }

  async function subscribe() {
    const registration = await navigator.serviceWorker.register("/sw.js");

    if (Notification.permission === "denied") return;
    const permission =
      Notification.permission === "granted" ? "granted" : await Notification.requestPermission();
    if (permission !== "granted") return;

    let subscription = await registration.pushManager.getSubscription();
    if (!subscription) {
      subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(vapidKey),
      });
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    await fetch("/push-subscribe", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": csrfToken || "",
        Accept: "application/json",
      },
      body: JSON.stringify(subscription.toJSON()),
    });
  }

  subscribe().catch(() => {});
})();
