# Checklist de requerimientos — LibroFlow (Laravel)

> Marcar `[x]` al completar cada ítem. Todos los comandos corren dentro de Docker.
> Leyenda: `[x]` hecho en el código · `[ ]` falta comprobarlo en tu equipo.

## 1. Infraestructura Docker (U4 · endurecida)
- [x] `compose.yaml` con `api`, `worker` (cola Redis), `scheduler`, `db` (PostgreSQL 16) y `redis` (Redis 7)
- [x] Bloques `services`, `networks` (bridge `libroflow-net`), `volumes` (nombrados) y `env_file` (.env fuera de Git)
- [x] `.env.example` sin secretos reales; `.env` y `src/.env` ignorados por Git y por Docker
- [x] `docker/app/Dockerfile` multi-stage (builder → runtime), `composer --no-dev --optimize-autoloader`, usuario `appuser`
- [x] Sin bind mounts de código en el perfil endurecido (solo en `compose.dev.yaml`)
- [x] PostgreSQL y Redis sin `ports:` (solo `expose:`); único puerto publicado: la API
- [x] Healthchecks: `pg_isready`, `redis-cli ping`, `GET /up`; `depends_on` con `service_healthy`; `restart: unless-stopped`
- [x] `cap_drop: ALL` y `no-new-privileges` en los contenedores PHP
- [ ] Probar `docker compose up -d --build` y abrir `http://cervantes.localhost:8000`
- [ ] Validación cruzada en máquina ajena (revisor) y acta del compañero evaluado

## 2. Arquitectura (T1 · MVC y entorno ágil)
- [x] Patrón MVC de Laravel: Modelos (Eloquent), Vistas (Blade) y Controladores (`Web` y `Api`)
- [x] Capa de servicios (`PedidoService`) para sacar la lógica compleja del controlador
- [x] API desacoplada: JSON en `/api/*` con Resources y las pantallas Blade consumen los mismos servicios

## 3. Modelado y migraciones (T2)
- [x] Entidades: `Tenant`, `User`, `Libro`, `Pedido`, `PedidoItem` (1:N), `PedidoEvento`, `Pago`, `Auditoria`, `ApiToken`
- [x] Correo único por librería (`unique(tenant_id, email)`): la misma persona puede ser cliente de dos librerías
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
- [x] Límite de intentos: login 5 por minuto (→ 429) y API 120 por minuto (`throttle`)

## 5. Caso práctico (T4) — flujo transaccional
- [x] Estados: Pendiente → Pagado → Procesando → Enviado → Entregado, y Cancelado (rollback de stock)
- [x] `POST /api/pedidos` (201) · `GET /api/pedidos` · `GET /api/pedidos/{id}` · `PUT /api/pedidos/{id}/estado` (idempotente)
- [x] Validación de inventario con `SELECT ... FOR UPDATE` ordenado (sin sobreventa) dentro de `DB::transaction`
- [x] Pasarela de pagos desacoplada (`PasarelaPago`) con implementación simulada y tarjetas de prueba; rechazo → 402
- [x] Tabla `pagos` con cada intento; sin cobro doble; pago en caja del admin; reembolso al cancelar
- [x] Historial de cambios (`pedido_eventos`)
- [x] **Auditoría** general (`auditorias`): login, catálogo (antes/después), pedidos y pagos, con usuario, IP y fecha; pantalla y endpoint solo para admin
- [x] **Job en cola** `NotificarCambioPedido` + `Mailable` (correo al log, con reintentos)
- [x] **Scheduler** `pedidos:expirar` cada minuto: cancela apartados vencidos y devuelve el stock
- [x] Service Container: `TenantManager` singleton y `PedidoService` inyectado en los controladores

## 6. Sistema web (pantallas)
- [x] Portada para elegir librería, login y registro de clientes
- [x] Panel con indicadores, catálogo (admin agrega/edita; cliente aparta), pedidos (tablero del admin, historial del cliente) y detalle con línea de tiempo
- [x] Menú hamburguesa (cajón que se esconde), diseño en tonos celeste y verde agua ("tornasol") y responsive (teléfono y tablet)
- [x] Pantalla de pago con tarjetas de prueba y pantalla de auditoría con filtro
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
- [x] De pagos, auditoría, límite de intentos y correo por librería (`PagoAuditoriaTest.php`) y del seeder (`SeederTest.php`)
- [x] Colección de Postman con pruebas automáticas (`postman/LibroFlow.postman_collection.json`)
- [ ] Ejecutar `docker compose exec app php artisan test`

## 9. Entrega
- [ ] Repositorio en GitHub con el código subido
