#!/usr/bin/env bash
# Rebuild assets and publish them into a Filament app (default: ../filament-chrome-demo).
set -euo pipefail
cd "$(dirname "$0")/.."
node bin/build.mjs
(cd "${1:-../filament-chrome-demo}" && php artisan filament:assets >/dev/null && php artisan view:clear >/dev/null)
