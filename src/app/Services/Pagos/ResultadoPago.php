<?php

namespace App\Services\Pagos;

final class ResultadoPago
{
    public function __construct(
        public readonly bool $aprobado,
        public readonly ?string $referencia,
        public readonly ?string $tarjeta,
        public readonly string $mensaje,
    ) {
    }
}
