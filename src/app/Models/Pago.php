<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pago extends Model
{
    use BelongsToTenant;

    protected $fillable = ['pedido_id', 'user_id', 'monto', 'metodo', 'estado', 'referencia', 'tarjeta', 'mensaje'];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2'];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function aprobado(): bool
    {
        return $this->estado === 'aprobado';
    }
}
