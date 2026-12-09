<?php

return [
    // Horas que se reserva el stock de un pedido pendiente (apartado) antes de expirar.
    'apartado_horas' => (float) env('LIBROFLOW_APARTADO_HORAS', 48),
    // Las consultas más lentas que esto (ms) se registran en el log (control de latencia).
    'consulta_lenta_ms' => (int) env('LIBROFLOW_CONSULTA_LENTA_MS', 200),
];
