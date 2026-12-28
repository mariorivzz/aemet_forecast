# AEMET Forecast

Módulo para Drupal que muestra en un bloque accesible la predicción diaria de un municipio español, con datos de [AEMET OpenData](https://opendata.aemet.es/).

- Los visitantes pueden buscar otro municipio por nombre o código postal, sin recargar la página.
- Una caché compartida evita superar el límite de peticiones de AEMET.
- Si AEMET falla, la página sigue funcionando y muestra un aviso.
- La API key nunca se guarda en la configuración ni en los registros.
- Funciona sin JavaScript.

## Requisitos

- Drupal 11.5 o 12
- PHP 8.3 o superior (Drupal 12 exige 8.5)
- Una [API key de AEMET](https://opendata.aemet.es/centrodedescargas/altaUsuario), gratuita

## Instalación

1. Añade el repositorio e instala el módulo:

   ```bash
   composer config repositories.aemet_forecast vcs https://github.com/mariorivzz/aemet_forecast
   composer require mariorivzz/aemet_forecast:dev-main
   drush pm:install aemet_forecast
   ```

2. Define la variable de entorno `AEMET_API_KEY` en el servidor.

3. Léela desde `settings.php`:

   ```php
   $settings['aemet_forecast.api_key'] = getenv('AEMET_API_KEY') ?: '';
   ```

4. En **Estructura > Diseño de bloques**, coloca el bloque **AEMET daily forecast** e indica el código INE del municipio. Son cinco cifras: dos de provincia y tres de municipio. Por ejemplo, `28079` para Madrid. Es el municipio que se muestra por defecto; en el mismo formulario puedes quitar el buscador.

## Si no aparece la predicción

El motivo queda en los registros de Drupal, en el canal `aemet_forecast`:

| Mensaje | Causa |
|---|---|
| `The AEMET API key is not configured` | Falta la variable o la línea de `settings.php` |
| `HTTP status 401` | La clave no es válida |
| `HTTP status 429` | Se ha superado el límite de peticiones |
| `status 404 in the response body` | No hay datos para ese municipio |

Los fallos se recuerdan cinco minutos. Para reintentar antes, ejecuta `drush cache:rebuild`.

## Desarrollo

Necesitas Docker y [DDEV](https://ddev.com/).

```bash
ddev start
ddev poser            # Descarga Drupal y las herramientas
ddev symlink-project  # Enlaza el módulo dentro de Drupal

ddev phpcs
ddev phpstan
ddev phpunit
```

La guía completa está en [docs/01-entorno.md](docs/01-entorno.md) y las decisiones de diseño, en [docs/02-arquitectura.md](docs/02-arquitectura.md).

## Licencia y datos

Código bajo GPL-2.0-or-later. Los datos son © AEMET, que autoriza su uso si se la cita como autora; el bloque incluye esa cita.

Los códigos postales de `data/municipalities.csv` son una elaboración propia con datos del Callejero del Censo Electoral, extraídos del sitio web del INE: [www.ine.es](https://www.ine.es/).
