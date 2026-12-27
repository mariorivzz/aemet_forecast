# 5. El bloque y la accesibilidad

Archivos: `src/Plugin/Block/DailyForecastBlock.php`, `templates/aemet-forecast.html.twig` y `css/aemet-forecast.css`

## Cómo encaja en Drupal

- El atributo `#[Block]` hace que Drupal descubra el bloque.
- `blockForm()`, `blockValidate()` y `blockSubmit()` gestionan el municipio.
- `build()` devuelve un **render array**: describe qué mostrar, y Drupal genera el HTML después. Así puede cachearlo y un tema puede cambiarlo.
- `config/schema` define el tipo de cada ajuste y vuelve a validar el código de cinco cifras.

## ¿Por qué una tabla?
Los datos tienen dos ejes: días y valores. En una tabla, un lector de pantalla anuncia "Lunes 28 de diciembre, Máxima, 15 °C". Con una lista de `div`, el usuario tendría que recordar qué es cada número.

## Criterios WCAG 2.2 AA

| Criterio | Cómo se cumple |
|---|---|
| 1.1.1 Contenido no textual | No hay iconos: el cielo se describe con texto |
| 1.3.1 Información y relaciones | `caption` y `th` con `scope` |
| 1.4.1 Uso del color | Nada depende del color |
| 1.4.3 Contraste | Los colores se heredan del tema |
| 1.4.10 Reajuste | Si la tabla no cabe, se desplaza ella y no la página |
| 2.1.1 Teclado | La zona desplazable recibe el foco (`tabindex="0"`) |
| 2.4.7 Foco visible | Contorno de 2 px |
| 3.1.2 Idioma de las partes | `lang="es"` en los textos de AEMET |
| 3.3.1 y 3.3.3 Errores | El formulario explica el fallo y da un ejemplo |
| 4.1.2 Nombre, función, valor | La zona desplazable toma su nombre del título de la tabla |

El contraste final y el foco de los enlaces dependen del tema. Una revisión automática no detecta todo: conviene probarlo también con teclado y con un lector de pantalla como NVDA.

## Seguridad en el HTML
Twig escapa las variables. Si AEMET enviara `<b>`, se vería como texto. Hay un test que lo comprueba.

## Fechas
Los días anteriores a hoy no se muestran, usando la hora de `Europe/Madrid`. **Limitación:** en Canarias, el día actual desaparece una hora antes de su medianoche.
