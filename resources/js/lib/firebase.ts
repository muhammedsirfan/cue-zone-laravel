import type { FirebaseApp } from "firebase/app";
import type { Messaging } from "firebase/messaging";

export type FirebaseWebConfig = {
  apiKey: string;
  appId: string;
  authDomain: string;
  messagingSenderId: string;
  projectId: string;
  storageBucket: string;
};

/**
 * Browser-side Firebase config. Public by design: the service-account key that
 * can actually send notifications lives only on the server.
 */
export const firebaseConfig: FirebaseWebConfig = {
  apiKey: import.meta.env.VITE_FIREBASE_API_KEY ?? "",
  appId: import.meta.env.VITE_FIREBASE_APP_ID ?? "",
  authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN ?? "",
  messagingSenderId: import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID ?? "",
  projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID ?? "",
  storageBucket: import.meta.env.VITE_FIREBASE_STORAGE_BUCKET ?? "",
};

export const vapidKey: string = import.meta.env.VITE_FIREBASE_VAPID_KEY ?? "";

/**
 * Checked before any SDK call, so a project without Firebase configured degrades
 * to "push unavailable" instead of throwing on boot.
 */
export function isFirebaseConfigured(): boolean {
  return Boolean(firebaseConfig.apiKey && firebaseConfig.projectId && vapidKey);
}

let app: FirebaseApp | null = null;

/**
 * Imported dynamically, never at module scope: the SDK touches `window` on
 * import, so it must stay out of the SSR bundle and the initial client chunk.
 */
async function getApp(): Promise<FirebaseApp> {
  if (app) {
    return app;
  }

  const { getApps, initializeApp } = await import("firebase/app");
  const existing = getApps();

  app = existing.length > 0 ? existing[0] : initializeApp(firebaseConfig);

  return app;
}

/**
 * The Messaging instance, or null when this browser cannot do web push.
 */
export async function getMessagingIfSupported(): Promise<Messaging | null> {
  if (typeof window === "undefined" || !isFirebaseConfigured()) {
    return null;
  }

  const { getMessaging, isSupported } = await import("firebase/messaging");

  if (!(await isSupported())) {
    return null;
  }

  return getMessaging(await getApp());
}
