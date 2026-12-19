/// <reference types="vite/client" />

type ImportMetaEnv = {
  readonly VITE_APP_NAME?: string;
  readonly VITE_REVERB_APP_KEY?: string;
  readonly VITE_REVERB_HOST?: string;
  readonly VITE_REVERB_PORT?: string;
  readonly VITE_REVERB_SCHEME?: string;
  readonly VITE_WEBMCP_ENABLED?: string;
};

type ImportMeta = {
  readonly env: ImportMetaEnv;
};
