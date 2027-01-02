#!/bin/bash
# Builds the isolated test site: WordPress + WooCommerce + the form, newsletter
# and account plugins the integrations target. Safe to run repeatedly.
set -euo pipefail
cd "$(dirname "$0")"
PORT="${LIBERONDA_PRIVACY_PORT:-8093}"
docker compose up -d
wp() { docker compose exec -T cli wp "$@"; }
until docker compose exec -T cli test -f /var/www/html/wp-config.php; do sleep 1; done
docker compose exec -T cli sh -c 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/liberonda-privacy/tests/env/mail.php wp-content/mu-plugins/lbp-mail.php'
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
# Liberonda Forms is not in the directory yet: the ZIP or the folder of the plugin can be given.
if [ -n "${LIBERONDA_PRIVACY_LIBERONDA_FORMS:-}" ]; then
  docker compose exec -T cli sh -c 'rm -rf wp-content/plugins/liberonda-forms && mkdir wp-content/plugins/liberonda-forms'
  if [ -d "$LIBERONDA_PRIVACY_LIBERONDA_FORMS" ]; then
    tar -C "$LIBERONDA_PRIVACY_LIBERONDA_FORMS" -c liberonda-forms.php uninstall.php includes templates blocks assets | docker compose exec -T cli tar -x -C wp-content/plugins/liberonda-forms
  else
    docker compose exec -T cli sh -c 'cat > /tmp/liberonda-forms.zip && wp plugin install /tmp/liberonda-forms.zip --force' < "$LIBERONDA_PRIVACY_LIBERONDA_FORMS"
  fi
  wp plugin activate liberonda-forms
fi
wp plugin list --fields=name,status,version
