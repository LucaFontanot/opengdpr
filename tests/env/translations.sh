#!/bin/bash
# Every language is complete, correct and built. Updates the files in languages/.
set -euo pipefail
cd "$(dirname "$0")/../.."
report="$(node tools/i18n.mjs)"
echo "$report"
if grep -q ' to do)\| to correct' <<< "$report"; then
	echo "Some texts are missing or wrong: npm run i18n -- check <language>" >&2
	exit 1
fi
if [ -n "$(git status --porcelain -- 'languages/*.l10n.php' 'languages/*.json' languages/visitors)" ]; then
	git --no-pager diff --stat -- languages
	echo "Run npm run i18n and commit the files in languages/." >&2
	exit 1
fi
