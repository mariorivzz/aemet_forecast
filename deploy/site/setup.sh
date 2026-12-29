#!/bin/sh
# Installs the site the first time and updates it afterwards. Kubernetes runs it
# in a Job, once per deployment, and it can be repeated safely.
set -eu
cd /opt/drupal

echo "==> Waiting for the database"
until drush sql:query 'SELECT 1' > /dev/null 2>&1; do sleep 2; done

# "set -e" stops the script if this query fails. A failure must never look like
# an empty database, because site:install deletes every table.
tables=$(drush sql:query 'SHOW TABLES')
if [ -z "$tables" ]; then
  echo "==> Installing Drupal"
  drush site:install standard --locale=es --site-name="El tiempo" \
    --account-name=admin --account-pass="$ADMIN_PASSWORD" --yes
fi

if [ "$(drush state:get site.ready)" != "1" ]; then
  echo "==> Configuring the site"
  drush pm:install aemet_forecast --yes
  drush theme:install cielo --yes
  drush php:script scripts/site.php
  # The web pods wait for this mark before they start.
  drush state:set site.ready 1
fi

echo "==> Updating the database"
drush updatedb --yes
drush cache:rebuild
