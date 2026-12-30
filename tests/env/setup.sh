#!/bin/bash
# Builds the isolated test site: WordPress + WooCommerce + the form, newsletter
# and account plugins the integrations target. Safe to run repeatedly.
set -euo pipefail
cd "$(dirname "$0")"
PORT="${WPOG_PORT:-8093}"
docker compose up -d
wp() { docker compose exec -T cli wp "$@"; }
until docker compose exec -T cli test -f /var/www/html/wp-config.php; do sleep 1; done
docker compose exec -T cli sh -c 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/opengdpr/tests/env/mail.php wp-content/mu-plugins/wpog-mail.php'
if ! wp core is-installed 2>/dev/null; then
  # Local-only credentials for the throwaway site.
  wp core install --url="http://localhost:$PORT" --title="Bottega Demo" --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email
fi
wp rewrite structure '/%postname%/' --hard
wp theme install storefront twentytwentyfive || true
# Those that the directory no longer has are skipped, and so are their tests.
for p in woocommerce contact-form-7 wpforms-lite ninja-forms fluentform forminator formidable elementor \
         mailchimp-for-wp mailpoet newsletter fluent-crm wp-consent-api everest-forms arforms-form-builder sureforms jetpack ultimate-member; do
  wp plugin is-installed "$p" || wp plugin install "$p" || echo "skip $p"
done
# OpenForms is not in the directory yet: the ZIP or the folder of the plugin can be given.
if [ -n "${WPOG_OPENFORMS:-}" ]; then
  docker compose exec -T cli sh -c 'rm -rf wp-content/plugins/openforms && mkdir wp-content/plugins/openforms'
  if [ -d "$WPOG_OPENFORMS" ]; then
    tar -C "$WPOG_OPENFORMS" -c openforms.php uninstall.php includes templates blocks assets | docker compose exec -T cli tar -x -C wp-content/plugins/openforms
  else
    docker compose exec -T cli sh -c 'cat > /tmp/openforms.zip && wp plugin install /tmp/openforms.zip --force' < "$WPOG_OPENFORMS"
  fi
  wp plugin activate openforms
fi
wp plugin list --fields=name,status,version
