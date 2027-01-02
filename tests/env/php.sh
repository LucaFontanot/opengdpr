#!/bin/bash
# Runs the PHP tests on the test site, four suites at a time.
set -euo pipefail
cd "$(dirname "$0")"
export OUT
OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

suite() {
	if ! docker compose exec -T cli wp eval-file "wp-content/plugins/liberonda-privacy/tests/php/$1-test.php" </dev/null >"$OUT/$1" 2>&1 || ! grep -q '^[1-9][0-9]* passed, 0 failed$' "$OUT/$1"; then
		touch "$OUT/failed"
		sed "s/^/$1: /" "$OUT/$1"
	else
		echo "$1: $(tail -n 1 "$OUT/$1")"
	fi
}
export -f suite

# These delete every document version that appeared while they ran: one at a time.
alone='documents editions setup order-documents'
ls ../php | sed -n 's/-test\.php$//p' | grep -vxF "${alone// /$'\n'}" | xargs -P 4 -I{} bash -c 'suite {}'
for name in $alone; do
	suite "$name"
done
[ ! -e "$OUT/failed" ]
