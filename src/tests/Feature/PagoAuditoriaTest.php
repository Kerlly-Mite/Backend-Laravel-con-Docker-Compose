<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Libro;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Pasarela de pagos simulada, bitácora de auditoría, límite de intentos de login y correo por librería. */
class PagoAuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Tenant $otro;
    private int $libroId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Librería Test', 'slug' => 'test']);
        $this->otro = Tenant::create(['name' => 'Otra', 'slug' => 'otra']);
        User::create(['name' => 'Admin', 'email' => 'admin@test.test', 'password' => 'password', 'tenant_id' => $this->tenant->id, 'rol' => 'admin']);
        User::create(['name' => 'Cliente', 'email' => 'cliente@test.test', 'password' => 'password', 'tenant_id' => $this->tenant->id, 'rol' => 'cliente']);
        User::create(['name' => 'Cliente 2', 'email' => 'otro@test.test', 'password' => 'password', 'tenant_id' => $this->tenant->id, 'rol' => 'cliente']);
        User::create(['name' => 'Admin Otra', 'email' => 'admin@otra.test', 'password' => 'password', 'tenant_id' => $this->otro->id, 'rol' => 'admin']);

        $tenants = app(TenantManager::class);
        $tenants->setTenant($this->tenant);
        $this->libroId = Libro::create(['titulo' => 'Rayuela', 'autor' => 'Cortázar', 'precio' => 10, 'stock' => 5])->id;
        $tenants->forget();
    }

    private function cabeceras(string $email, string $tenant = 'test'): array
    {
        $r = $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'password'], ['X-Tenant' => $tenant])->assertOk();

        return ['Authorization' => 'Bearer '.$r->json('token'), 'X-Tenant' => $tenant];
    }

    private function apartar(array $h, int $cantidad = 2): int
    {
        return $this->postJson('/api/pedidos', ['items' => [['libro_id' => $this->libroId, 'cantidad' => $cantidad]]], $h)->assertCreated()->json('data.id');
    }

    private function pagos(int $pedidoId)
    {
        return Pago::withoutGlobalScopes()->where('pedido_id', $pedidoId)->get();
    }

    public function test_pago_aprobado_pasa_a_pagado_y_queda_registrado(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $id = $this->apartar($cli);

        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $cli)
            ->assertOk()
            ->assertJsonPath('data.estado', 'pagado')
            ->assertJsonPath('data.pagos.0.estado', 'aprobado')
            ->assertJsonPath('data.pagos.0.tarjeta', 'Visa •••• 4242')
            ->assertJsonPath('data.pagos.0.monto', 20);

        $this->assertCount(1, $this->pagos($id));
        $this->assertTrue(Auditoria::withoutGlobalScopes()->where('accion', 'pago.aprobado')->exists());
    }

    public function test_pago_rechazado_responde_402_y_el_pedido_sigue_pendiente(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $id = $this->apartar($cli);

        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_sin_fondos'], $cli)
            ->assertStatus(402)
            ->assertJsonPath('message', 'Pago rechazado: Fondos insuficientes.');

        $this->assertSame('pendiente', Pedido::withoutGlobalScopes()->find($id)->estado->value);
        $this->assertSame('rechazado', $this->pagos($id)->first()->estado); // el intento fallido queda guardado
        $this->assertTrue(Auditoria::withoutGlobalScopes()->where('accion', 'pago.rechazado')->exists());

        // Con otra tarjeta sí se aprueba.
        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_mastercard'], $cli)->assertOk()->assertJsonPath('data.estado', 'pagado');
    }

    public function test_pagar_dos_veces_no_cobra_dos_veces(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $id = $this->apartar($cli);

        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $cli)->assertOk();
        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $cli)->assertOk()->assertJsonPath('data.estado', 'pagado');

        $this->assertCount(1, $this->pagos($id));
    }

    public function test_validaciones_y_permisos_del_pago(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $otro = $this->cabeceras('otro@test.test');
        $id = $this->apartar($cli);

        $this->postJson("/api/pedidos/$id/pago", [], $cli)->assertStatus(422);
        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $otro)->assertStatus(404); // pedido ajeno
        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $this->cabeceras('admin@otra.test', 'otra'))->assertStatus(404); // otra librería

        Pedido::withoutGlobalScopes()->whereKey($id)->update(['vence_en' => now()->subMinute()]);
        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $cli)->assertStatus(409); // apartado vencido
        $this->assertCount(0, $this->pagos($id));
    }

    public function test_admin_registra_pago_en_caja_y_cancelar_reembolsa(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $adm = $this->cabeceras('admin@test.test');
        $id = $this->apartar($cli, 3);

        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'pagado'], $adm)->assertOk()->assertJsonPath('data.pagos.0.metodo', 'caja');
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'cancelado'], $cli)->assertOk();

        $this->assertSame('reembolsado', $this->pagos($id)->first()->estado);
        $this->assertSame(5, Libro::withoutGlobalScopes()->find($this->libroId)->stock);
    }

    public function test_auditoria_registra_cambios_del_catalogo_con_antes_y_despues(): void
    {
        $adm = $this->cabeceras('admin@test.test');

        $this->putJson("/api/libros/{$this->libroId}", ['titulo' => 'Rayuela', 'autor' => 'Cortázar', 'precio' => 12.5, 'stock' => 5], $adm)->assertOk();

        $registro = $this->getJson('/api/auditoria?accion=libro', $adm)->assertOk()->json('data.0');
        $this->assertSame('libro.actualizado', $registro['accion']);
        $this->assertSame('Admin', $registro['usuario']);
        $this->assertEquals(10, $registro['detalle']['cambios']['precio']['antes']);
        $this->assertEquals(12.5, $registro['detalle']['cambios']['precio']['despues']);
        $this->assertArrayNotHasKey('stock', $registro['detalle']['cambios']); // solo lo que cambió
    }

    public function test_auditoria_registra_login_fallido_y_flujo_del_pedido(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'cliente@test.test', 'password' => 'mala'], ['X-Tenant' => 'test'])->assertStatus(401);
        $cli = $this->cabeceras('cliente@test.test');
        $this->apartar($cli);

        $acciones = Auditoria::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->pluck('accion')->all();
        foreach (['login.fallido', 'login.ok', 'pedido.creado'] as $accion) {
            $this->assertContains($accion, $acciones);
        }
    }

    public function test_auditoria_solo_para_admin_y_de_su_libreria(): void
    {
        $this->cabeceras('cliente@test.test'); // genera login.ok en "test"
        $this->getJson('/api/auditoria', $this->cabeceras('cliente@test.test'))->assertStatus(403);

        $registros = $this->getJson('/api/auditoria', $this->cabeceras('admin@otra.test', 'otra'))->assertOk()->json('data');
        $this->assertNotEmpty($registros);
        $this->assertSame([], array_values(array_filter($registros, fn ($r) => $r['usuario'] !== 'Admin Otra')));
    }

    public function test_pantalla_de_auditoria_y_pago_web(): void
    {
        $cliente = User::where('email', 'cliente@test.test')->first();
        $admin = User::where('email', 'admin@test.test')->first();

        $this->actingAs($cliente)->post("http://test.localhost/catalogo/{$this->libroId}/apartar", ['cantidad' => 1])->assertRedirect();
        $id = Pedido::withoutGlobalScopes()->latest('id')->value('id');

        $this->actingAs($cliente)->get("http://test.localhost/pedidos/$id")->assertOk()->assertSee('Pagar con tarjeta');
        $this->actingAs($cliente)->post("http://test.localhost/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'])->assertRedirect("http://test.localhost/pedidos/$id");
        $this->assertSame('pagado', Pedido::withoutGlobalScopes()->find($id)->estado->value);

        $this->actingAs($cliente)->get('http://test.localhost/auditoria')->assertRedirect(); // solo admin
        $this->actingAs($admin)->get('http://test.localhost/auditoria?accion=pago')->assertOk()->assertSee('Pago aprobado')->assertSee('Visa •••• 4242');
    }

    public function test_login_bloquea_despues_de_5_intentos(): void
    {
        RateLimiter::clear('login');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'cliente@test.test', 'password' => 'mala'], ['X-Tenant' => 'test'])->assertStatus(401);
        }
        $this->postJson('/api/auth/login', ['email' => 'cliente@test.test', 'password' => 'password'], ['X-Tenant' => 'test'])->assertStatus(429);
    }

    public function test_el_mismo_correo_puede_registrarse_en_otra_libreria(): void
    {
        $datos = ['name' => 'Ana', 'email' => 'cliente@test.test', 'password' => 'secreto1', 'password_confirmation' => 'secreto1'];

        $this->post('http://test.localhost/registro', $datos)->assertSessionHasErrors('email'); // ya existe en "test"
        $this->post('http://otra.localhost/registro', $datos)->assertRedirect();               // en "otra" es nuevo
        $this->assertSame(2, User::where('email', 'cliente@test.test')->count());
    }
}
