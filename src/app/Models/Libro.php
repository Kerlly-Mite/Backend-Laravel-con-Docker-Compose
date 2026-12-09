<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Libro extends Model
{
    use BelongsToTenant;

    protected $fillable = ['titulo', 'autor', 'isbn', 'precio', 'stock'];

    protected function casts(): array
    {
        return ['precio' => 'decimal:2', 'stock' => 'integer'];
    }
}
