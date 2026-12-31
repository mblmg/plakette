#!/bin/bash
# PHP syntax check for every plugin file (PHP-WASM, no local PHP needed). Usage: tools/lint.sh [files…]
cd "$(dirname "$0")/.." || exit 1
FILES=("$@")
[ ${#FILES[@]} -eq 0 ] && mapfile -t FILES < <(find src/plakette -name '*.php' | sort)
check() {
  out=$(npx -y @php-wasm/cli@latest -l "$1" 2>&1)
  grep -q "No syntax errors" <<<"$out" && return 0
  echo "$1"; echo "$out" | grep -v '^$' | head -5; return 1
}
export -f check
fail=0
# The first file alone (npx may have to download the tool), the rest four at a time.
check "${FILES[0]}" || fail=1
printf '%s\0' "${FILES[@]:1}" | xargs -0 -r -n1 -P4 bash -c 'check "$1"' _ || fail=1
[ $fail -eq 0 ] && echo "PHP-Syntax OK (${#FILES[@]} Dateien)"
exit $fail
