<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Registro de la bitácora de auditoría (solo se crea, nunca se edita). */
class Auditoria extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['tenant_id', 'user_id', 'accion', 'entidad', 'entidad_id', 'detalle', 'ip'];

    protected function casts(): array
    {
        return ['detalle' => 'array', 'created_at' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Texto legible de la acción para las pantallas. */
    public function descripcion(): string
    {
        return [
            'login.ok' => 'Inició sesión',
            'login.fallido' => 'Intento de inicio de sesión fallido',
            'logout' => 'Cerró sesión',
            'usuario.registrado' => 'Se registró como cliente',
            'libro.creado' => 'Agregó un libro',
            'libro.actualizado' => 'Editó un libro',
            'pedido.creado' => 'Creó un pedido (apartado)',
            'pedido.estado' => 'Cambió el estado de un pedido',
            'pago.aprobado' => 'Pago aprobado',
            'pago.rechazado' => 'Pago rechazado',
            'pago.reembolsado' => 'Pago reembolsado',
        ][$this->accion] ?? $this->accion;
    }
}
