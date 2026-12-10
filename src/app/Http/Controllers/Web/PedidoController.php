<?php

namespace App\Http\Controllers\Web;

use App\Enums\EstadoPedido;
use App\Http\Controllers\Controller;
use App\Http\Requests\CambiarEstadoRequest;
use App\Http\Requests\PagoRequest;
use App\Models\Pedido;
use App\Services\PedidoService;
use Illuminate\Http\Request;

class PedidoController extends Controller
{
    public function __construct(private PedidoService $pedidos)
    {
    }

    public function index(Request $request)
    {
        $consulta = Pedido::with(['cliente', 'items.libro'])->latest('id')->limit(300);

        if (! $request->user()->esAdmin()) {
            $consulta->where('user_id', $request->user()->id);
        }

        $pedidos = $consulta->get();
        $columnas = [EstadoPedido::Pendiente, EstadoPedido::Pagado, EstadoPedido::Procesando, EstadoPedido::Enviado, EstadoPedido::Entregado];

        return view('pedidos.index', [
            'pedidos' => $pedidos,
            'columnas' => $columnas,
            'grupos' => $pedidos->groupBy(fn (Pedido $p) => $p->estado->value),
            'cancelados' => $pedidos->filter(fn (Pedido $p) => $p->estado === EstadoPedido::Cancelado),
        ]);
    }

    public function show(Request $request, int $pedido)
    {
        return view('pedidos.show', ['pedido' => $this->buscar($request, $pedido)]);
    }

    /** Aparta un libro desde el catálogo (crea un pedido pendiente que reserva el stock). */
    public function apartar(Request $request, int $libro)
    {
        if ($request->user()->esAdmin()) {
            return redirect()->route('libros.index')->with('error', 'El administrador no aparta libros: entra con una cuenta de cliente.');
        }

        $datos = $request->validate(['cantidad' => ['required', 'integer', 'min:1', 'max:20']]);
        $pedido = $this->pedidos->crear($request->user(), [['libro_id' => $libro, 'cantidad' => $datos['cantidad']]]);

        return redirect()->route('pedidos.show', $pedido->id)
            ->with('ok', 'Apartado listo: tienes '.rtrim(rtrim((string) config('libroflow.apartado_horas'), '0'), '.').' horas para pagarlo.');
    }

    public function estado(CambiarEstadoRequest $request, int $pedido)
    {
        $encontrado = $this->buscar($request, $pedido);
        $nuevo = EstadoPedido::from($request->validated('estado'));

        $this->pedidos->cambiarEstado($encontrado, $nuevo, $request->user());

        $volver = (string) $request->input('volver', '/pedidos');
        $destino = str_starts_with($volver, '/') && ! str_starts_with($volver, '//') ? $volver : '/pedidos';

        return redirect()->to($destino)->with('ok', "Pedido {$encontrado->codigo}: ahora está {$nuevo->etiqueta()}.");
    }

    /** Pago con tarjeta desde la pantalla del pedido (pasarela simulada). */
    public function pagar(PagoRequest $request, int $pedido)
    {
        $encontrado = $this->buscar($request, $pedido);
        $this->pedidos->pagar($encontrado, $request->user(), $request->validated('token_tarjeta'));

        return redirect()->route('pedidos.show', $encontrado->id)->with('ok', "Pago aprobado. El pedido {$encontrado->codigo} ya está pagado.");
    }

    public function expirar()
    {
        $n = $this->pedidos->expirarVencidos();

        return redirect()->route('pedidos.index')->with('ok', $n > 0 ? "{$n} apartado(s) vencido(s) liberado(s)." : 'No hay apartados vencidos.');
    }

    private function buscar(Request $request, int $id): Pedido
    {
        $consulta = Pedido::with(['cliente', 'items.libro', 'eventos.usuario', 'pagos']);

        if (! $request->user()->esAdmin()) {
            $consulta->where('user_id', $request->user()->id);
        }

        return $consulta->findOrFail($id);
    }
}
