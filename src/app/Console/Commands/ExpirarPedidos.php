<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;

class ExpirarPedidos extends Command
{
    protected $signature = 'pedidos:expirar';

    protected $description = 'Cancela los apartados vencidos de todas las librerías y libera su stock';

    public function handle(PedidoService $pedidos, TenantManager $tenants): int
    {
        $total = 0;

        foreach (Tenant::all() as $tenant) {
            $tenants->setTenant($tenant);
            $total += $pedidos->expirarVencidos();
        }
        $tenants->forget();

        $this->info("Apartados vencidos liberados: {$total}");

        return self::SUCCESS;
    }
}
