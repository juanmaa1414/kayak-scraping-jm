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
- **Por qué Redis**: Aunque involucre una pieza más, y exista un costo mínimo en latencia de red, me parece una opción más valiosa para cuando se desee escalar horizontalmente y al mismo tiempo mantener consistencia global entre instancias del servicio.
Adicional a eso le configuré max memory, modo de almacenamiento RDB (in-memory pero con copia), y volume de Composer para que no pierda los datos ante un down / recreate.
* **Por qué Octane**: Teniendo la opción de usarlo en un greenfield project, es algo interesante de valorar porque entrega mejoras en tiempo y throughput. Además se beneficia también de tener activo OPCache. Pasaría de un habitual ~200ms a unos conseguibles 15-70ms, y esto en una API que paga latencia por cold requests aporta mucho.
- **Qué pasa cuando falla provider**: Decidí devolver un error. Esto es porque, si bien la solución se beneficiaría de un control de ScrapingBee, tener este control dentro del mismo endpoint/lógica sería engorroso, o bien requeriría penalizar algunas requests en una ventana de tiempo solo con tal de chequear si opera OK. O tendría que ofrecer datos riesgosamente stale/viejos. Con ello en mente, pensaría en una feature externa de chekings constantes fuera de la API. Sin embargo, para que esto no pase desapercibido, agregué logging estructurado y un fallo tipificado para error en provider -se puede chequear en Laravel Telescope-.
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

Correr los tests:

```bash
docker compose exec app ./vendor/bin/pest
# o:
docker compose exec app php artisan test
```

Correr el benchmark (intenta medir si llega a <80ms para 100 VUs concurrentes). En mi laptop no llega a rendir así, pero queda muy cerca y seguramente en un server sí lo haga.

```bash
# Arranca primero el stack y después:
./benchmarks/run-cache-baseline.sh
```

### Resultados del benchmark (host compartido)

El número de referencia es **p95 < 80 ms** para cache hits. En el host
compartido donde desarrollé (8 cores compartidos con load 8–10) no se
alcanza, y lo dejo documentado en vez de bajar la vara:

| Escenario | p95 |
|---|---|
| Cache hits, Telescope off, 100 VUs | 116–159 ms (mejor corrida: 116,58 ms; final: 135,88 ms) |
| `/health` al mismo tiempo (control) | 72–90 ms |
| Cache hits, Telescope on (antes de WAL / menos watchers) | ~2,8 s |
| Cache hits, Telescope on (después) | ~334 ms |

Conclusión: en este host el techo lo pone la máquina (el control de
`/health` sufre lo mismo, así que no es la lógica de caché de la API). El
script deja Telescope off durante la medición y lo restaura solo. El
objetivo sigue siendo 80 ms y se espera cumplirlo en un host multi-core
dedicado e idle.

## Limitaciones conocidas

- **El markup de Kayak cambia sin aviso**: el parser está aislado detrás de
  un seam propio y cubierto por fixtures, así que una degradación aparece
  como un `502` limpio + WARN tipificado en vez de JSON corrupto.
- **Free tier de ScrapingBee**: créditos y rate limit acotados; la caché de
  1 hora y los probes almacenados (`php artisan scrape:probe`) mantienen el
  consumo a raya durante el desarrollo.
- **Latencia de render por request**: ScrapingBee renderiza JS en cada
  scrape (espera configurada de ~8 s), así que una búsqueda fría tarda
  varios segundos; el benchmark mide cache hits, no scrapes.
