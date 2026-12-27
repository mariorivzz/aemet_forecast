# 1. Entorno y archivos de configuración

## La idea

El repositorio contiene **solo el módulo**. DDEV monta a su alrededor un Drupal desechable para probarlo. `web/` y `vendor/` se generan y nunca se suben a Git.

## Ponerlo en marcha

Trabaja dentro de Ubuntu (WSL2), en `~/projects/aemet_forecast`:

```bash
ddev start
ddev poser
ddev symlink-project
```

Añade esta línea al final de `web/sites/default/settings.php`. Hay que repetirlo si borras `web/`:

```php
$settings['aemet_forecast.api_key'] = getenv('AEMET_API_KEY') ?: '';
```

Instala Drupal y el módulo:

```bash
ddev drush site:install standard -y
ddev drush pm:install aemet_forecast -y
ddev drush user:login
```

## Poner tu API key

Crea `.ddev/config.local.yaml`, que Git ignora:

```yaml
web_environment:
  - AEMET_API_KEY=tu-clave
```

Después ejecuta `ddev restart` y `ddev drush cache:rebuild`.

## Qué hace cada archivo

| Archivo | Para qué sirve | Sin él |
|---|---|---|
| `aemet_forecast.info.yml` | Presenta el módulo a Drupal | Drupal no lo ve |
| `composer.json` | Permite instalarlo con Composer | Habría que copiarlo a mano |
| `.gitignore` | Deja fuera lo generado y los secretos | Podrías subir la clave |
| `.ddev/config.yaml` | Fija PHP, base de datos y tipo de proyecto | Cada máquina sería distinta |
| `phpcs.xml.dist` | Elige los estándares `Drupal` y `DrupalPractice` | Se usaría una plantilla sin `DrupalPractice` |
| `phpstan.neon.dist` | Fija el nivel 6 de análisis | Se usaría el nivel 0, el más permisivo |

## Decisiones que te pueden preguntar

**¿Por qué se repite la versión de Drupal en `composer.json` y en `.info.yml`?**
Las leen programas distintos en momentos distintos. Composer decide qué se puede descargar; Drupal decide qué se puede activar. Si no coinciden, Composer podría descargar un módulo que Drupal luego se niega a instalar.

**¿Por qué no se sube `composer.lock`?**
Un módulo es una dependencia. Las versiones exactas las fija el sitio que lo instala, con su propio `composer.lock`.

**¿Por qué Drupal 11.5 como mínimo?**
Es la versión desde la que se actualiza a Drupal 12. Admitir 11.4 ampliaría las pruebas sin aportar mucho.

**¿Por qué Drush 13 y no 15?**
Drush 15 ya no trae el comando `drush`: aporta sus comandos a `dr`, la nueva consola de Drupal. En Drupal 11.5, Drush 13 sigue siendo el más completo.

**¿Por qué no está en OneDrive?**
OneDrive sincronizaría `vendor/` y `.git/`, con riesgo de bloqueos. Además, el entorno usa enlaces simbólicos, que dan problemas en Windows.
