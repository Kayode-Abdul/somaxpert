#!/bin/bash

# Exit on error
set -e

echo "=================================================="
echo "      somaXpert LIMS Native Desktop Builder      "
echo "=================================================="
echo ""

echo "Step 1: Installing Electron packaging dependencies..."
npm install --save-dev electron electron-builder

echo "Step 2: Compiling production web assets..."
npm run build

echo "Step 3: Packaging Native Desktop Installers (dist/)..."
npm run desktop:build

echo ""
echo "=================================================="
echo "Success! Installers generated in the 'dist/' folder."
echo "=================================================="
