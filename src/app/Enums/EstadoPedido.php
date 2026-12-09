<?php

namespace App\Enums;

/**
 * Máquina de estados del pedido (ver docs: Pendiente → Pagado → Procesando → Enviado → Entregado).
 * Cancelado es una anulación controlada (rollback de stock) disponible antes del envío.
 */
enum EstadoPedido: string
{
    case Pendiente = 'pendiente';
    case Pagado = 'pagado';
    case Procesando = 'procesando';
    case Enviado = 'enviado';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';

    /** @return array<int, self> */
    public function siguientes(): array
    {
        return match ($this) {
            self::Pendiente => [self::Pagado, self::Cancelado],
            self::Pagado => [self::Procesando, self::Cancelado],
            self::Procesando => [self::Enviado, self::Cancelado],
            self::Enviado => [self::Entregado],
            self::Entregado, self::Cancelado => [],
        };
    }

    public function puedePasarA(self $nuevo): bool
    {
        return in_array($nuevo, $this->siguientes(), true);
    }

    /** Cancelar devuelve el stock reservado. */
    public function liberaStock(): bool
    {
        return $this === self::Cancelado;
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Pagado => 'Pagado',
            self::Procesando => 'Procesando',
            self::Enviado => 'Enviado',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
        };
    }

    /** Siguiente paso "natural" que ejecuta el administrador en el tablero. */
    public function accionAdmin(): ?array
    {
        return match ($this) {
            self::Pendiente => [self::Pagado, 'Registrar pago'],
            self::Pagado => [self::Procesando, 'Empezar a procesar'],
            self::Procesando => [self::Enviado, 'Marcar enviado'],
            self::Enviado => [self::Entregado, 'Marcar entregado'],
            default => null,
        };
    }

    /** @return array<int, string> */
    public static function valores(): array
    {
        return array_map(fn (self $e) => $e->value, self::cases());
    }
}
