#!/usr/bin/env bash
# Atomic shared-host deploy for somaxpert (Laravel).
#
# Users keep hitting the old release until the final `ln -sfn` switch.
# Never overwrites live .env or uploaded storage.
#
# Usage (from project root):
#   ./scripts/deploy-shared-host.sh
#
# Required env (or edit defaults below):
#   DEPLOY_HOST=labcheck@your-server-ip-or-hostname
#   DEPLOY_PATH=/home/labcheck/somaxpert.com
#   DEPLOY_PHP=php   # e.g. /usr/local/bin/php82 on some cPanels
#
# Optional:
#   KEEP_RELEASES=5
#   SKIP_BUILD=1     # reuse existing public/build + vendor
#   DRY_RUN=1

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

DEPLOY_HOST="${DEPLOY_HOST:-labcheck@somaxpert.com}"
DEPLOY_PATH="${DEPLOY_PATH:-/home/labcheck/somaxpert.com}"
DEPLOY_PHP="${DEPLOY_PHP:-php}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"
SKIP_BUILD="${SKIP_BUILD:-0}"
DRY_RUN="${DRY_RUN:-0}"

RELEASE="$(date +%Y%m%d%H%M%S)"
REMOTE_RELEASE="${DEPLOY_PATH}/releases/${RELEASE}"
SHARED="${DEPLOY_PATH}/shared"
RSYNC_FLAGS=(-az --delete --human-readable)
[[ "$DRY_RUN" == "1" ]] && RSYNC_FLAGS+=(--dry-run)

echo "==> Deploy ${RELEASE} → ${DEPLOY_HOST}:${DEPLOY_PATH}"

# --- 1. Build locally (shared hosts rarely have Node / enough Composer RAM) ---
if [[ "$SKIP_BUILD" != "1" ]]; then
  echo "==> composer install (prod)"
  composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

  echo "==> npm ci && npm run build"
  if [[ -f package-lock.json ]]; then
    npm ci
  else
    npm install
  fi
  npm run build
fi

test -d public/build || { echo "ERROR: public/build missing — run npm run build"; exit 1; }
test -d vendor || { echo "ERROR: vendor missing — run composer install --no-dev"; exit 1; }

# --- 2. Ensure remote layout (once) ---
ssh "$DEPLOY_HOST" "bash -s" <<REMOTE
set -euo pipefail
mkdir -p "${DEPLOY_PATH}/releases" "${SHARED}/storage/app/public" "${SHARED}/storage/framework/"{cache,sessions,views} "${SHARED}/storage/logs" "${SHARED}/bootstrap-cache"
# Seed shared .env from current install if first deploy
if [[ ! -f "${SHARED}/.env" ]]; then
  if [[ -f "${DEPLOY_PATH}/.env" ]]; then
    cp "${DEPLOY_PATH}/.env" "${SHARED}/.env"
  elif [[ -L "${DEPLOY_PATH}/current" && -f "${DEPLOY_PATH}/current/.env" ]]; then
    cp "${DEPLOY_PATH}/current/.env" "${SHARED}/.env"
  else
    echo "WARN: no shared/.env yet — copy production .env to ${SHARED}/.env before first switch"
  fi
fi
# Keep legacy flat storage path used by config/filesystems.php public_html disk
if [[ -d "${DEPLOY_PATH}/storage" && ! -e "${SHARED}/storage/.legacy_linked" ]]; then
  # Prefer existing live storage as shared storage content
  rsync -a "${DEPLOY_PATH}/storage/" "${SHARED}/storage/" || true
  touch "${SHARED}/storage/.legacy_linked"
fi
REMOTE

# --- 3. Upload new release (old site still serving) ---
echo "==> rsync release tree"
ssh "$DEPLOY_HOST" "mkdir -p '${REMOTE_RELEASE}'"

rsync "${RSYNC_FLAGS[@]}" \
  --exclude='.git' \
  --exclude='.env' \
  --exclude='.env.*' \
  --exclude='node_modules' \
  --exclude='tests' \
  --exclude='storage' \
  --exclude='bootstrap/cache/*.php' \
  --exclude='.cursor' \
  --exclude='agent-transcripts' \
  ./ "${DEPLOY_HOST}:${REMOTE_RELEASE}/"

# --- 4. Wire shared .env + storage, then artisan ---
echo "==> link shared + optimize on remote"
ssh "$DEPLOY_HOST" "bash -s" <<REMOTE
set -euo pipefail
cd "${REMOTE_RELEASE}"

ln -sfn "${SHARED}/.env" .env
rm -rf storage
ln -sfn "${SHARED}/storage" storage
mkdir -p bootstrap/cache
# Prefer shared bootstrap cache dir if writable; else local
chmod -R ug+rwx bootstrap/cache 2>/dev/null || true

# Document-root helpers: public/storage → shared public files
rm -f public/storage
ln -sfn "${SHARED}/storage/app/public" public/storage

# Also keep legacy absolute storage path in sync for public_html disk
if [[ -d "${DEPLOY_PATH}/storage" ]]; then
  # Ensure DEPLOY_PATH/storage is the same tree as shared (symlink once)
  if [[ ! -L "${DEPLOY_PATH}/storage" ]]; then
    echo "NOTE: ${DEPLOY_PATH}/storage exists as a directory (legacy). Shared release uses ${SHARED}/storage."
  fi
fi

${DEPLOY_PHP} artisan config:clear || true
${DEPLOY_PHP} artisan route:clear || true
${DEPLOY_PHP} artisan view:clear || true

${DEPLOY_PHP} artisan config:cache
${DEPLOY_PHP} artisan route:cache
${DEPLOY_PHP} artisan view:cache
${DEPLOY_PHP} artisan event:cache 2>/dev/null || true

# Migrations: short lock. Prefer --force; use maintenance only if migrate fails mid-flight.
# For risky migrations, uncomment the down/up pair below.
# ${DEPLOY_PHP} artisan down --retry=30 --secret=deploy-bypass
${DEPLOY_PHP} artisan migrate --force --no-interaction
# ${DEPLOY_PHP} artisan up

# Atomic switch — this is the only moment traffic moves
ln -sfn "${REMOTE_RELEASE}" "${DEPLOY_PATH}/current"

# cPanel-style public_html → current/public (idempotent)
if [[ -e "${DEPLOY_PATH}/public_html" || -L "${DEPLOY_PATH}/public_html" ]]; then
  if [[ -L "${DEPLOY_PATH}/public_html" ]]; then
    ln -sfn "${REMOTE_RELEASE}/public" "${DEPLOY_PATH}/public_html"
  fi
fi

# Some hosts use public_html as the only web root folder name at domain root
if [[ -d "${DEPLOY_PATH}/../public_html" ]] && [[ ! -L "${DEPLOY_PATH}/../public_html" ]]; then
  echo "NOTE: parent public_html is a real directory — point domain docroot to ${DEPLOY_PATH}/current/public in cPanel if possible."
fi

# Prune old releases
cd "${DEPLOY_PATH}/releases"
ls -1dt */ 2>/dev/null | tail -n +$((KEEP_RELEASES + 1)) | xargs -r rm -rf

echo "OK current -> ${REMOTE_RELEASE}"
REMOTE

echo "==> Done. Live: ${DEPLOY_PATH}/current (${RELEASE})"
echo "    Rollback: ssh ${DEPLOY_HOST} 'ln -sfn ${DEPLOY_PATH}/releases/<PREV> ${DEPLOY_PATH}/current'"
