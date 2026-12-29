# AEMET Forecast

Módulo para Drupal que muestra la predicción diaria de cualquier municipio español, con datos de [AEMET OpenData](https://opendata.aemet.es/).

![Página de ejemplo con el buscador, la tarjeta del día y la tabla de la semana](docs/images/portada.png)

- Se puede buscar un municipio por nombre o código postal, sin recargar la página.
- Funciona sin JavaScript y con lector de pantalla.
- Una caché compartida evita superar el límite de peticiones de AEMET.
- Si AEMET falla, la página sigue funcionando y muestra un aviso.
- La API key nunca se guarda en la configuración ni en los registros.
- Los textos están en inglés y en español.

Hay dos formas de usarlo:

- [**Probarlo en tu ordenador:**](#probarlo-en-tu-ordenador) crea la página de la imagen desde cero.
- [**Instalarlo en un Drupal que ya tienes.**](#instalarlo-en-un-drupal-existente)

## Probarlo en tu ordenador

### Qué necesitas

- [Git](https://git-scm.com/), [Docker](https://docs.ddev.com/en/stable/users/install/docker-installation/) y [DDEV](https://docs.ddev.com/en/stable/users/install/ddev-installation/) 1.25 o superior.
- Una [API key de AEMET](https://opendata.aemet.es/centrodedescargas/altaUsuario). Es gratuita y llega por correo. Sin ella, la página funciona, pero muestra un aviso en lugar de la predicción.

> **En Windows**, ejecuta todo dentro de Ubuntu (WSL2), también DDEV, y clona el proyecto en tu carpeta de Linux. En Docker Desktop, activa *Settings > Resources > WSL integration > Ubuntu*.

### Pasos

1. Descarga el proyecto:

   ```bash
   git clone https://github.com/mariorivzz/aemet_forecast.git
   cd aemet_forecast
   ```

2. Crea el archivo `.ddev/config.local.yaml` con tu API key. Git lo ignora, así que no se subirá:

   ```yaml
   web_environment:
     - AEMET_API_KEY=tu-clave
   ```

3. Arranca y prepara el sitio. La primera vez tarda varios minutos:

   ```bash
   ddev start
   ddev setup
   ```

4. Abre <https://aemet-forecast.ddev.site>. Para administrar el sitio, entra en `/user/login` con el usuario `admin` y la contraseña `admin`.

Si algo falla, mira [los problemas frecuentes](docs/01-entorno.md#problemas-frecuentes).

### Uso diario

| Comando | Para qué sirve |
|---|---|
| `ddev start` y `ddev stop` | Arrancar y parar. Los datos se conservan |
| `ddev drush cache:rebuild` | Ver los cambios hechos en el código |
| `ddev phpunit` | Tests |
| `ddev phpcs` | Estilo del código |
| `ddev phpstan` | Análisis de tipos |

## Instalarlo en un Drupal existente

Necesitas Drupal 11.5 con PHP 8.3 o superior, o Drupal 12 con PHP 8.5 o superior.

1. Añade el repositorio e instala el módulo:

   ```bash
   composer config repositories.aemet_forecast vcs https://github.com/mariorivzz/aemet_forecast
   composer require mariorivzz/aemet_forecast:dev-main
   drush pm:install aemet_forecast
   ```

2. Define la variable de entorno `AEMET_API_KEY` en el servidor y léela desde `settings.php`:

   ```php
   $settings['aemet_forecast.api_key'] = getenv('AEMET_API_KEY') ?: '';
   ```

3. En **Estructura > Diseño de bloques**, coloca el bloque **Predicción diaria de AEMET** (*AEMET daily forecast* en inglés).

4. Indica el código INE del municipio que se mostrará por defecto, por ejemplo `28079` para Madrid. Son cinco cifras, dos de provincia y tres de municipio, y **no es el código postal**. Puedes consultarlo en [data/municipalities.csv](data/municipalities.csv). En el mismo formulario puedes quitar el buscador.

El tema de la imagen no forma parte del módulo: el bloque se adapta al tema de tu sitio.

Al actualizar a una versión nueva, ejecuta `drush cache:rebuild`.

## Si no aparece la predicción

El motivo queda en **Informes > Mensajes de registro recientes**, en el canal `aemet_forecast`:

| Mensaje | Causa |
|---|---|
| `The AEMET API key is not configured` | Falta la variable o la línea de `settings.php` |
| `HTTP status 401` | La clave no es válida |
| `HTTP status 429` | Se ha superado el límite de peticiones |
| `status 404 in the response body` | No hay datos para ese municipio |

Los fallos se recuerdan cinco minutos. Para reintentar antes, ejecuta `drush cache:rebuild`.

Si no hay ningún mensaje, puede que se haya superado el límite de búsquedas: 15 municipios nuevos por minuto entre todos los visitantes. Espera un minuto.

## Documentación

1. [Entorno](docs/01-entorno.md): qué hace `ddev setup`, los archivos del proyecto y los problemas frecuentes.
2. [Arquitectura](docs/02-arquitectura.md): las clases y las decisiones de diseño.
3. [Cliente de AEMET](docs/03-cliente-aemet.md): las particularidades de su API y la seguridad.
4. [Caché](docs/04-cache.md): cuánto dura cada dato y por qué.
5. [Bloque y accesibilidad](docs/05-bloque-y-accesibilidad.md)
6. [Calidad y CI](docs/06-calidad-y-ci.md)

## Licencia y datos

Código bajo [GPL-2.0-or-later](LICENSE). Los datos son © AEMET, que autoriza su uso si se la cita como autora; el bloque incluye esa cita.

Los códigos postales de `data/municipalities.csv` son una elaboración propia con datos del Callejero del Censo Electoral, extraídos del sitio web del INE: [www.ine.es](https://www.ine.es/).

La página de ejemplo usa la tipografía [Figtree](.ddev/demo/cielo/fonts/LICENSE), con licencia SIL Open Font License.
