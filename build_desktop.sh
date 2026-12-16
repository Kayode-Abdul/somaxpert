#!/bin/bash
# somaXpert LIMS – production desktop installer (best practice)
# - Production Composer tree (--no-dev) so autoload matches shipped vendor
# - Single installer per OS with branded icons
# - Always restores local Composer deps on exit
set -euo pipefail

ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"

# Never inherit desktop runtime env into Composer/Artisan during packaging.
unset NATIVEPHP_RUNNING NATIVEPHP_STORAGE_PATH NATIVEPHP_DATABASE_PATH LARAVEL_STORAGE_PATH
unset APP_PACKAGES_CACHE APP_SERVICES_CACHE APP_CONFIG_CACHE APP_ROUTES_CACHE APP_EVENTS_CACHE
unset DESKTOP_INGEST_TOKEN
export APP_ENV="${APP_ENV:-local}"

TARGET="${1:-mac}"   # mac | win | all
PHP_VERSION="8.3"
BIN_DIR="vendor/nativephp/php-bin/bin"

echo "=================================================="
echo "      somaXpert LIMS Native Desktop Builder"
echo "=================================================="
echo "Target: ${TARGET}"
echo ""

COMPOSER_RESTORED=0
restore_composer() {
  if [ "$COMPOSER_RESTORED" -eq 1 ]; then
    return 0
  fi
  COMPOSER_RESTORED=1
  echo ""
  echo "Restoring local Composer dependencies (with --dev)..."
  composer install --no-interaction || true
}
trap restore_composer EXIT

need_free_mb() {
  local need="$1"
  local avail
  avail="$(df -m "$ROOT" | awk 'NR==2 {print $4}')"
  if [ "${avail:-0}" -lt "$need" ]; then
    echo "ERROR: Need ~${need}MB free; only ${avail}MB available at $ROOT"
    echo "Delete old dist/ caches, then retry."
    exit 1
  fi
}

unpack_php() {
  local os="$1"
  local arch="$2"
  local dir="$BIN_DIR/$os/$arch"
  local zip="$dir/php-$PHP_VERSION.zip"
  local bin="$dir/php"
  [ "$os" = "win" ] && bin="$dir/php.exe"

  mkdir -p "$dir"
  if [ -x "$bin" ] || [ -f "$bin" ]; then
    if [ "$os" != "win" ]; then
      chmod +x "$bin"
    fi
    echo "  PHP binary ready: $bin"
    return 0
  fi

  if [ ! -f "$zip" ]; then
    local url="https://raw.githubusercontent.com/NativePHP/php-bin/main/bin/$os/$arch/php-$PHP_VERSION.zip"
    echo "  Downloading $os/$arch PHP..."
    curl -fsSL -o "$zip" "$url"
  fi

  echo "  Unpacking $zip..."
  unzip -qo "$zip" -d "$dir"
  rm -f "$zip"
  if [ "$os" != "win" ]; then
    chmod +x "$dir/php"
  fi
}

verify_icons() {
  for f in build/icon.png build/icon.icns build/icon.ico public/app-icon.png; do
    if [ ! -f "$f" ]; then
      echo "ERROR: Missing icon: $f"
      exit 1
    fi
  done
  echo "Icons OK (png/icns/ico + splash)"
}

ensure_ca_bundle() {
  mkdir -p build/certs
  if [ -f "build/certs/cacert.pem" ]; then
    echo "CA bundle OK: build/certs/cacert.pem"
    return 0
  fi
  for src in vendor/composer/ca-bundle/res/cacert.pem vendor/nativephp/php-bin/cacert.pem; do
    if [ -f "$src" ]; then
      cp "$src" build/certs/cacert.pem
      echo "CA bundle staged from $src -> build/certs/cacert.pem"
      return 0
    fi
  done
  echo "WARN: No local cacert.pem found; downloading Mozilla CA bundle..."
  curl -fsSL -o build/certs/cacert.pem https://curl.se/ca/cacert.pem
  echo "CA bundle downloaded -> build/certs/cacert.pem"
}

verify_production_autoload() {
  # Composer --no-dev must still ship these (required at PHP boot).
  local required=(
    vendor/autoload.php
    vendor/nunomaduro/termwind/src/Functions.php
    vendor/psy/psysh/src/functions.php
    vendor/nativephp/electron/src/ElectronServiceProvider.php
    vendor/laravel/framework/src/Illuminate/Foundation/helpers.php
  )
  for f in "${required[@]}"; do
    if [ ! -f "$f" ]; then
      echo "ERROR: Production vendor missing: $f"
      exit 1
    fi
  done

  # Dev-only packages must NOT remain in autoload_files after --no-dev.
  if grep -Eq "phpunit/phpunit|mockery/mockery|nunomaduro/collision" vendor/composer/autoload_files.php 2>/dev/null; then
    echo "ERROR: Dev packages still referenced in autoload_files.php"
    echo "Run: composer install --no-dev --optimize-autoloader"
    exit 1
  fi
  echo "Production Composer autoload OK"
}

