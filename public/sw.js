/**
 * One service worker for both background push (FCM) and PWA caching, since a
 * scope can only have one controller.
 *
 * Vite never processes this file, so `import.meta.env` is unavailable. The
 * Firebase config arrives as a query string at registration time — see
 * `resources/js/hooks/use-service-worker.ts`.
 */

/* global firebase, importScripts */

// Bump when the caching strategy or offline page changes; activate prunes the rest.
const CACHE_VERSION = "v1";
const ASSET_CACHE = `assets-${CACHE_VERSION}`;
const OFFLINE_CACHE = `offline-${CACHE_VERSION}`;
const OFFLINE_URL = "/offline.html";

const params = new URLSearchParams(self.location.search);

const firebaseConfig = {
  apiKey: params.get("apiKey") ?? "",
  appId: params.get("appId") ?? "",
  authDomain: params.get("authDomain") ?? "",
  messagingSenderId: params.get("messagingSenderId") ?? "",
  projectId: params.get("projectId") ?? "",
  storageBucket: params.get("storageBucket") ?? "",
};

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches
      .open(OFFLINE_CACHE)
      .then((cache) => cache.add(new Request(OFFLINE_URL, { cache: "reload" })))
      // A missing offline page must never block installation.
      .catch(() => {})
  );
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    (async () => {
      const keys = await caches.keys();

      await Promise.all(
        keys
          .filter((key) => key !== ASSET_CACHE && key !== OFFLINE_CACHE)
          .map((key) => caches.delete(key))
      );

      await self.clients.claim();
    })()
  );
});

// Sent by the "update available" prompt when the user accepts the new version.
self.addEventListener("message", (event) => {
  if (event.data?.type === "SKIP_WAITING") {
    self.skipWaiting();
  }
});

const CACHEABLE_DESTINATIONS = new Set(["font", "image", "script", "style"]);

/**
 * Serve from cache and refresh in the background. Safe under /build/, whose
 * filenames are content-hashed, so a stale entry can never shadow a new one.
 */
async function staleWhileRevalidate(request) {
  const cache = await caches.open(ASSET_CACHE);
  const cached = await cache.match(request);

  const network = fetch(request)
    .then((response) => {
      if (response.ok) {
        cache.put(request, response.clone());
      }

      return response;
    })
    .catch(() => cached);

  return cached ?? network;
}

/**
 * Inertia renders pages on the server, so there is no shell to fall back to.
 * Navigations always hit the network, falling back to a static offline page.
 */
async function networkFirstNavigation(request) {
  try {
    return await fetch(request);
  } catch {
    const cached = await caches.match(OFFLINE_URL);

    return (
      cached ??
      new Response("You are offline.", {
        headers: { "Content-Type": "text/plain" },
        status: 503,
      })
    );
  }
}

self.addEventListener("fetch", (event) => {
  const { request } = event;

  if (request.method !== "GET") {
    return;
  }

  const url = new URL(request.url);

  // Never cache another origin's responses, or our own API traffic.
  //
  // `/files/` is excluded for a different reason: those are private uploads and
  // subject access exports, served behind a signed, owner-checked route. The
  // Cache Storage API ignores `Cache-Control`, so a cached copy would outlive
  // the signature, survive logout, and be readable by the next person to use a
  // shared device — the ownership check never runs again on a cache hit.
  if (
    url.origin !== self.location.origin ||
    url.pathname.startsWith("/api/") ||
    url.pathname.startsWith("/files/") ||
    url.pathname.startsWith("/internal/")
  ) {
    return;
  }

  if (request.mode === "navigate") {
    event.respondWith(networkFirstNavigation(request));

    return;
  }

  if (
    url.pathname.startsWith("/build/") ||
    CACHEABLE_DESTINATIONS.has(request.destination)
  ) {
    event.respondWith(staleWhileRevalidate(request));
  }
});

if (firebaseConfig.apiKey && firebaseConfig.projectId) {
  // A worker cannot use the modular ESM build without a bundler, so load compat.
  // The version comes from the page, which reads it off the installed package.
  const sdk = params.get("sdk") ?? "13.1.0";

  importScripts(
    `https://www.gstatic.com/firebasejs/${sdk}/firebase-app-compat.js`,
    `https://www.gstatic.com/firebasejs/${sdk}/firebase-messaging-compat.js`
  );

  firebase.initializeApp(firebaseConfig);

  /**
   * Messages are data-only: a `notification` block would be displayed by the
   * browser *and* handed to this handler, showing the same push twice.
   */
  firebase.messaging().onBackgroundMessage((payload) => {
    const data = payload.data ?? {};

    // Sent as "1"/"0": every FCM data value is a string on the wire.
    const sound = data.sound !== "0";

    // A notification whose tag matches one already on screen REPLACES it in
    // silence — no sound, no vibration — unless renotify is set. Every push
    // used to share one hardcoded tag, so only the very first ever alerted.
    // The tag is per campaign now, and renotify re-alerts within a campaign.
    //
    // renotify requires a non-empty tag (Chrome throws a TypeError without
    // one), and is meaningless alongside silent, so the two never combine.
    const tag = data.tag || "notification";

    self.registration.showNotification(data.title ?? "Notification", {
      badge: "/icons/badge-72.png",
      body: data.body ?? "",
      data: { link: data.link ?? "/" },
      icon: data.image || "/icons/icon-192.png",
      renotify: sound,
      silent: !sound,
      tag,
    });
  });
}

self.addEventListener("notificationclick", (event) => {
  event.notification.close();

  const link = event.notification.data?.link ?? "/";
  const target = new URL(link, self.location.origin).href;

  event.waitUntil(
    (async () => {
      const clients = await self.clients.matchAll({
        includeUncontrolled: true,
        type: "window",
      });

      // Prefer focusing an open tab over opening another.
      for (const client of clients) {
        if (client.url === target && "focus" in client) {
          await client.focus();

          return;
        }
      }

      if (clients.length > 0 && "navigate" in clients[0]) {
        await clients[0].focus();
        await clients[0].navigate(target);

        return;
      }

      await self.clients.openWindow(target);
    })()
  );
});
