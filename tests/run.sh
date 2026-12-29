#!/usr/bin/env sh
# Run from any working directory. Requires PHP CLI with OpenSSL and Node.js for JS lint.
set -eu
cd "$(dirname "$0")/.."
php -r "exit(extension_loaded('openssl') ? 0 : 1);"
find . -type f -name '*.php' -print | while IFS= read -r file; do php -l "$file" || exit 1; done
for test in tests/*-smoke.php tests/smoke.php; do printf '\n=== %s ===\n' "$test"; php "$test"; done
if command -v node >/dev/null 2>&1; then for js in assets/js/*.js; do node --check "$js"; done; node tests/help-search.test.js; node tests/help-interaction.test.js; node tests/full-live-monitor.test.js; else echo 'Node.js no disponible; validación JS omitida.'; fi
