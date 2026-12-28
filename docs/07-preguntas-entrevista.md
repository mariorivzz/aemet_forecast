# 7. Preguntas de entrevista

Intenta responder en voz alta antes de abrir cada respuesta.

## Fundamentos

<details><summary>1. ¿Por qué se repite la versión de Drupal en <code>composer.json</code> y en <code>.info.yml</code>?</summary>

Composer la usa para decidir qué descarga y Drupal, para decidir qué activa. Si no coinciden, se podría descargar un módulo que después no se puede instalar.
</details>

<details><summary>2. ¿Dónde está la API key y por qué no en la configuración de Drupal?</summary>

En una variable de entorno que lee `settings.php`. La configuración se exporta a archivos YAML que acaban en Git; `Settings` nunca se exporta. En Kubernetes, la variable vendrá de un Secret.
</details>

<details><summary>3. ¿Por qué no usaste el módulo Key?</summary>

Es una buena opción si hay muchas claves o si las gestionan editores. Para una sola, añade una dependencia y una pantalla sin aportar seguridad.
</details>

## Diseño

<details><summary>4. ¿Por qué solo una clase tiene interfaz?</summary>

Porque es la única con dos implementaciones: la real y la de los tests. Una interfaz con una sola implementación es código que mantener sin beneficio.
</details>

<details><summary>5. ¿Qué pasa si AEMET está caído?</summary>

El cliente espera como máximo 5 segundos por petición y lanza `AemetException`. El proveedor registra el motivo y guarda el fallo 5 minutos. El bloque muestra un aviso y el resto de la página funciona con normalidad.
</details>

<details><summary>6. ¿Por qué convertir la codificación?</summary>

AEMET documenta ISO-8859-15 y `json_decode()` exige UTF-8. Primero se comprueba, porque algunos errores sí llegan en UTF-8 y convertirlos dos veces estropearía los acentos.
</details>

## Caché

<details><summary>7. ¿Qué diferencia hay entre Dynamic Page Cache e Internal Page Cache?</summary>

Dynamic guarda la página sin sus partes personales, sirve para todos los usuarios y respeta `max-age`. Internal guarda la página completa, solo para anónimos, y lo ignora.
</details>

<details><summary>8. ¿Cómo caduca entonces la página de un anónimo?</summary>

Internal Page Cache sí respeta la cabecera `Expires`. Un suscriptor la añade a las páginas con el bloque, a partir del `max-age` de la respuesta.
</details>

<details><summary>9. ¿Por qué el bloque no usa siempre 30 minutos?</summary>

Usa el tiempo que les queda a los datos. Si les quedaran 2 minutos y el bloque se guardara 30, mostraría datos caducados durante 28.
</details>

<details><summary>10. Caduca la caché y llegan 50 visitas a la vez. ¿Cuántas peticiones recibe AEMET?</summary>

Las dos de una sola predicción. La primera visita obtiene el bloqueo y las demás esperan su resultado. Quien obtiene el bloqueo vuelve a mirar la caché, por si otra visita acaba de guardar la predicción. Si AEMET tarda más de 5 segundos, las que esperan muestran el aviso, que caduca en un minuto.
</details>

## Buscador

<details><summary>11. ¿Por qué el buscador no llama a AEMET con el código postal?</summary>

Porque AEMET solo entiende códigos INE. Un archivo del módulo relaciona ambos y, si un código postal abarca varios municipios, el visitante elige.
</details>

<details><summary>12. ¿Qué pasa si alguien busca mil municipios seguidos?</summary>

Las búsquedas solo pueden pedir a AEMET 15 predicciones nuevas por minuto entre todos los visitantes. El municipio del sitio no cuenta, así que la portada sigue funcionando.
</details>

<details><summary>13. ¿Y si el navegador no ejecuta JavaScript?</summary>

El formulario recarga la página con la misma URL que usaría el JavaScript y muestra lo mismo.
</details>

## Calidad

<details><summary>14. ¿Cuándo eliges un test Unit y cuándo uno Kernel?</summary>

Unit para lógica que no necesita Drupal, como convertir el JSON. Kernel cuando importa la integración: servicios, caché, render o base de datos.
</details>

<details><summary>15. ¿Cómo sabes que la clave no se filtra?</summary>

Un test simula un fallo cuyo mensaje contiene la clave y comprueba que nuestra excepción no la incluye ni encadena la original. También se comprobó con una clave falsa contra AEMET: no apareció en los registros.
</details>

<details><summary>16. ¿Qué mejorarías?</summary>

Actualizar los datos en segundo plano, para que ninguna visita espere; mostrar la última predicción válida si AEMET falla; y probar el JavaScript del buscador en un navegador dentro de la CI.
</details>
