# 6. Calidad, tests y CI

## Las tres herramientas

| Comando | Qué comprueba |
|---|---|
| `ddev phpcs` | Estilo y malas prácticas de Drupal |
| `ddev phpstan` | Errores de tipos, sin ejecutar el código |
| `ddev phpunit` | Que el código hace lo que debe |

`ddev phpstan` usa PHP 8.3, y con PHP 8.5 pueden salir avisos distintos. Para comprobarlo antes de subir los cambios:

```bash
ddev exec 'cd web/modules/custom/aemet_forecast && php8.5 /var/www/html/vendor/bin/phpstan analyze .'
```

En PHPStan hay una sola excepción, limitada a `src/Plugin`: Drupal no describe el contenido de sus arrays de formularios y render.

## Unit o Kernel

- **Unit:** no arranca Drupal. Es muy rápido y sirve para lógica pura.
- **Kernel:** arranca Drupal con una base de datos, pero sin navegador. Sirve para comprobar que las piezas encajan.

| Test | Tipo | Comprueba |
|---|---|---|
| `DailyForecastTest` | Unit | Tramos vacíos, valores ausentes y estructuras inesperadas |
| `AemetClientTest` | Unit | Las dos peticiones, las codificaciones, cada fallo y que la clave no se filtra |
| `MunicipalityRepositoryTest` | Unit | La búsqueda por nombre y código postal, con los datos reales |
| `AemetForecastTest` | Kernel | Caché, bloqueo, buscador, límite de búsquedas, HTML accesible, validación, caducidad para anónimos y desinstalación |

Ningún test llama a AEMET. `MockHandler`, de Guzzle, devuelve respuestas preparadas. Así los tests no necesitan clave, no gastan peticiones y no fallan si AEMET se cae.

**Lo que no cubren:** el JavaScript del buscador. Si lo cambias, pruébalo en el navegador: sugerencias, teclado, botón Atrás y la búsqueda con JavaScript desactivado.

## GitHub Actions

`.github/workflows/ci.yml` se ejecuta en cada push a `main` y en cada pull request:

| Drupal | PHP | Motivo |
|---|---|---|
| 11.5 | 8.3 | Las versiones mínimas admitidas |
| 12.0 | 8.5 | Demuestra que `^12` no es solo una promesa |

Cada combinación crea un Drupal nuevo e instala el módulo **con Composer**, igual que un usuario. Así también se prueba `composer.json`. Usa `drupal/core` en lugar de `drupal/core-recommended`, por el motivo que se explica en [Entorno](01-entorno.md#decisiones). Drupal core se descarga desde su código fuente porque el paquete comprimido no incluye las clases base de los tests.

La instalación con Drush solo se prueba en 11.5, porque ninguna versión estable de Drush se puede instalar hoy junto a las herramientas de desarrollo de Drupal 12. En 12, la instalación y la desinstalación las cubre el test Kernel.

`permissions: contents: read` da al proceso solo permiso de lectura. La CI no necesita la API key, así que no hay ningún secreto que proteger.
