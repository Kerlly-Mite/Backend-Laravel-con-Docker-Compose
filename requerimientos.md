# Checklist de requerimientos — LibroFlow (Laravel)

> Marcar `[x]` al completar cada ítem. Todos los comandos corren dentro de Docker.
> Leyenda: `[x]` hecho en el código · `[ ]` falta comprobarlo en tu equipo.

## 1. Infraestructura Docker
- [x] `docker-compose.yml` con `app` (Laravel), `worker` (cola + scheduler) y `db` (PostgreSQL 16)
- [x] `docker/app/Dockerfile` (PHP 8.4, `pdo_pgsql`, opcache) y `entrypoint.sh` (composer install, clave, migraciones y datos de ejemplo)
- [x] Healthcheck en `db` y `depends_on: service_healthy`
- [x] `.windsurfrules`, `.syncignore` y `.dockerignore`
- [ ] Probar `docker compose up --build` y abrir `http://cervantes.localhost:8000`

## 2. Arquitectura (T1 · MVC y entorno ágil)
- [x] Patrón MVC de Laravel: Modelos (Eloquent), Vistas (Blade) y Controladores (`Web` y `Api`)
- [x] Capa de servicios (`PedidoService`) para sacar la lógica compleja del controlador
- [x] API desacoplada: JSON en `/api/*` con Resources y las pantallas Blade consumen los mismos servicios

## 3. Modelado y migraciones (T2)
- [x] Entidades: `Tenant`, `User`, `Libro`, `Pedido`, `PedidoItem` (1:N), `PedidoEvento`, `ApiToken`
- [x] Claves primarias y foráneas con integridad referencial en PostgreSQL
- [x] Tipado estricto: `decimal(10,2)` para dinero, `unsignedInteger` para stock, enum para el estado
- [x] Migraciones versionadas (`database/migrations`) y seeder idempotente
- [x] Índices: `(tenant_id, estado)`, `(estado, vence_en)`, `(tenant_id, titulo)`

## 4. Multitenant y middlewares (T3)
- [x] Una BD con aislamiento por `tenant_id` y scope global `BelongsToTenant`
- [x] **Middleware de tenant** `ResolveTenant` (subdominio o `X-Tenant`) + `EnsureTenant`
- [x] **Middleware de autenticación** `AuthenticateApiToken`: extrae el Bearer, valida el hash, comprueba el tenant e inyecta el usuario
- [x] **Middleware de autorización** `EnsureRole` (`rol:admin`) → 403
- [x] Middleware global `MeasureLatency` (cabecera `X-Process-Time-ms`)
- [x] Token de una librería usado en otra → 403

## 5. Caso práctico (T4) — flujo transaccional
- [x] Estados: Pendiente → Pagado → Procesando → Enviado → Entregado, y Cancelado (rollback de stock)
- [x] `POST /api/pedidos` (201) · `GET /api/pedidos` · `GET /api/pedidos/{id}` · `PUT /api/pedidos/{id}/estado` (idempotente)
- [x] Validación de inventario con `SELECT ... FOR UPDATE` ordenado (sin sobreventa) dentro de `DB::transaction`
- [x] Pago simulado: el paso a *Pagado* registra `pagado_en` (no hay pasarela real)
- [x] Historial de cambios (`pedido_eventos`)
- [x] **Job en cola** `NotificarCambioPedido` + `Mailable` (correo al log, con reintentos)
- [x] **Scheduler** `pedidos:expirar` cada minuto: cancela apartados vencidos y devuelve el stock
- [x] Service Container: `TenantManager` singleton y `PedidoService` inyectado en los controladores

## 6. Sistema web (pantallas)
- [x] Portada para elegir librería, login y registro de clientes
- [x] Panel con indicadores, catálogo (admin agrega/edita; cliente aparta), pedidos (tablero del admin, historial del cliente) y detalle con línea de tiempo
- [x] Menú hamburguesa (cajón que se esconde), diseño en colores claros y responsive (teléfono y tablet)
- [x] Logo e ícono del sitio en SVG (no emoji)
- [ ] Probar todas las pantallas en el navegador (incluido el celular)

## 7. Latencia
- [x] Eager loading (`with`) para evitar consultas N+1
- [x] Notificaciones fuera de la petición (cola) y expiración en segundo plano
- [x] Opcache y 4 workers del servidor (`PHP_CLI_SERVER_WORKERS`)
- [x] Registro de consultas lentas (≥ 200 ms) en el log
- [x] `vendor` en un volumen de Docker (evita la lentitud del bind mount en Windows)

## 8. Pruebas
- [x] Unitarias de la máquina de estados (`tests/Unit/EstadoPedidoTest.php`)
- [x] De API y de pantallas (`tests/Feature/PedidoApiTest.php`, `WebTest.php`)
- [ ] Ejecutar `docker compose exec app php artisan test`

## 9. Entrega
- [ ] Repositorio en GitHub con el código subido
