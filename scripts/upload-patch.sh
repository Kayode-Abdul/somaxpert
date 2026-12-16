#!/usr/bin/env bash
# Selective / safe patch upload for shared hosting (somaxpert).
#
# Uploads ONLY the folders you name. Never touches .env, storage, vendor,
# node_modules, or random files in public_html.
#
# Typical layouts on your host:
#   APP   = /home/labcheck/somaxpert.com          (Laravel root)
#   WEB   = /home/labcheck/public_html            (or …/somaxpert.com/public_html)
#   Build goes to BOTH:  $APP/public/build  AND  $WEB/build
#
# Usage (from project root):
#   # Frontend-only (most common after UI work):
#   ./scripts/upload-patch.sh build
#
#   # Backend PHP + migrations:
#   ./scripts/upload-patch.sh app routes database/migrations
#
#   # Full “code + assets” patch (still not whole tree):
#   ./scripts/upload-patch.sh app routes resources config database/migrations build
#
# Env:
#   DEPLOY_HOST=labcheck@your-host
#   DEPLOY_APP=/home/labcheck/somaxpert.com
#   DEPLOY_WEB=/home/labcheck/public_html          # where browsers hit /build
#   DEPLOY_PHP=php                                 # or ea-php82
#   DRY_RUN=1
#   SKIP_BUILD=1                                   # if public/build already fresh
#   CLEAR_CACHE=1                                  # run artisan optimize:clear after

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

DEPLOY_HOST="${DEPLOY_HOST:-labcheck@somaxpert.com}"
DEPLOY_APP="${DEPLOY_APP:-/home/labcheck/somaxpert.com}"
DEPLOY_WEB="${DEPLOY_WEB:-/home/labcheck/public_html}"
DEPLOY_PHP="${DEPLOY_PHP:-php}"
DRY_RUN="${DRY_RUN:-0}"
SKIP_BUILD="${SKIP_BUILD:-0}"
CLEAR_CACHE="${CLEAR_CACHE:-1}"

if [[ $# -lt 1 ]]; then
  cat <<'EOF'
Usage: ./scripts/upload-patch.sh <path> [path...]

Safe targets (examples):
  build                     → public/build → APP/public/build + WEB/build
  app                       → APP/app
  routes                    → APP/routes
  resources                 → APP/resources  (views / js source; still need build for UI)
  config                    → APP/config
  database/migrations       → APP/database/migrations
  database/seeders          → APP/database/seeders
  bootstrap/app.php         → single file under APP

Never upload: .env  storage  vendor  node_modules  public/storage
EOF
  exit 1
fi

RSYNC=(rsync -az --human-readable)
[[ "$DRY_RUN" == "1" ]] && RSYNC+=(--dry-run)

need_build=0
need_migrate=0
targets=()

for t in "$@"; do
  case "$t" in
    build|public/build)
      need_build=1
      ;;
    database/migrations|database/migrations/*)
      need_migrate=1
      targets+=("$t")
      ;;
    .env|.env.*|storage|storage/*|vendor|vendor/*|node_modules|node_modules/*|public/storage|public/storage/*)
      echo "REFUSED: refusing to upload '$t' (would risk live data / secrets)"
      exit 1
      ;;
    *)
      targets+=("$t")
      ;;
  esac
done

echo "==> Patch upload → ${DEPLOY_HOST}"
echo "    APP=${DEPLOY_APP}"
echo "    WEB=${DEPLOY_WEB}"

# --- Build assets locally before any upload ---
if [[ "$need_build" == "1" && "$SKIP_BUILD" != "1" ]]; then
  echo "==> npm run build"
  if [[ -f package-lock.json ]]; then npm ci; else npm install; fi
  npm run build
fi

if [[ "$need_build" == "1" ]]; then
  test -f public/build/manifest.json || { echo "ERROR: public/build/manifest.json missing"; exit 1; }

  # Upload build WITHOUT --delete so old hashed files stay until caches expire.
  # Overwrites changed files + adds new hashes; does not wipe the folder.
  echo "==> sync build → APP/public/build (no delete)"
  "${RSYNC[@]}" public/build/ "${DEPLOY_HOST}:${DEPLOY_APP}/public/build/"

  echo "==> sync build → WEB/build (no delete)"
  "${RSYNC[@]}" public/build/ "${DEPLOY_HOST}:${DEPLOY_WEB}/build/"
fi

# --- Code folders / files into APP only ---
for t in "${targets[@]}"; do
  local_path="$t"
  if [[ ! -e "$local_path" ]]; then
    echo "ERROR: local path missing: $local_path"
    exit 1
  fi

  if [[ -d "$local_path" ]]; then
    echo "==> sync dir ${local_path}/ → APP/${local_path}/"
    ssh "$DEPLOY_HOST" "mkdir -p '${DEPLOY_APP}/${local_path}'"
    # No --delete on dirs by default: only updates/adds files you have locally.
    # Set PATCH_DELETE=1 if you intentionally removed files and need them gone live.
    if [[ "${PATCH_DELETE:-0}" == "1" ]]; then
      "${RSYNC[@]}" --delete "${local_path}/" "${DEPLOY_HOST}:${DEPLOY_APP}/${local_path}/"
    else
      "${RSYNC[@]}" "${local_path}/" "${DEPLOY_HOST}:${DEPLOY_APP}/${local_path}/"
    fi
  else
    remote_dir="$(dirname "$local_path")"
    echo "==> sync file ${local_path} → APP/${local_path}"
    ssh "$DEPLOY_HOST" "mkdir -p '${DEPLOY_APP}/${remote_dir}'"
    "${RSYNC[@]}" "${local_path}" "${DEPLOY_HOST}:${DEPLOY_APP}/${local_path}"
  fi
done

# --- Remote artisan (optional) ---
if [[ "$CLEAR_CACHE" == "1" || "$need_migrate" == "1" ]]; then
  echo "==> remote artisan"
  ssh "$DEPLOY_HOST" "bash -s" <<REMOTE
set -euo pipefail
cd "${DEPLOY_APP}"
if [[ "$CLEAR_CACHE" == "1" ]]; then
  ${DEPLOY_PHP} artisan optimize:clear || true
  ${DEPLOY_PHP} artisan view:cache || true
  ${DEPLOY_PHP} artisan config:cache || true
  ${DEPLOY_PHP} artisan route:cache || true
fi
if [[ "$need_migrate" == "1" ]]; then
  ${DEPLOY_PHP} artisan migrate --force --no-interaction
fi
REMOTE
fi

echo "==> Patch done."
echo "    Tip: after UI changes, hard-refresh once (Cmd+Shift+R) to pick new manifest."
