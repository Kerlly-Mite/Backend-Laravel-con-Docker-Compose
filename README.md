# LibroFlow — SaaS multitenant para librerías (Laravel + PostgreSQL)

Backend transaccional que procesa **pedidos y apartados** de varias librerías en una sola plataforma. Cada librería es un *tenant* con su catálogo, clientes y pedidos aislados.
Incluye pantallas web (Blade) y una **API RESTful** protegida con middlewares de tenant, autenticación y autorización.

## Estructura
```
Sistema-de-pedidos/
├── compose.yaml             # ORQUESTACIÓN ENDURECIDA: api · worker · scheduler · db · redis
├── compose.dev.yaml         # (opcional) perfil de desarrollo con bind mount / hot-reload
├── .env.example             # plantilla de variables SIN secretos reales (el .env NO se sube)
├── .dockerignore            # excluye .git, .env, vendor, tests, logs, evidencias…
├── docker/app/
│   ├── Dockerfile           # multi-stage: builder → base → (dev) → runtime, usuario appuser
│   └── entrypoint.sh        # APP_KEY, caches de producción y migraciones (solo en api)
├── requerimientos.md        # checklist
└── src/                     # proyecto Laravel (app/, database/, resources/, routes/, tests/)
```

## Arquitectura de red y puertos (Docker Compose)
```
                      Máquina anfitriona (host)
   Navegador / Postman / curl
            │  http://localhost:${APP_PORT}  (8000 por defecto)
            ▼   ÚNICO puerto publicado  (ports: "8000:8000")
┌────────────────────────── red privada libroflow-net (driver: bridge) ──────────────────────────┐
│                                                                                                 │
│   ┌──────────────┐  DNS "db"     ┌───────────────────┐        ┌───────────────────────────┐     │
│   │ api (Laravel)│──────────────►│ db  PostgreSQL 16 │◄───────│ worker  queue:work redis  │     │
│   │ appuser:8000 │               │ expose 5432       │        │ appuser (sin puertos)     │     │
│   │ healthy: /up │──────┐        │ vol libroflow-pgdata       └─────────────┬─────────────┘     │
│   └──────────────┘      │        └───────────────────┘                      │                   │
│                         │ DNS "redis" ┌────────────────────┐               │                   │
│                         └────────────►│ redis 7 (colas+cache)◄──────────────┘                   │
│   ┌───────────────────────────┐       │ expose 6379 · clave │                                   │
│   │ scheduler  schedule:work  │──────►│ vol libroflow-redisdata                                 │
│   └───────────────────────────┘       └────────────────────┘                                   │
└─────────────────────────────────────────────────────────────────────────────────────────────────┘
   ✗ localhost:5432 y localhost:6379 NO son accesibles desde el host (sin ports:)
```

| Servicio | Imagen | Puerto en el host | Usuario | Healthcheck | Reinicio |
|---|---|---|---|---|---|
| `api` | `libroflow-api:1.0` (multi-stage) | **8000** (único) | `appuser` | `GET /up` | `unless-stopped` |
| `worker` | `libroflow-api:1.0` | — | `appuser` | — | `unless-stopped` |
| `scheduler` | `libroflow-api:1.0` | — | `appuser` | — | `unless-stopped` |
| `db` | `postgres:16-alpine` | — (`expose: 5432`) | postgres | `pg_isready` | `unless-stopped` |
| `redis` | `redis:7-alpine` | — (`expose: 6379`) | redis | `redis-cli ping` | `unless-stopped` |

Orden de arranque: `db` y `redis` **healthy** → `api` (migraciones + seeder) **healthy** → `worker` y `scheduler`.

## Despliegue en una máquina limpia
Requisitos: Docker Desktop / Docker Engine 24+ con Docker Compose v2.

```bash
git clone https://github.com/Kerlly-Mite/Backend-Laravel-con-Docker-Compose.git
cd Backend-Laravel-con-Docker-Compose
cp .env.example .env            # Windows PowerShell:  Copy-Item .env.example .env
docker compose up -d --build
docker compose ps               # esperar a que api, db y redis digan (healthy)
```
- No hay que editar código. `APP_KEY` puede quedar vacía: el contenedor `api` genera una clave segura la primera vez y la guarda en el volumen `libroflow-storage`.
- Si el puerto 8000 está ocupado, cambia `APP_PORT` en `.env` (por ejemplo `APP_PORT=8001`).
- **Sistema web:** http://cervantes.localhost:8000 (o `borges.localhost:8000`). En http://localhost:8000 eliges la librería.
- **Salud de la API:** http://localhost:8000/up y http://localhost:8000/api/health (comprueba PostgreSQL y Redis por nombre de servicio).
- Cuentas de prueba (clave `password`): `admin@cervantes.test`, `cliente@cervantes.test`, `admin@borges.test`, `cliente@borges.test`.

