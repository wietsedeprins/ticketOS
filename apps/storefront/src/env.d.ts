/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_STOREFRONT_HOSTS?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
