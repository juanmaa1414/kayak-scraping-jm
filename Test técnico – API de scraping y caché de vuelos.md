# **Test técnico – API de scraping y caché de vuelos (Kayak)** 

## **Objetivo** 

Desarrollar una **API REST** que: 

1. **Scrapee** la página de resultados de vuelos de Kayak: 

https://www.kayak.com/flights/AGP-MAD/2026-01-12/2026-01-15?ucs=n8pldp&sort=bestflight_a 

2. Use **un proxy de scraping de mercado** (por ejemplo, ScrapingBee o Bright Data) – se puede usar una cuenta gratuita. 

3. **Cachee** la respuesta durante **1 hora** para evitar llamar a Kayak en cada request. 

4. Devuelva un **JSON normalizado** con la estructura indicada más abajo. 

Puedes usar el lenguaje y framework que prefieras (ej: **Node.js/Express, Python/FastAPI, PHP/Laravel** , etc.). 

## **Requisitos funcionales** 

### **1. Endpoint principal** 

- Ruta sugerida: GET /api/flights 

- Parámetros obligatorios (por query string o path params, como prefieras): 

   - origin (ej: AGP ) 

   - destination (ej: MAD ) 

   - departure_date (formato YYYY-MM-DD , ej: 2026-01-12 ) 

   - return_date (formato YYYY-MM-DD , ej: 2026-01-15 ) 

Para este ejercicio **puedes asumir** que siempre se usarán estos valores: 

origin = AGP destination = MAD departure_date = 2026-01-12 return_date = 2026-01-15 

### **2. Scraping usando proxy** 

- La API **no debe llamar directamente** a Kayak, sino a través de un proveedor tipo: 

   - ScrapingBee 

   - Bright Data 

      - (o similar, pero justifica la elección si usas otro). 

- Debes: 

   - Configurar el proxy usando variables de entorno (ej: SCRAPINGBEE_API_KEY ). 

   - Manejar errores básicos del proxy (time-out, error 4xx/5xx). 

### **3. Parsing de la respuesta** 

- Del HTML que devuelve Kayak, extrae una **lista de vuelos** y normaliza la data al siguiente formato: 

### **Esquema de respuesta:** 

JSON { "flights": [ { "price": 71, "currency": "USD", "origin": { "code": "AGP", 

"city": "Málaga" }, "destination": { "code": "MAD", "city": "Madrid" }, "departure": "2026-01-12T05:00:00", "arrival": "2026-01-12T06:15:00", "durationInMinutes": 75, "stopCount": 0, "flightNumber": null, "marketingCarrier": { "code": "AE", "name": "Air Europa" }, "operatingCarrier": { "code": "AE", "name": "Air Europa" } }, { "price": 75, "currency": "USD", "origin": { "code": "MAD", "city": "Madrid" }, "destination": { "code": "AGP", "city": "Málaga" }, "departure": "2026-01-12T06:35:00", "arrival": "2026-01-12T07:45:00", "durationInMinutes": 70, "stopCount": 0, "flightNumber": null, 

"marketingCarrier": { "code": "AE", "name": "Air Europa" }, "operatingCarrier": { "code": "AE", "name": "Air Europa" } }, { "price": 81, "currency": "USD", "origin": { "code": "AGP", "city": "Málaga" }, "destination": { "code": "MAD", "city": "Madrid" }, "departure": "2026-01-12T10:35:00", "arrival": "2026-01-12T11:45:00", "durationInMinutes": 70, "stopCount": 0, "flightNumber": null, "marketingCarrier": { "code": "AE", "name": "Air Europa" }, "operatingCarrier": { "code": "AE", "name": "Air Europa" } } ] } 

- No hace falta que los datos sean **exactos** a los de Kayak en tiempo real, pero: 

   - Debe respetarse la **estructura del JSON** . 

   - Deben ser datos coherentes (precios numéricos, horarios en ISO 8601, etc.). 

- Si por limitaciones del proxy / bloqueo no puedes obtener todos los campos, documenta claramente qué campos dejas en null o cómo los estimas. 

## **Requisitos de caché** 

- La API debe **cachear la respuesta** para un conjunto de parámetros ( origin , destination , departure_date , return_date ) durante **1 hora** . 

- Durante esa hora: 

   - Nuevas llamadas al endpoint con los mismos parámetros deben devolver el **JSON cacheado** . 

   - No debe llamarse de nuevo a Kayak/proxy. 

- Pasada la hora: 

   - La siguiente petición debe: 

      - hacer un nuevo scrape, 

      - actualizar la caché, 

      - y devolver la nueva respuesta. 

Puedes usar: 

- Caché en memoria (ej: cache local de framework), 

- o algo tipo Redis / base de datos simple. 

Lo importante es que expliques **qué elegiste y por qué** . 

## **Otros requisitos técnicos** 

### 1. **Configuración por entorno** 

- No hardcodear claves de API ni URLs de proxy. 

- Usar variables de entorno, por ejemplo: 

   - SCRAPING_PROVIDER ( scrapingbee / brightdata ) 

   - SCRAPINGBEE_API_KEY o similar. 

### 2. **Manejo de errores** 

- Si el proxy o Kayak devuelven error: 

   - Responder con un código HTTP apropiado ( 502 , 500 o el que consideres) y un JSON de error. 

- Si existe caché y el scrape falla: 

   - Puedes optar por devolver: 

      - la caché aunque esté algo “vieja”, 

      - o un error. 

   - Indica en el README cuál es tu decisión y por qué. 

### 3. **Endpoint de salud (opcional pero recomendado)** 

- Ej: GET /health 

- Devuelve información mínima: 

   - status: "ok" 

   - timestamp actual 

   - edad del último scrape en segundos (si existe caché). 

## **Entregables** 

### 1. **Repositorio (Git)** con: 

- Código fuente. 

- Instrucciones de instalación y ejecución en un README.md : 

   - Cómo instalar dependencias. 

   - Cómo configurar variables de entorno. 

   - Cómo lanzar el servidor. 

   - Ejemplos de llamadas (curl/postman) al endpoint principal. 

### 2. **Explicación breve (en el README)** 

   - Qué proxy elegiste y por qué. 

   - Cómo implementaste el mecanismo de caché. 

   - Qué limitaciones conocidas tiene tu solución (bloqueos, rate limits, etc.). 

3. (Opcional) **Tests** 

   - Al menos 1–2 tests básicos (unit o integration) que: 

      - comprueben que se devuelve la estructura del JSON correcta. 

      - comprueben el comportamiento de la caché (dos llamadas seguidas → una sola llamada al scraper). 

## **Criterios de evaluación** 

- **Correctitud funcional** : la API responde con el JSON en el formato pedido y cachea correctamente. 

- **Calidad de código** : orden, legibilidad, buenas prácticas. 

- **Diseño de la solución** : 

   - Manejo del proxy. 

   - Manejo de errores y edge cases. 

   - Elección y diseño de la caché. 

- **Documentación** : que se pueda levantar el proyecto siguiendo sólo el README. 

