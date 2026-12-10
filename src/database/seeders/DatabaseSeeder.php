<?php

namespace Database\Seeders;

use App\Enums\EstadoPedido;
use App\Models\Libro;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    private const LIBROS = [
        ['Cien años de soledad', 'Gabriel García Márquez', 18.50, 10],
        ['Don Quijote de la Mancha', 'Miguel de Cervantes', 22.00, 5],
        ['El principito', 'Antoine de Saint-Exupéry', 9.90, 25],
        ['Rayuela', 'Julio Cortázar', 16.75, 8],
        ['Ficciones', 'Jorge Luis Borges', 14.20, 12],
        ['Huasipungo', 'Jorge Icaza', 11.00, 6],
    ];

    /** Idempotente: solo siembra si todavía no hay librerías. */
    public function run(TenantManager $tenants, PedidoService $pedidos): void
    {
        if (Tenant::query()->exists()) {
            return;
        }

        foreach (['cervantes' => 'Librería Cervantes', 'borges' => 'Librería Borges'] as $slug => $nombre) {
            $tenant = Tenant::create(['name' => $nombre, 'slug' => $slug]);
            $tenants->setTenant($tenant);

            $admin = User::create(['name' => 'Administrador', 'email' => "admin@{$slug}.test", 'password' => 'password', 'tenant_id' => $tenant->id, 'rol' => 'admin']);
            $cliente = User::create(['name' => 'Cliente Demo', 'email' => "cliente@{$slug}.test", 'password' => 'password', 'tenant_id' => $tenant->id, 'rol' => 'cliente']);

            foreach (self::LIBROS as [$titulo, $autor, $precio, $stock]) {
                Libro::create(['titulo' => $titulo, 'autor' => $autor, 'precio' => $precio, 'stock' => $stock]);
            }

            // Pedidos de ejemplo para que el tablero no arranque vacío.
            $libros = Libro::orderBy('id')->get();
            $p1 = $pedidos->crear($cliente, [['libro_id' => $libros[0]->id, 'cantidad' => 1]]);
            $p2 = $pedidos->crear($cliente, [['libro_id' => $libros[2]->id, 'cantidad' => 2]]);
            $pedidos->pagar($p2, $cliente, 'tok_visa');                         // pago con tarjeta (pasarela simulada)
            $p3 = $pedidos->crear($cliente, [['libro_id' => $libros[3]->id, 'cantidad' => 1]]);
            $pedidos->cambiarEstado($p3, EstadoPedido::Pagado, $admin);             // pago registrado en caja
            $pedidos->cambiarEstado($p3, EstadoPedido::Procesando, $admin);
        }

        $tenants->forget();
    }
}
