/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Base URL REST API Laravel, mis. http://clinic-api.test/api/v1 */
  readonly VITE_API_URL?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
