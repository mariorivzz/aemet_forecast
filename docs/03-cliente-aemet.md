# 3. El cliente de AEMET

Archivo: `src/AemetClient.php`

## Las dos peticiones

1. Se pide la predicción con la API key. AEMET no la devuelve: responde con una URL en `datos`.
2. Se pide esa URL, ya sin clave, y llega la predicción.

La URL dura unos cinco minutos, según las [preguntas frecuentes de AEMET](https://opendata.aemet.es/centrodedescargas/docs/FAQs220424.pdf). Por eso se guarda la predicción y nunca la URL.

## Problemas que resuelve

### Un 200 no garantiza que haya datos
Al llamar sin clave, AEMET respondió `200` con el cuerpo vacío. Además, algunos errores llegan dentro del cuerpo, en el campo `estado`. El cliente comprueba tres cosas, en este orden:

1. El código HTTP es 200.
2. El cuerpo es JSON válido.
3. `estado`, si existe, es 200.

### La codificación
`json_decode()` solo acepta UTF-8, pero la especificación de AEMET dice que los datos usan **ISO-8859-15**. Una "Á" rompería el JSON entero.

No todo llega así. Algunos errores vienen en UTF-8 y, en las predicciones, **el nombre del municipio y el de la provincia llegan en UTF-8 dentro de un texto en ISO-8859-15**. Si se convierte todo, "Ávila" acaba como "Ãvila".

Por eso `toUtf8()` recorre el texto: deja los caracteres que ya son UTF-8 y convierte solo los demás.

### Tramos vacíos
Cada día se divide en tramos (`00-24`, `12-24`, `18-24`...). Los del día actual que ya han pasado llegan vacíos, incluido `00-24`. Se usa el primer tramo con descripción, y la lluvia de **ese mismo tramo**, porque los pasados pueden contener un 0 engañoso.

## Seguridad

| Riesgo | Medida |
|---|---|
| La clave acaba en registros de servidores | Va en una cabecera, no en la URL |
| La clave acaba en los registros de Drupal | No se copia el mensaje de Guzzle ni se encadena su excepción |
| La clave acaba en Git | Se lee con `Settings`, que nunca se exporta |
| La respuesta apunta a otro servidor | Solo se aceptan URL de `https://opendata.aemet.es/` y no se siguen redirecciones |
| AEMET no responde y bloquea la página | 3 s para conectar y 5 s por petición |

El penúltimo riesgo se llama **SSRF**: conseguir que tu servidor haga peticiones a donde quiera un atacante.

Comprobar la URL no basta: Guzzle sigue redirecciones por defecto, y una podría llevar a otro servidor. Además, al cambiar de servidor solo elimina las cabeceras `Authorization` y `Cookie`, así que `api_key` viajaría con la petición. Por eso se usa `'allow_redirects' => FALSE`.

## ¿Por qué no reintenta?
La petición ocurre mientras alguien espera la página. Reintentar alargaría la espera y, con un error 429, empeoraría el problema. El siguiente intento llega cuando caduca el fallo guardado, a los cinco minutos.

## Cómo se ha comprobado
Los tests usan respuestas simuladas, para no depender de AEMET. Además, se ha probado a mano con una API key real: así se descubrió la mezcla de codificaciones, que ahora tiene su propio test.