### Comandos de diagnóstico en vivo
```bash
docker compose ps                                   # estado (healthy) y puertos
docker compose logs -f api worker                   # arranque y jobs de la cola
docker compose stats                                # consumo de CPU / memoria
docker compose exec -it api whoami                  # -> appuser
docker compose exec -it api id                      # -> uid=1000(appuser) gid=1000(appgroup)
docker compose exec -it worker id
docker compose exec -it api php artisan migrate:status
docker image ls libroflow-api                       # tamaño de la imagen final
```

### Prueba de cierre de puertos (desde el host)
```bash
# Linux / macOS / Git Bash
nc -zv localhost 5432 ; nc -zv localhost 6379       # -> Connection refused
ss -tlnp | grep -E ':5432|:6379'                    # -> sin resultados
# Windows PowerShell
Test-NetConnection localhost -Port 5432             # -> TcpTestSucceeded : False
Test-NetConnection localhost -Port 6379             # -> TcpTestSucceeded : False
# Comunicación interna por DNS (sí funciona)
docker compose exec api php -r "var_dump(gethostbyname('db'), gethostbyname('redis'));"
curl http://localhost:8000/api/health               # -> {"status":"ok","checks":{"database":"up","redis":"up"}}
```

### Prueba de reinicio automático (resiliencia)
Se simula la caída del proceso principal **dentro** del contenedor (como un fallo real):
```bash
docker compose exec worker kill 1                          # el proceso queue:work termina
docker compose ps                                          # worker vuelve a "Up X seconds" solo
docker inspect -f "{{.RestartCount}}" libroflow-worker     # -> 1 (Docker lo reinició)
```
> `docker kill` y `docker compose kill/stop` cuentan como **parada manual**, y Docker no aplica
> `restart: unless-stopped` a una parada manual. Si lo usaste, vuelve a levantarlo con `docker compose up -d`.

### Persistencia (volúmenes nombrados)
```bash
docker compose down               # elimina contenedores y red, CONSERVA los volúmenes
docker compose up -d
# los pedidos creados siguen ahí.  `docker compose down -v` sí borra todo (empezar de cero).
docker volume ls | grep libroflow
```

### Perfil de desarrollo (opcional)
El despliegue endurecido no usa bind mounts. Solo para programar en local con hot-reload:
`docker compose -f compose.yaml -f compose.dev.yaml up -d --build`

## Arquitectura (mapa de las diapositivas)
| Concepto | Dónde está |
|---|---|
| MVC / API desacoplada (T1, T4) | `Http/Controllers/{Web,Api}`, `Models`, `resources/views`, `Http/Resources` |
| Modelado, FK, tipado y migraciones (T2) | `database/migrations`, `app/Models` |
| ORM Eloquent y *eager loading* (T2, T4) | `with(['cliente','items.libro'])` en los controladores |
| Multitenancy por `tenant_id` (T3) | `Concerns/BelongsToTenant` (scope global), `Tenancy/TenantManager` |
| Middleware de tenant (T3, T4) | `ResolveTenant`, `EnsureTenant` |
| Middleware de autenticación con token (T3, T4) | `AuthenticateApiToken` |
| Autorización por rol / 401 · 403 (T3, T4) | `EnsureRole` (`rol:admin`) |
| Máquina de estados (T4) | `Enums/EstadoPedido` + `Services/PedidoService` |
| Transacción atómica y concurrencia (T4) | `DB::transaction` + `lockForUpdate()` |
| Service Container / inyección de dependencias (T3, T4) | `AppServiceProvider` (singleton `TenantManager`), `PedidoService` en constructores |
| Jobs y colas (T4) | `Jobs/NotificarCambioPedido`, `Mail/PedidoActualizado` |
| Pasarela de pagos (contrato + simulada) | `Contracts/PasarelaPago`, `Services/Pagos/PasarelaSimulada`, tabla `pagos` |
| Auditoría (bitácora) | `Services/Auditor`, modelo `Auditoria`, pantalla `/auditoria` y `GET /api/auditoria` |
| Límite de intentos (fuerza bruta) | `RateLimiter` `login` (5/min) y `api` (120/min) en `AppServiceProvider` |
| Tarea programada | `Console/Commands/ExpirarPedidos` + `routes/console.php` (contenedor `scheduler`) |
| Contenerización endurecida (U4) | `docker/app/Dockerfile` multi-stage sin root, `compose.yaml` con red bridge, volúmenes, healthchecks y `env_file` |
| Colas y caché en Redis (U4) | `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, contenedor `worker` |

### Flujo de una petición a la API
1. `POST /api/pedidos` con JSON → 2. `ResolveTenant` (subdominio o `X-Tenant`) → 3. `AuthenticateApiToken` valida el token y que pertenezca al tenant → 4. `PedidoService` abre la transacción y bloquea los libros → 5. Eloquent inserta el pedido y descuenta el stock → 6. *commit* y respuesta **201**; la notificación sale por la cola.

## Estados del pedido
```
Pendiente ─► Pagado ─► Procesando ─► Enviado ─► Entregado
    │          │           │
    └──────────┴───────────┴──► Cancelado  (devuelve el stock)