verify_packaged_app() {
  local app_dir="$1"
  local termwind="$app_dir/Contents/Resources/app/vendor/nunomaduro/termwind/src/Functions.php"
  local nativephp="$app_dir/Contents/Resources/app/vendor/nativephp/electron/src/ElectronServiceProvider.php"
  local manifest="$app_dir/Contents/Resources/app/public/build/manifest.json"
  local icon="$app_dir/Contents/Resources/icon.icns"
  if [ ! -f "$termwind" ]; then
    echo "ERROR: Packaged app missing termwind: $termwind"
    exit 1
  fi
  if [ ! -f "$nativephp" ]; then
    echo "ERROR: Packaged app missing NativePHP ElectronServiceProvider"
    exit 1
  fi
  if [ -d "$app_dir/Contents/Resources/app/vendor/nativephp/electron/resources" ]; then
    echo "ERROR: Packaged nativephp/electron/resources (should be excluded; ~400MB)"
    exit 1
  fi
  if [ ! -f "$manifest" ]; then
    echo "ERROR: Packaged app missing Vite manifest"
    exit 1
  fi
  if [ ! -f "$icon" ]; then
    echo "ERROR: Packaged app missing icon.icns"
    exit 1
  fi
  echo "Packaged app verified: termwind + NativePHP provider + Vite + icon"
}

ARCH="$(uname -m)"
if [ "$ARCH" = "arm64" ]; then
  MAC_ARCH="arm64"
else
  MAC_ARCH="x64"
fi

echo "Step 0: Clean previous installers..."
rm -rf dist
# Drop NativePHP electron/resources (Electron templates; ~400MB). Not used by our main.cjs installer.
if [ -d vendor/nativephp/electron/resources ]; then
  echo "Removing unused vendor/nativephp/electron/resources to free disk..."
  rm -rf vendor/nativephp/electron/resources
fi
# mac DMG peak is ~1.2GB; keep a safety margin
need_free_mb 1400

echo "Step 1: Verify branded icons & CA bundle..."
verify_icons
ensure_ca_bundle

echo "Step 2: Production frontend assets..."
npm run build

echo "Step 3: Unpack PHP runtime for target(s)..."
case "$TARGET" in
  mac)
    unpack_php mac "$MAC_ARCH"
    ;;
  win)
    unpack_php win x64
    ;;
  all)
    unpack_php mac "$MAC_ARCH"
    unpack_php win x64
    ;;
  *)
    echo "Usage: $0 [mac|win|all]"
    exit 1
    ;;
esac

echo "Step 4: Production Composer install (--no-dev, optimized)..."
composer install --no-dev --optimize-autoloader --no-interaction
verify_production_autoload

build_mac() {
  echo "Step 5: Build macOS installer (${MAC_ARCH})..."
  local app="dist/mac/somaXpert.app"
  # Prefer DMG; if disk is too tight for hdiutil convert, fall back to zip.
  if ! CSC_IDENTITY_AUTO_DISCOVERY=false npm run desktop:build -- --mac --"$MAC_ARCH" -c.mac.target=dmg; then
    echo "DMG failed (often low disk). Building zip installer instead..."
    if [ ! -d "$app" ] && [ ! -d "dist/mac-arm64/somaXpert.app" ]; then
      CSC_IDENTITY_AUTO_DISCOVERY=false npm run desktop:build -- --mac --"$MAC_ARCH" -c.mac.target=dir
    fi
  fi
  if [ "$MAC_ARCH" = "arm64" ] && [ -d "dist/mac-arm64/somaXpert.app" ]; then
    app="dist/mac-arm64/somaXpert.app"
  fi
  verify_packaged_app "$app"
  if [ ! -f dist/somaXpert-*-mac.dmg ]; then
    echo "Creating zip installer from .app..."
    ditto -c -k --sequesterRsrc --keepParent "$app" "dist/somaXpert-$(node -p "require('./package.json').version")-mac.zip"
  fi
  echo "Keeping installer artifact(s); removing unpacked app to free disk..."
  rm -rf dist/mac dist/mac-arm64 dist/mac-unpacked dist/mac-arm64-unpacked
}

build_win() {
  echo "Step 5: Build single Windows NSIS installer (x64)..."
  need_free_mb 2500
  CSC_IDENTITY_AUTO_DISCOVERY=false npm run desktop:build -- --win --x64
  rm -rf dist/win-unpacked
}

case "$TARGET" in
  mac) build_mac ;;
  win) build_win ;;
  all)
    build_mac
    build_win
    ;;
esac

echo ""
echo "=================================================="
echo "Installer(s) ready in dist/:"
ls -lh dist/somaXpert-* 2>/dev/null || ls -lh dist/*
echo "=================================================="
