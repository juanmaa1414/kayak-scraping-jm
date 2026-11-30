# Kayak Flights Scraping API

Solución al challenge recibido. REST API que hace scraping de Kayak (api de vuelos) a través de **ScrapingBee**
(nunca directamente), normaliza el HTML renderizado a un esquema JSON fijo y
cachea cada búsqueda en **Redis** durante una hora.

## Stack / tools

- **PHP 8.5** / **Laravel 13**.
- **Laravel Octane** con el driver **FrankenPHP**.
- **Redis** como caché de respuestas (persistencia RDB en un volumen con nombre).
- **ScrapingBee** como proxy de scraping.
- **Laravel Telescope** (SQLite) para inspeccionar peticiones, excepciones y logs en local.
- **Pest** para la suite de tests.
- Script de **k6** para la línea base de rendimiento con cache hits.

## Requisitos previos

- Docker 24+ con Docker Compose v2
- Una **clave de API de ScrapingBee**

No hace falta instalar PHP ni Composer en local.

## Iniciar el servicio

```bash
git clone <repository-url>
cd kayak-scraping-jm

cp .env.example .env
# y tu clave real en .env:
#   SCRAPINGBEE_API_KEY=your-key-here

docker compose up -d --build
```

El primer arranque puede tardar un minuto: el entrypoint instala las
dependencias de Composer, genera `APP_KEY` si está vacía, crea el fichero SQLite
y ejecuta las migraciones, y después arranca Octane. Comprobá que está listo
con:

```bash
docker compose ps
curl -s http://localhost:8000/health
```

Tanto `app` como `redis` aparecen como `healthy` cuando el stack está listo.

## Endpoint

La API expone `GET /api/flights` para buscar vuelos de ida y vuelta por ruta y
fechas. Lo hace utilizando query params. Ejemplo:

```
localhost:8000/api/flights?origin=AGP&destination=MAD&departure_date=2027-03-12&return_date=2027-03-15
```

## Algunas decisiones de diseño
- Elegí ScrapingBee porque parece simple de usar y necesitaba eso para construir sin configurar muchas cosas.
- **Por qué Redis**: Aunque involucre una pieza más, y exista un costo mínimo en latencia de red, me parece una opción más valiosa para cuando se desee escalar horizontalmente y al mismo tiempo mantener consistencia global entre instancias del servicio.
Adicional a eso le configuré max memory, modo de almacenamiento RDB (in-memory pero con copia), y volume de Composer para que no pierda los datos ante un down / recreate.
* **Por qué Octane**: Teniendo la opción de usarlo en un greenfield project, es algo interesante de valorar porque entrega mejoras en tiempo y throughput. Además se beneficia también de tener activo OPCache. Pasaría de un habitual ~200ms a unos conseguibles 15-70ms, y esto en una API que paga latencia por cold requests aporta mucho.
- **Qué pasa cuando falla provider**: Decidí devolver un error. Esto es porque, si bien la solución se beneficiaría de un control de ScrapingBee, tener este control dentro del mismo endpoint/lógica sería engorroso, o bien requeriría penalizar algunas requests en una ventana de tiempo solo con tal de chequear si opera OK. O tendría que ofrecer datos riesgosamente stale/viejos. Con ello en mente, pensaría en una feature externa de chekings constantes fuera de la API. Sin embargo, para que esto no pase desapercibido, agregué logging estructurado y un fallo tipificado para error en provider -se puede chequear en Laravel Telescope-.
Esto bien se podría utilizar para configurar una alerta.
- **Se utiliza retry**: en el Adapter de request a ScrapingBee. Así puede reintentar en casos de fallo servidor (500 / no disponible, etc).
- **Por qué organización de código simple / no clean / no hexagonal**: Es un proyecto muy simple y con pocas features a futuro, y pocas responsabilidades como para optar por esa vía primero.
- **Agregadas herramientas**: Laravel Telescope y Swagger para inspeccionar API y acelerar desarrollos.
- Se utilizó un flujo OpenSpec para construir la solución.
- Se utilizó un agente especializado en codificación para implementar el paso `apply` de OpenSpec. Este cuenta con reglas propias que considero importantes de seguir para legibilidad, código de buenas prácticas, limpieza, etc, y que usualmente un agente sin estas reglas ignora o no tiene en cuenta.

### Notas

El código fuente está montado como bind mount, pero Octane mantiene el código de
la aplicación en memoria. Después de cambiar código PHP, reinicia el contenedor
de la app:

```bash
docker compose restart app
```
---

Correr los tests:

```bash
docker compose exec app ./vendor/bin/pest
# o:
docker compose exec app php artisan test
```
---

Ingresar a Telescope o a Swagger:
```
http://localhost:8000/telescope/logs

http://localhost:8000/api/documentation
```
---

Correr el benchmark (intenta medir si llega a <80ms para 100 VUs concurrentes). En mi laptop no llega a rendir así, pero queda muy cerca y seguramente en un server sí lo haga.
Si bien no se realizó una prueba de stress, esto sí muestra que puede soportar una gran cantidad de consultas sin bloqueos y sin afectar de manera importante al rendimiento.

```bash
# Arranca primero el stack y después:
./benchmarks/run-cache-baseline.sh
```

## Limitaciones conocidas

- **Bloqueos y captcha de Kayak**: si el proveedor devuelve una página bloqueada o sin resultados utilizables, la API responde `502` y registra el WARN estructurado.
- **`flightNumber` siempre `null`**: las tarjetas de resultados no exponen el número de vuelo de forma fiable. `null` es válido en el schema y no indica un error.
- **Precio por tramo**: Aunque el proveedor brinda info del round-trip completo, no proporciona el detalle de precio individual por vuelo.
Cada tramo llevará el precio total del itinerario de ida y vuelta.
- **Rendimiento**: Aunque puede soportar alta concurrencia (más de 100 VUs) sin bloqueos, no se logra sostener un avg response time de < 80ms. No obstante un computador con mayor memoria y núcleos podría mejorar esto.
- **Fallo de proveedor**: Hoy se está devolviendo un error desde la API. Sin embargo se propone un posible abordaje externo para resolver esto en [Algunas decisiones de diseño](#algunas-decisiones-de-diseño).