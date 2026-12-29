# 1. Entorno y archivos de configuración

Los pasos para arrancar el proyecto están en el [README](../README.md#probarlo-en-tu-ordenador). Aquí se explica qué hacen.

## La idea

La raíz del repositorio es **el módulo**, tal como lo instalaría cualquier sitio. DDEV monta a su alrededor un Drupal desechable para probarlo:

| Carpeta | Qué contiene | ¿En Git? |
|---|---|---|
| Raíz (`src/`, `templates/`...) | El módulo | Sí |
| `.ddev/` | El entorno y el sitio de ejemplo | Sí, salvo `config.local.yaml` |
| `web/` y `vendor/` | Drupal y las herramientas, descargados | No |

## Qué hace cada comando

**`ddev start`** arranca dos contenedores: uno con PHP y el servidor web, y otro con la base de datos.

**`ddev setup`** (`.ddev/commands/web/setup`) prepara el sitio de ejemplo:

1. Descarga Drupal y las herramientas con `ddev poser`.
2. Enlaza el módulo dentro de `web/modules/custom` y el tema dentro de `web/themes/custom`. Son enlaces simbólicos: al editar un archivo del repositorio, cambia también en Drupal.
3. Añade a `settings.php` la línea que lee la API key.
4. Instala Drupal en español, el módulo y el tema.
5. Crea la portada y coloca los bloques, con `.ddev/demo/site.php`.

Se puede repetir sin miedo: si Drupal ya está instalado, no modifica el sitio.

## El sitio de ejemplo

El tema se llama **Cielo** y está en `.ddev/demo/cielo`. Está ahí y no en la raíz porque quien instala el módulo en su sitio ya tiene su propio tema.

## Empezar de cero

Esto **borra la base de datos** y todo lo que hayas creado en Drupal. El código del repositorio no se toca:

```bash
ddev delete --omit-snapshot
sudo rm -rf web vendor
ddev start
ddev setup
```

## Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `accessing specified distro mount service` al arrancar | En Docker Desktop, activa *Settings > Resources > WSL integration > Ubuntu* |
| En Windows, el contenedor web nunca llega a estar listo | Se está usando el DDEV de Windows. En PowerShell, ejecuta `ddev stop`; después, `ddev start` desde Ubuntu |
| `ddev: command not found` en Ubuntu | DDEV está instalado en Windows, pero no en Ubuntu. Instálalo también ahí |
| El navegador avisa de que el certificado no es seguro | Ejecuta `mkcert -install` y `ddev restart`. En WSL2, sigue la guía de DDEV para que también lo acepte Windows |
| Aparece «La predicción del tiempo no está disponible» | Revisa `.ddev/config.local.yaml`: la línea debe empezar por `- AEMET_API_KEY=`. Después, `ddev restart` y `ddev drush cache:rebuild` |
| No recuerdas la contraseña | `ddev drush user:login` da un enlace de acceso |
| Un cambio en el código no se ve | `ddev drush cache:rebuild` y recarga con Ctrl+F5 |

## Qué hace cada archivo

| Archivo | Para qué sirve | Sin él |
|---|---|---|
| `aemet_forecast.info.yml` | Presenta el módulo a Drupal | Drupal no lo ve |
| `aemet_forecast.services.yml` | Dice cómo construir las clases | Habría que crearlas a mano |
| `aemet_forecast.routing.yml` | Define la URL de las sugerencias | El buscador no sugeriría municipios |
| `aemet_forecast.libraries.yml` | Declara el CSS y el JavaScript | Drupal no los cargaría |
| `composer.json` | Permite instalarlo con Composer | Habría que copiarlo a mano |
| `.gitignore` | Deja fuera lo generado y los secretos | Podrías subir la clave |
| `.ddev/config.yaml` | Fija PHP, base de datos y tipo de proyecto | Cada máquina sería distinta |
| `.ddev/config.core.yaml` | Usa la versión de Drupal de `composer.json` | `ddev poser` fallaría cuando una dependencia de Drupal tuviera un aviso de seguridad |
| `phpcs.xml.dist` | Elige los estándares `Drupal` y `DrupalPractice` | Se usaría una plantilla sin `DrupalPractice` |
| `phpstan.neon.dist` | Fija el nivel 6 de análisis | Se usaría el nivel 0, el más permisivo |

## Decisiones

**¿Por qué se repite la versión de Drupal en `composer.json` y en `.info.yml`?**
Las leen programas distintos en momentos distintos. Composer decide qué se puede descargar; Drupal decide qué se puede activar. Si no coinciden, Composer podría descargar un módulo que Drupal luego se niega a instalar.

**¿Por qué no se sube `composer.lock`?**
Un módulo es una dependencia. Las versiones exactas las fija el sitio que lo instala, con su propio `composer.lock`.

**¿Por qué Drupal 11.5 como mínimo?**
Es la versión desde la que se actualiza a Drupal 12. Admitir 11.4 ampliaría las pruebas sin aportar mucho.

**¿Por qué Drush 13 y no 15?**
Drush 15 ya no trae el comando `drush`: aporta sus comandos a `dr`, la nueva consola de Drupal. En Drupal 11.5, Drush 13 sigue siendo el más completo.

**¿Por qué `drupal/core` y no `drupal/core-recommended`?**
`core-recommended` fija versiones muy concretas de cada dependencia. Si una tiene un fallo de seguridad, Composer se niega a instalarla y hay que esperar a que Drupal publique una versión nueva. Con `drupal/core` se instala directamente la dependencia corregida.

**¿Por qué el proyecto va en la carpeta de Linux y no en una de Windows?**
El entorno usa enlaces simbólicos, que dan problemas en Windows, y Docker lee mucho más rápido los archivos de Linux. Tampoco conviene una carpeta de OneDrive: sincronizaría `vendor/` y `.git/`, con riesgo de bloqueos.
