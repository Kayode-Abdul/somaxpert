#!/bin/bash

# Exit on error
set -e

echo "=================================================="
echo "      somaXpert LIMS Native Desktop Builder      "
echo "=================================================="
echo ""

echo "Step 0: Cleaning old build artifacts to reclaim disk space..."
rm -rf dist

echo "Step 1: Installing Electron packaging dependencies..."
npm install --save-dev electron electron-builder --legacy-peer-deps

echo "Step 2: Compiling production web assets..."
npm run build

echo "Step 3: Unpacking PHP Binaries for all platforms..."
PHP_VERSION="8.3"
BIN_DIR="vendor/nativephp/php-bin/bin"
for os in mac win linux; do
    for arch in x64 x86 arm64; do
        ZIP_FILE="$BIN_DIR/$os/$arch/php-$PHP_VERSION.zip"
        
        if [ ! -f "$ZIP_FILE" ] && [ ! -f "$BIN_DIR/$os/$arch/php.exe" ] && [ ! -f "$BIN_DIR/$os/$arch/php" ]; then
            URL="https://raw.githubusercontent.com/NativePHP/php-bin/main/bin/$os/$arch/php-$PHP_VERSION.zip"
            if curl --output /dev/null --silent --head --fail "$URL"; then
                echo "Downloading missing $ZIP_FILE from GitHub..."
                mkdir -p "$BIN_DIR/$os/$arch"
                curl -L -s -o "$ZIP_FILE" "$URL"
            fi
        fi

        if [ -f "$ZIP_FILE" ]; then
            echo "Unzipping $ZIP_FILE..."
            unzip -q -o "$ZIP_FILE" -d "$BIN_DIR/$os/$arch/"
            rm "$ZIP_FILE"
            if [ "$os" != "win" ]; then
                chmod +x "$BIN_DIR/$os/$arch/php"
            fi
        fi
    done
done

echo "Step 4: Running Electron Builder for macOS..."
npm run desktop:build -- --mac

echo "Cleaning up macOS cache to reclaim disk space..."
rm -rf dist/mac-unpacked dist/mac

echo "Step 5: Running Electron Builder for Windows..."
npm run desktop:build -- --win

echo ""
echo "=================================================="
echo "Success! Installers generated in the 'dist/' folder."
echo "=================================================="
