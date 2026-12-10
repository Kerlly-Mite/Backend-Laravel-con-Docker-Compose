<?php

namespace App\Contracts;

use App\Services\Pagos\ResultadoPago;

/**
 * Contrato de la pasarela de pagos. El sistema depende de esta interfaz y no de un proveedor concreto:
 * para usar un proveedor real (Stripe, PayPhone, Kushki...) basta con otra clase que la implemente
 * y cambiar el binding en AppServiceProvider.
 */
interface PasarelaPago
{
    /** Cobra el monto usando el token de tarjeta que entrega el formulario de pago del proveedor. */
    public function cobrar(float $monto, string $tokenTarjeta, string $descripcion): ResultadoPago;
}
