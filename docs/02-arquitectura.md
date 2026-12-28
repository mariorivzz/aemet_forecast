# 2. Arquitectura

## El recorrido de una visita

```
Visita
  └─ DailyForecastBlock        pide la predicción de un municipio
       └─ ForecastProvider     ¿está en caché?
            ├─ sí ─────────────> la devuelve
            └─ no ─ AemetClient  dos peticiones HTTP a AEMET
                      └─ DailyForecast::fromApi()  JSON -> objeto
       └─ aemet-forecast.html.twig   objeto -> HTML
  └─ PageCacheSubscriber       pone fecha de caducidad a la página
```

## Una responsabilidad por clase

| Clase | Sabe de | No sabe de |
|---|---|---|
| `AemetClient` | HTTP, API key, codificación | Caché, HTML |
| `DailyForecast` y `ForecastDay` | La estructura de los datos de AEMET | HTTP, Drupal |
| `ForecastProvider` | Caché, bloqueo, registros | HTTP, HTML |
| `ForecastResult` | La predicción (o su ausencia) y cuándo caduca | Todo lo demás |
| `DailyForecastBlock` | Configuración, fechas, render array | AEMET, HTTP |
| `PageCacheSubscriber` | La cabecera `Expires` | El contenido |
| `AemetForecastHooks` | Registrar la plantilla y la traducción | Todo lo demás |

La prueba de que está bien repartido: si AEMET cambia su JSON, solo tocas `DailyForecast`. Si cambia la caducidad, solo `ForecastProvider`.

## Decisiones

### Inyección de dependencias
Las clases reciben lo que necesitan en el constructor, en lugar de llamar a `\Drupal::service()`. Así se ve de qué depende cada una y los tests pueden pasar sustitutos. `aemet_forecast.services.yml` indica a Drupal cómo construirlas.

### Solo una interfaz
`AemetClientInterface` existe porque los tests necesitan un cliente falso. Las demás clases tienen una sola implementación, así que una interfaz sería código sin uso.

### Objetos en vez de arrays
`$day->maximum` tiene un tipo conocido, y PHPStan avisa si lo escribes mal. Con `$day['temperatura']['maxima']`, el error aparecería al ejecutar. Son `readonly` porque una predicción recibida no debe cambiar.

### Un único tipo de excepción
Quien llama solo necesita saber que no hay predicción. El motivo va en el mensaje, para los registros.

### `NULL` no es cero
Una temperatura de 0 °C es un dato; la ausencia de temperatura, no. Por eso los campos son `?int` y la plantilla muestra "No data".

### Propiedades `protected` en el bloque
Las demás clases usan `private readonly`, pero el bloque no. Drupal puede serializar los plugins dentro de un formulario y necesita restaurar esas propiedades después. PHPStan detectó este problema durante el desarrollo.

### Los iconos salen del código de AEMET
`DailyForecast` convierte el código del cielo en un nombre de icono. Así, la plantilla no depende de los códigos de AEMET. Los iconos son decorativos: el texto del cielo siempre los acompaña.

### Textos en inglés con traducción incluida
Drupal espera que el código esté en inglés. La traducción al español está en `translations/aemet_forecast.es.po` y Drupal la importa si el sitio usa ese idioma.

## Lo que se dejó fuera
Formulario global de ajustes, cron, JavaScript, mapas, buscador de municipios y predicción por horas. El municipio se configura en cada bloque, así que un ajuste global no aportaría nada.

## Diferencias con el módulo contrib `aemet`
Ese módulo muestra la predicción **por horas**; este, la diaria. Además, aquí la clave no se guarda en la configuración, los textos con acentos se convierten desde su codificación real, el bloque caduca con sus datos y hay tests automáticos.