```
*Pendiente* es el apartado: reserva el stock durante 48 horas (`LIBROFLOW_APARTADO_HORAS`). Si no se paga, el scheduler lo cancela solo.
El cliente solo paga o cancela lo suyo; el resto de pasos es del administrador.

## Pagos
- El cliente paga con tarjeta: `POST /api/pedidos/{id}/pago` con `{"token_tarjeta": "tok_visa"}` (en la web, botón **Pagar** del pedido).
- La pasarela es **simulada** (no cobra dinero real) y está detrás de la interfaz `PasarelaPago`; para un proveedor real solo se cambia el binding.
- Tarjetas de prueba: `tok_visa` y `tok_mastercard` se aprueban; `tok_rechazada` y `tok_sin_fondos` se rechazan con **402**.
- Cada intento (aprobado o rechazado) queda en la tabla `pagos`. Pagar dos veces no cobra dos veces (bloqueo del pedido + idempotencia).
- El administrador puede registrar un pago en caja (`PUT .../estado` con `pagado`). Si se cancela un pedido ya pagado, el pago se marca como reembolsado.

## Auditoría
La tabla `auditorias` guarda **quién** hizo **qué**, sobre **qué registro**, con **qué datos** (por ejemplo, precio anterior y nuevo) desde **qué IP** y **cuándo**:
inicios de sesión (correctos y fallidos), cierres de sesión, registros de clientes, libros creados y editados, pedidos creados, cambios de estado y pagos (aprobados, rechazados y reembolsados).
El administrador la consulta en **Auditoría** (menú) o en `GET /api/auditoria?accion=pago`. Cada librería ve solo la suya.

## API REST
Tenant: subdominio o cabecera `X-Tenant`. Rutas protegidas: `Authorization: Bearer <token>`.

| Método | Ruta | Quién |
|---|---|---|
| POST | `/api/auth/login` · `/api/auth/logout` · GET `/api/auth/yo` | público / autenticado |
| GET | `/api/libros?q=` | autenticado |
| POST · PUT | `/api/libros` · `/api/libros/{id}` | admin |
| POST | `/api/pedidos` → **201** | autenticado |
| GET | `/api/pedidos` · `/api/pedidos/{id}` | cliente (suyos) / admin (todos) |
| PUT | `/api/pedidos/{id}/estado` | según el estado (idempotente) |
| POST | `/api/pedidos/{id}/pago` | dueño del pedido (o admin) · **402** si se rechaza |
| GET · POST | `/api/resumen` · `/api/pedidos/expirar` | admin |
| GET | `/api/auditoria?accion=&entidad=&entidad_id=` | admin |

Errores: **400** sin librería · **401** sin token o token inválido · **402** pago rechazado · **403** sin permiso u otra librería · **404** no existe (o es de otro) · **409** regla de negocio (stock, transición) · **422** validación · **429** demasiados intentos.

Ejemplo:
```bash
TOKEN=$(curl -s -X POST http://localhost:8000/api/auth/login -H "X-Tenant: cervantes" \
  -H "Content-Type: application/json" -d '{"email":"cliente@cervantes.test","password":"password"}' | sed 's/.*"token":"\([^"]*\)".*/\1/')

curl -X POST http://localhost:8000/api/pedidos -H "X-Tenant: cervantes" -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" -d '{"items":[{"libro_id":1,"cantidad":2}]}'
```

## Latencia
Eager loading, notificaciones por cola en Redis, caché en Redis, expiración programada, opcache (sin revalidar en producción), 4 workers, caches de configuración/rutas/vistas (`php artisan optimize`), cabecera `X-Process-Time-ms` y log de consultas lentas.

## Pruebas
La imagen de producción no incluye dependencias de desarrollo ni la carpeta `tests/`, así que las pruebas se ejecutan con el perfil de desarrollo:
```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose exec api php artisan test
```
30 pruebas automáticas (API, pagos, auditoría, pantallas, máquina de estados y datos de ejemplo). Usan SQLite en memoria, así que no borran los datos de Docker.

## Postman
Importa `postman/LibroFlow.postman_collection.json` y usa **Run collection**: son 42 peticiones con 67 comprobaciones automáticas
(middlewares, catálogo, flujo completo con pago, cancelación, aislamiento entre librerías, auditoría, logout y límite de intentos).
La colección usa el puerto 8001 en `base_url`; con el despliegue por defecto cámbiala a `http://localhost:8000`.

## Subir a GitHub
```bash
git init && git add . && git commit -m "LibroFlow: SaaS multitenant de pedidos y apartados (Laravel)"
git branch -M main
git remote add origin https://github.com/TU_USUARIO/libroflow-laravel.git
git push -u origin main
```
Los `.gitignore` evitan subir `.env` y `vendor/`; solo se versiona `.env.example`.
