# AGENTS.md

Guía mínima para agentes de código que trabajan en este repositorio.

## De qué trata

API REST que sirve resultados de vuelos de Kayak para un par ruta/fechas:
scrapea la página de resultados a través de **ScrapingBee** (nunca llama a
Kayak directamente), normaliza el HTML a un JSON de esquema fijo y cachea la
respuesta 1 hora en **Redis**.

- **Stack**: Laravel 13 / PHP 8.5, Octane (FrankenPHP), Redis, Docker Compose
  (dos servicios: `app` y `redis`), Pest, Telescope (SQLite) y l5-swagger.
- **Endpoints**: `GET /api/flights` (los cuatro parámetros solo por query
  string; fechas hoy-o-futuras, si no `422`), `GET /health`, Swagger UI en
  `/api/documentation` y el OpenAPI JSON en `/docs`.
- **OpenSpec**: el flujo de cambios vive en `openspec/changes/`. Los
  artefactos (proposal/specs/design/tasks) van en inglés; el README va en
  español (decisión del dueño del proyecto).

## Cómo trabajar

Todo se corre dentro del contenedor (el PHP del host no llega a 8.5):

```bash
docker compose up -d --build                      # levanta app + redis
docker compose exec app ./vendor/bin/pest         # tests
docker compose exec app ./vendor/bin/pint         # estilo
docker compose restart app                        # tras cambiar código PHP (Octane guarda la app en memoria)
openspec validate "kayak-flights-scraping-api"    # valida el cambio activo
```

- Kayak falla con fechas pasadas: ejemplos, probes y tests usan fechas
  futuras.
- Para inspeccionar HTML del proveedor, leer los probes guardados en
  `storage/app/scraping-probes` (o crear uno con `php artisan scrape:probe`);
  nunca re-scrapear solo para "ver" la página (free tier limitado).
- Benchmark de cache hits: `./benchmarks/run-cache-baseline.sh` (80 ms de p95
  es objetivo de referencia en un host multi-core dedicado, no un gate).

## Convenciones de código

- `declare(strict_types=1)` obligatorio en todo PHP de la app; tipos en
  todas las propiedades, parámetros y retornos. Clases `final` (DTOs
  `readonly`).
- El controller es una shell fina: valida y delega en `FlightsService`, el
  único coordinador (caché → scrape → parseo → caché). Nada de lógica de
  coordinación en `FlightsController`.
- Kayak queda aislado detrás de dos seams: el contrato `ScrapingProvider`
  (adaptador ScrapingBee) y `KayakHtmlParser`. Ningún otro código toca
  upstream ni construye URLs de Kayak.
- Caché solo vía facade `Cache`, con clave
  `flights:{origin}:{destination}:{departure_date}:{return_date}` y TTL
  `CACHE_TTL_SECONDS`. Nunca servir respuestas stale/expired: vencida la
  entrada se re-scrapea y, si falla, se responde `502`.
- Fallos del proveedor → excepciones tipificadas (`App\Exceptions\Scraping\*`)
  → `ScrapingFailureRenderer` responde el JSON uniforme (502 proveedor /
  500 configuración de proyecto) y emite un único WARN final con código de
  evento (`SCRAPING_PROVIDER_FAILURE`, `flights.cache_hit`, …). La API key
  jamás se loguea.
- Reintentos solo con la política del HTTP client (`Http::retry` con
  predicado: 429/5xx/transporte/timeout); nada de loops de retry a mano.
- OpenAPI se documenta con atributos `OpenApi\Spec\*` sobre los controllers.

## Tests

- Pest; fixtures reales del proveedor en `tests/Fixtures/kayak/`.
- El HTTP saliente va siempre fakeado (`Http::fake`) — los tests nunca llaman
  a ScrapingBee. Ojo: `Http::fake()` **acumula** stubs, no los reemplaza;
  para cambiar comportamiento entre llamadas usar una sola fake con contador
  o `fakeSequence()`.
- Para simular expiración de caché: `CarbonImmutable::setTestNow()` (mueve
  también el reloj del store de caché). El entorno de tests usa
  `CACHE_STORE=array`.
