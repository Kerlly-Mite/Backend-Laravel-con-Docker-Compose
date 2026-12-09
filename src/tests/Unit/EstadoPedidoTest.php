<?php

namespace Tests\Unit;

use App\Enums\EstadoPedido;
use PHPUnit\Framework\TestCase;

class EstadoPedidoTest extends TestCase
{
    public function test_camino_feliz_del_pedido(): void
    {
        $this->assertTrue(EstadoPedido::Pendiente->puedePasarA(EstadoPedido::Pagado));
        $this->assertTrue(EstadoPedido::Pagado->puedePasarA(EstadoPedido::Procesando));
        $this->assertTrue(EstadoPedido::Procesando->puedePasarA(EstadoPedido::Enviado));
        $this->assertTrue(EstadoPedido::Enviado->puedePasarA(EstadoPedido::Entregado));
    }

    public function test_transiciones_invalidas(): void
    {
        $this->assertFalse(EstadoPedido::Pendiente->puedePasarA(EstadoPedido::Enviado));
        $this->assertFalse(EstadoPedido::Enviado->puedePasarA(EstadoPedido::Cancelado));
        $this->assertFalse(EstadoPedido::Entregado->puedePasarA(EstadoPedido::Pagado));
    }

    public function test_cancelado_y_entregado_son_finales(): void
    {
        $this->assertSame([], EstadoPedido::Cancelado->siguientes());
        $this->assertSame([], EstadoPedido::Entregado->siguientes());
    }

    public function test_solo_cancelar_libera_stock(): void
    {
        $this->assertTrue(EstadoPedido::Cancelado->liberaStock());
        $this->assertFalse(EstadoPedido::Pagado->liberaStock());
    }
}
