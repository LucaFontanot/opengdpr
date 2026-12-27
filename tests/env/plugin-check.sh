#!/bin/bash
# Runs the Plugin Check of WordPress on dist/opengdpr.zip, as the plugin directory does.
set -euo pipefail
cd "$(dirname "$0")"
site() { docker compose exec -T cli "$@" </dev/null; }

site sh -c 'rm -rf /tmp/check && mkdir /tmp/check'
docker compose exec -T cli sh -c 'cat > /tmp/check/opengdpr.zip' < ../../dist/opengdpr.zip
site sh -c 'cd /tmp/check && unzip -q opengdpr.zip'
site wp plugin install plugin-check --activate
trap 'site wp plugin uninstall plugin-check --deactivate; site rm -rf /tmp/check' EXIT
report="$(site wp plugin check /tmp/check/opengdpr --slug=opengdpr --format=csv)"
echo "$report"
if grep -q ',ERROR,' <<< "$report"; then
	exit 1
fi
