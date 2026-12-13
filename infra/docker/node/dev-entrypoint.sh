#!/bin/sh
# Frontend dev container: install dependencies only when package-lock.json
# changed since the last install (hash stored inside the node_modules volume),
# then start the three Vite dev servers.
set -e
cd /workspace

lock_hash="$(sha256sum package-lock.json | cut -d' ' -f1)"
marker="node_modules/.ticketos-lock-hash"

if [ ! -f "$marker" ] || [ "$(cat "$marker")" != "$lock_hash" ]; then
  echo "[ticketos] installing frontend dependencies (npm ci)"
  npm ci --no-audit --no-fund
  echo "$lock_hash" > "$marker"
fi

if [ "${1:-dev}" = "install-only" ]; then
  exit 0
fi

exec npm run dev
