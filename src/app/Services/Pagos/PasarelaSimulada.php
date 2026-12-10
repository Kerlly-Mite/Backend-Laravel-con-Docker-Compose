<?php

namespace App\Services\Pagos;

use App\Contracts\PasarelaPago;
use Illuminate\Support\Str;

/**
 * Pasarela de pagos SIMULADA para desarrollo y pruebas (no cobra dinero real).
 * Tokens de prueba, como los "sandbox" de las pasarelas reales:
 *   tok_visa        → aprobado (Visa •••• 4242)
 *   tok_mastercard  → aprobado (Mastercard •••• 4444)
 *   tok_rechazada   → rechazado por el banco
 *   tok_sin_fondos  → rechazado por fondos insuficientes
 */
class PasarelaSimulada implements PasarelaPago
{
    private const TARJETAS = [
        'tok_visa' => [true, 'Visa •••• 4242', 'Pago aprobado.'],
        'tok_mastercard' => [true, 'Mastercard •••• 4444', 'Pago aprobado.'],
        'tok_rechazada' => [false, 'Visa •••• 0002', 'El banco rechazó la tarjeta.'],
        'tok_sin_fondos' => [false, 'Visa •••• 9995', 'Fondos insuficientes.'],
    ];

    public function cobrar(float $monto, string $tokenTarjeta, string $descripcion): ResultadoPago
    {
        [$aprobado, $tarjeta, $mensaje] = self::TARJETAS[$tokenTarjeta] ?? [false, null, 'Token de tarjeta no válido.'];

        return new ResultadoPago(
            aprobado: $aprobado && $monto > 0,
            referencia: $aprobado ? 'SIM-'.strtoupper(Str::random(10)) : null,
            tarjeta: $tarjeta,
            mensaje: $mensaje,
        );
    }

    /** @return array<string, string> token => etiqueta, para el formulario de prueba */
    public static function tarjetasDePrueba(): array
    {
        return array_map(fn ($t) => $t[1].($t[0] ? ' (se aprueba)' : ' (se rechaza)'), self::TARJETAS);
    }
}
