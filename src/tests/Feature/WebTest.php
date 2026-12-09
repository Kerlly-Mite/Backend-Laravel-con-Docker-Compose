<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create(['name' => 'Librería Test', 'slug' => 'test']);
        User::create(['name' => 'Admin', 'email' => 'admin@test.test', 'password' => 'password', 'tenant_id' => $tenant->id, 'rol' => 'admin']);
        User::create(['name' => 'Cliente', 'email' => 'cliente@test.test', 'password' => 'password', 'tenant_id' => $tenant->id, 'rol' => 'cliente']);
    }

    public function test_la_portada_lista_las_librerias(): void
    {
        $this->get('http://localhost/')->assertOk()->assertSee('Librería Test');
    }

    public function test_rutas_protegidas_redirigen_al_login(): void
    {
        $this->get('http://test.localhost/panel')->assertRedirect();
    }

    public function test_login_correcto_e_incorrecto(): void
    {
        $this->post('http://test.localhost/login', ['email' => 'cliente@test.test', 'password' => 'mal'])->assertSessionHasErrors('email');
        $this->post('http://test.localhost/login', ['email' => 'cliente@test.test', 'password' => 'password'])->assertRedirectContains('/panel');
    }

    public function test_cliente_ve_su_panel_y_no_las_rutas_de_admin(): void
    {
        $cliente = User::where('email', 'cliente@test.test')->first();

        $this->actingAs($cliente)->get('http://test.localhost/panel')->assertOk()->assertSee('Mi panel');
        $this->actingAs($cliente)->post('http://test.localhost/pedidos-vencidos/liberar')->assertRedirect();
    }

    public function test_admin_ve_el_tablero(): void
    {
        $admin = User::where('email', 'admin@test.test')->first();

        $this->actingAs($admin)->get('http://test.localhost/pedidos')->assertOk()->assertSee('Tablero de pedidos');
    }
}
