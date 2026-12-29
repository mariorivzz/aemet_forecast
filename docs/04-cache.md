# 4. La caché

Es la parte más difícil del módulo: hay que mostrar datos recientes sin preguntar a AEMET en cada visita.

## Las capas

| Capa | Guarda | ¿Respeta `max-age`? |
|---|---|---|
| `ForecastProvider` | Los datos de AEMET | Es quien decide la caducidad |
| Render cache | El HTML del bloque | Sí |
| Dynamic Page Cache | La página sin sus partes personales | Sí |
| Internal Page Cache | La página completa, para anónimos | **No** |

## Primera capa: los datos

- Una predicción se guarda **30 minutos**.
- Un fallo se guarda **5 minutos**. Si no, con AEMET caído, cada visita esperaría a que se agotara el tiempo.

El límite de AEMET es de 40 peticiones por minuto y usuario. Cada predicción necesita dos, así que, en el peor caso, caben 20 municipios por minuto.

### El bloqueo
Si la caché caduca y llegan 50 visitas a la vez, las 50 preguntarían a AEMET. Con `lock`, solo pregunta la primera. Las demás esperan hasta 5 segundos y leen su resultado. Este problema se llama **cache stampede**.

Hay dos casos menos evidentes:

- **La predicción se guarda justo antes de obtener el bloqueo.** Una visita mira la caché, no encuentra nada y consigue el bloqueo que otra acaba de soltar. Por eso se vuelve a mirar la caché antes de llamar a AEMET.
- **AEMET tarda más que la espera.** Las dos peticiones pueden sumar unos 10 segundos. Quien espera 5 y no encuentra nada muestra el aviso, pero solo durante **1 minuto**, porque la predicción puede estar a punto de llegar.

### El límite de las búsquedas
Con el buscador, cualquiera puede pedir miles de municipios distintos, y ninguno estaría en la caché. Para no agotar la cuota de AEMET, las búsquedas solo pueden pedirle **15 predicciones nuevas por minuto entre todos los visitantes**. Lo cuenta el servicio `flood` de Drupal.

El límite es común, no por IP, porque AEMET cuenta por API key. Las predicciones ya guardadas y el municipio elegido por el sitio no se limitan. Quien lo supera ve el aviso, que caduca en un minuto.

### La caché de cada búsqueda
El bloque declara los contextos `url.query_args:place` y `url.query_args:municipality`, para que Drupal guarde una versión por búsqueda. Las sugerencias no pasan por Page Cache, porque crearían una entrada por cada texto tecleado; las guarda el navegador durante una hora.

## El bloque: tiempo restante, no tiempo total

```php
'max-age' => max(1, $result->expires - $this->time->getRequestTime()),
```

Si a los datos les quedan 10 minutos, el bloque se guarda 10 minutos. Con 30 fijos, el bloque seguiría mostrando datos ya caducados.

## El problema de los usuarios anónimos

Internal Page Cache ignora `max-age`. Sin hacer nada, un visitante anónimo vería la misma predicción, **o el mismo error**, hasta que alguien vaciara la caché.

La opción *Tiempo de vida de la página* no lo arregla: solo cambia la cabecera para navegadores y proxies.

Lo que sí respeta es la cabecera `Expires`. `PageCacheSubscriber` la añade solo a las páginas que contienen el bloque, y las reconoce por la etiqueta de caché `aemet_forecast`. También acorta `Cache-Control`, para que un navegador o una CDN no guarden la página más tiempo.

### Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| `max-age: 0` | Page Cache también lo ignora |
| Desactivar la caché de la página | Cada visita anónima reconstruiría la página |
| Vaciar por etiqueta desde cron | Cron está fuera de alcance |
| Cargar el bloque con JavaScript | No funcionaría sin él |

### Dos detalles del código
- **Prioridad `-100`:** se ejecuta después de que Drupal haya reunido los datos de caché y puesto sus cabeceras.
- **Mínimo de 60 segundos:** Page Cache interpreta una fecha que no sea futura como "permanente", justo lo contrario de lo que se busca.

## Limitación conocida

Las capas se pueden sumar. Una página que se guarda justo antes de que caduque el bloque puede heredar su `max-age` original, no el tiempo restante. Con 30 minutos y cuatro capas, el máximo teórico ronda las dos horas. Es aceptable en una predicción diaria, que además muestra siempre la fecha de cada día y nunca "hoy".

## Cómo verlo

```bash
curl -skI https://aemet-forecast.ddev.site/ | grep -iE 'expires|cache'
```

La segunda vez verás `X-Drupal-Cache: HIT` y la misma fecha en `Expires`.

Para forzar una actualización:

```bash
ddev drush cache:tags aemet_forecast
```
