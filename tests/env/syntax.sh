#!/bin/sh
# Reads every PHP file with the PHP at hand, without running it. Start it in the main folder.
set -eu
find liberonda-privacy.php uninstall.php includes languages tests tools -name '*.php' > /tmp/files
failed=0
while read -r file; do
	php -l "$file" > /tmp/out 2>&1 || { cat /tmp/out; failed=1; }
	# A deprecated construct is not an error for PHP.
	if grep -q '^\(PHP \)\?\(Deprecated\|Warning\)' /tmp/out; then cat /tmp/out; failed=1; fi
done < /tmp/files
echo "$(wc -l < /tmp/files) files read with PHP $(php -r 'echo PHP_VERSION;')"
exit "$failed"
