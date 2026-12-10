<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pedido extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'estado', 'total', 'vence_en', 'pagado_en'];

    protected function casts(): array
    {
        return [
            'estado' => EstadoPedido::class,
            'total' => 'decimal:2',
            'vence_en' => 'datetime',
            'pagado_en' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PedidoItem::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class)->orderBy('id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(PedidoEvento::class)->orderBy('id');
    }

    /** Código legible: PED-000012 */
    protected function codigo(): Attribute
    {
        return Attribute::get(fn () => 'PED-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));
    }
}
