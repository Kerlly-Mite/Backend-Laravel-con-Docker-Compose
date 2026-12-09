<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class Tenant extends Model
{
    protected $fillable = ['name', 'slug'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function libros(): HasMany
    {
        return $this->hasMany(Libro::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    /** URL absoluta del subdominio del tenant conservando esquema y puerto. */
    public function url(Request $request, string $path = ''): string
    {
        $port = $request->getPort();
        $defaultPort = $request->getScheme() === 'https' ? 443 : 80;

        return $request->getScheme().'://'.$this->slug.'.'.config('tenancy.dominio_base')
            .($port !== $defaultPort ? ':'.$port : '').$path;
    }
}
