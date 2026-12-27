#!/bin/bash
# Runs the PHP tests on the test site, four suites at a time.
set -euo pipefail
cd "$(dirname "$0")"
export OUT
OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

suite() {
	if ! docker compose exec -T cli wp eval-file "wp-content/plugins/opengdpr/tests/php/$1-test.php" </dev/null >"$OUT/$1" 2>&1 || ! grep -q '^[1-9][0-9]* passed, 0 failed$' "$OUT/$1"; then
		touch "$OUT/failed"
		sed "s/^/$1: /" "$OUT/$1"
	else
		echo "$1: $(tail -n 1 "$OUT/$1")"
	fi
}
export -f suite

# order-documents would lose its versions to documents, editions and setup.
ls ../php | sed -n 's/-test\.php$//p' | grep -v '^order-documents$' | xargs -P 4 -I{} bash -c 'suite {}'
suite order-documents
[ ! -e "$OUT/failed" ]
