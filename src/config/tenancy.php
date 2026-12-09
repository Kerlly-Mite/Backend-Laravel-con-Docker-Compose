<?php

return [
    // Dominio base: {slug}.localhost => tenant "slug". En producción: el dominio real de la plataforma.
    'dominio_base' => env('TENANCY_DOMINIO_BASE', 'localhost'),
];
