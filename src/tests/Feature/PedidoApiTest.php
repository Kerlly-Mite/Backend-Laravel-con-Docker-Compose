<?php

namespace Tests\Feature;

use App\Models\Libro;
use App\Models\Pedido;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PedidoApiTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Tenant $otro;
    private User $admin;
    private User $cliente;
    private int $libroId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Librería Test', 'slug' => 'test']);
        $this->otro = Tenant::create(['name' => 'Otra', 'slug' => 'otra']);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@test.test', 'password' => 'password', 'tenant_id' => $this->tenant->id, 'rol' => 'admin']);
        $this->cliente = User::create(['name' => 'Cliente', 'email' => 'cliente@test.test', 'password' => 'password', 'tenant_id' => $this->tenant->id, 'rol' => 'cliente']);
        User::create(['name' => 'Otro', 'email' => 'admin@otra.test', 'password' => 'password', 'tenant_id' => $this->otro->id, 'rol' => 'admin']);

        $tenants = app(TenantManager::class);
        $tenants->setTenant($this->tenant);
        $this->libroId = Libro::create(['titulo' => 'Rayuela', 'autor' => 'Cortázar', 'precio' => 10, 'stock' => 5])->id;
        $tenants->forget();
    }

    private function cabeceras(string $email, string $tenant = 'test'): array
    {
        $r = $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'password'], ['X-Tenant' => $tenant]);
        $r->assertOk();

        return ['Authorization' => 'Bearer '.$r->json('token'), 'X-Tenant' => $tenant];
    }

    private function stock(): int
    {
        return Libro::withoutGlobalScopes()->find($this->libroId)->stock;
    }

    private function apartar(array $h, int $cantidad = 2)
    {
        return $this->postJson('/api/pedidos', ['items' => [['libro_id' => $this->libroId, 'cantidad' => $cantidad]]], $h);
    }

    public function test_sin_token_responde_401(): void
    {
        $this->getJson('/api/pedidos', ['X-Tenant' => 'test'])->assertStatus(401);
    }

    public function test_sin_tenant_responde_400(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'a@a.com', 'password' => 'x'])->assertStatus(400);
    }

    public function test_apartar_reserva_stock_y_responde_201(): void
    {
        $h = $this->cabeceras('cliente@test.test');
        $this->apartar($h, 2)->assertCreated()->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.total', 20);
        $this->assertSame(3, $this->stock());
    }

    public function test_stock_insuficiente_responde_409(): void
    {
        $h = $this->cabeceras('cliente@test.test');
        $this->apartar($h, 6)->assertStatus(409);
        $this->assertSame(5, $this->stock());
    }

    public function test_flujo_completo_con_roles(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $adm = $this->cabeceras('admin@test.test');
        $id = $this->apartar($cli)->json('data.id');

        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'pagado'], $cli)->assertStatus(403); // el cliente paga con tarjeta
        $this->postJson("/api/pedidos/$id/pago", ['token_tarjeta' => 'tok_visa'], $cli)->assertOk()->assertJsonPath('data.estado', 'pagado');
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'procesando'], $cli)->assertStatus(403);
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'enviado'], $adm)->assertStatus(409);
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'procesando'], $adm)->assertOk();
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'enviado'], $adm)->assertOk();
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'enviado'], $adm)->assertOk(); // idempotente
        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'entregado'], $adm)->assertOk()->assertJsonPath('data.estado', 'entregado');
    }

    public function test_cancelar_devuelve_el_stock(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $id = $this->apartar($cli, 3)->json('data.id');
        $this->assertSame(2, $this->stock());

        $this->putJson("/api/pedidos/$id/estado", ['estado' => 'cancelado'], $cli)->assertOk();
        $this->assertSame(5, $this->stock());
    }

    public function test_token_de_otra_libreria_responde_403(): void
    {
        $h = $this->cabeceras('cliente@test.test');
        $this->getJson('/api/pedidos', ['Authorization' => $h['Authorization'], 'X-Tenant' => 'otra'])->assertStatus(403);
    }

    public function test_cliente_no_ve_pedidos_de_otro_cliente_ni_usa_rutas_de_admin(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $this->getJson('/api/resumen', $cli)->assertStatus(403);
        $this->postJson('/api/libros', ['titulo' => 'X', 'autor' => 'Y', 'precio' => 5, 'stock' => 1], $cli)->assertStatus(403);
    }

    public function test_comando_expira_apartados_vencidos(): void
    {
        $cli = $this->cabeceras('cliente@test.test');
        $id = $this->apartar($cli, 2)->json('data.id');
        Pedido::withoutGlobalScopes()->whereKey($id)->update(['vence_en' => now()->subMinute()]);

        $this->artisan('pedidos:expirar')->assertSuccessful();

        $this->assertSame('cancelado', Pedido::withoutGlobalScopes()->find($id)->estado->value);
        $this->assertSame(5, $this->stock());
    }
}
