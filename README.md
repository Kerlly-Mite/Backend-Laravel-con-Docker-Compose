# LibroFlow — SaaS multitenant para librerías (Laravel + PostgreSQL)

Backend transaccional que procesa **pedidos y apartados** de varias librerías en una sola plataforma. Cada librería es un *tenant* con su catálogo, clientes y pedidos aislados.
Incluye pantallas web (Blade) y una **API RESTful** protegida con middlewares de tenant, autenticación y autorización.

## Estructura
```
libroflow-laravel/
├── .windsurfrules · .syncignore · .dockerignore
├── requerimientos.md        # checklist
├── docker-compose.yml       # app · worker (cola + scheduler) · db
├── docker/app/              # Dockerfile + entrypoint.sh
└── src/                     # proyecto Laravel (app/, database/, resources/, routes/, tests/)
```

## Ejecutar
```bash
docker compose up --build
```
La primera vez tarda unos minutos (descarga imágenes e instala dependencias con Composer). Está lista cuando el log de `libroflow-lv-app` muestra `Server running on [http://0.0.0.0:8000]`.

- **Sistema web:** http://cervantes.localhost:8001 (o `borges.localhost:8001`). En http://localhost:8001 eliges la librería.

> **Puerto:** por defecto la app usa el **8000**. Si está ocupado, crea un archivo `.env` junto al `docker-compose.yml` con `APP_PORT=8001` (o el puerto que quieras) y vuelve a ejecutar `docker compose up`. En esta guía se usa el 8001.
- Cuentas de prueba (clave `password`): `admin@cervantes.test`, `cliente@cervantes.test`, `admin@borges.test`, `cliente@borges.test`.
- Comandos útiles: `docker compose logs -f worker` (correos y tarea programada), `docker compose exec app php artisan test`, `docker compose down -v` (borra la base y empieza de cero).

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
| Tarea programada | `Console/Commands/ExpirarPedidos` + `routes/console.php` |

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
TOKEN=$(curl -s -X POST http://localhost:8001/api/auth/login -H "X-Tenant: cervantes" \
  -H "Content-Type: application/json" -d '{"email":"cliente@cervantes.test","password":"password"}' | sed 's/.*"token":"\([^"]*\)".*/\1/')

curl -X POST http://localhost:8001/api/pedidos -H "X-Tenant: cervantes" -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" -d '{"items":[{"libro_id":1,"cantidad":2}]}'
```

## Latencia
Eager loading, notificaciones por cola, expiración programada, opcache, 4 workers, `vendor` en volumen de Docker, cabecera `X-Process-Time-ms` y log de consultas lentas.

## Pruebas
```bash
docker compose exec app php artisan test
```
30 pruebas automáticas (API, pagos, auditoría, pantallas, máquina de estados y datos de ejemplo). Usan SQLite en memoria, así que no borran los datos de Docker.

## Postman
Importa `postman/LibroFlow.postman_collection.json` y usa **Run collection**: son 42 peticiones con 67 comprobaciones automáticas
(middlewares, catálogo, flujo completo con pago, cancelación, aislamiento entre librerías, auditoría, logout y límite de intentos).
Si tu app usa el puerto 8000, cambia la variable `base_url` de la colección.

## Subir a GitHub
```bash
git init && git add . && git commit -m "LibroFlow: SaaS multitenant de pedidos y apartados (Laravel)"
git branch -M main
git remote add origin https://github.com/TU_USUARIO/libroflow-laravel.git
git push -u origin main
```
El `.gitignore` de `src/` ya evita subir `.env` y `vendor/`.
