#!/bin/bash
# Runs the Plugin Check of WordPress on dist/liberonda-privacy.zip, as the plugin directory does.
set -euo pipefail
cd "$(dirname "$0")"
site() { docker compose exec -T cli "$@" </dev/null; }

site sh -c 'rm -rf /tmp/check && mkdir /tmp/check'
docker compose exec -T cli sh -c 'cat > /tmp/check/liberonda-privacy.zip' < ../../dist/liberonda-privacy.zip
site sh -c 'cd /tmp/check && unzip -q liberonda-privacy.zip'
site wp plugin install plugin-check --activate
trap 'site wp plugin uninstall plugin-check --deactivate; site rm -rf /tmp/check' EXIT
report="$(site wp plugin check /tmp/check/liberonda-privacy --slug=liberonda-privacy --format=csv)"
echo "$report"
if grep -q ',ERROR,' <<< "$report"; then
	exit 1
fi
