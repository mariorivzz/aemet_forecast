# syntax=docker/dockerfile:1

# Build from the root of the repository:
#   docker build -f deploy/Dockerfile -t aemet-site:dev .

# --- PHP with the extensions that Drupal needs. ---
FROM php:8.3-apache AS base
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions apcu gd opcache pdo_mysql

# --- Drupal and its dependencies. Composer does not reach the final image. ---
FROM base AS build
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/
WORKDIR /opt/drupal
# Only these files invalidate the slow layer, not every change in the module.
COPY deploy/site/composer.json deploy/site/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader

# --- Final image. ---
FROM base
# Drush needs the client to install the site.
RUN apt-get update \
  && apt-get install -y --no-install-recommends mariadb-client \
  && rm -rf /var/lib/apt/lists/* \
  && a2enmod rewrite

COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-site.ini
# An unprivileged user cannot listen on port 80.
RUN echo 'Listen 8080' > /etc/apache2/ports.conf

WORKDIR /opt/drupal
COPY --from=build /opt/drupal ./
COPY deploy/site/settings.php web/sites/default/settings.php
COPY .ddev/demo/cielo web/themes/custom/cielo
COPY .ddev/demo/site.php scripts/site.php
COPY --chmod=755 deploy/site/setup.sh /usr/local/bin/site-setup
COPY aemet_forecast.*.yml composer.json web/modules/custom/aemet_forecast/
COPY config web/modules/custom/aemet_forecast/config
COPY css web/modules/custom/aemet_forecast/css
COPY data web/modules/custom/aemet_forecast/data
COPY js web/modules/custom/aemet_forecast/js
COPY src web/modules/custom/aemet_forecast/src
COPY templates web/modules/custom/aemet_forecast/templates
COPY translations web/modules/custom/aemet_forecast/translations

# The code belongs to root, so the web server cannot change it. It can only
# write to the uploaded files, which will be a volume, and to /tmp.
# Drupal only accepts settings.php as complete if config/sync exists.
RUN install -d config/sync \
  && install -d -o www-data -g www-data web/sites/default/files

ENV PATH="/opt/drupal/vendor/bin:${PATH}" \
  HOME=/tmp \
  APACHE_RUN_DIR=/tmp \
  APACHE_LOCK_DIR=/tmp \
  APACHE_PID_FILE=/tmp/apache2.pid

# A number, because Kubernetes cannot check that a name is not root.
USER 33:33
EXPOSE 8080
