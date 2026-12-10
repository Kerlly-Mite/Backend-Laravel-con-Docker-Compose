<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_los_datos_de_ejemplo_se_cargan_una_sola_vez(): void
    {
        $this->seed();
        $this->seed(); // Docker lo ejecuta en cada arranque: no debe duplicar nada

        $this->assertSame(6, Pedido::withoutGlobalScopes()->count());
        $this->assertSame(4, Pago::withoutGlobalScopes()->where('estado', 'aprobado')->count());
        $this->assertTrue(Auditoria::withoutGlobalScopes()->where('accion', 'pago.aprobado')->exists());
    }
}
