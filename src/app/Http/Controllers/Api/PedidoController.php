<?php

namespace App\Http\Controllers\Api;

use App\Enums\EstadoPedido;
use App\Http\Controllers\Controller;
use App\Http\Requests\CambiarEstadoRequest;
use App\Http\Requests\PagoRequest;
use App\Http\Requests\StorePedidoRequest;
use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API RESTful de pedidos (sin estado, protegida por auth.token + tenant). */
class PedidoController extends Controller
{
    public function __construct(private PedidoService $pedidos)
    {
    }

    /** GET /api/pedidos?estado= */
    public function index(Request $request)
    {
        $consulta = Pedido::with(['cliente', 'items.libro'])->latest('id');

        if (! $request->user()->esAdmin()) {
            $consulta->where('user_id', $request->user()->id);
        }
        if ($estado = EstadoPedido::tryFrom((string) $request->query('estado'))) {
            $consulta->where('estado', $estado->value);
        }

        return PedidoResource::collection($consulta->paginate(20));
    }

    /** POST /api/pedidos → 201 */
    public function store(StorePedidoRequest $request): JsonResponse
    {
        $pedido = $this->pedidos->crear($request->user(), $request->validated('items'));

        return (new PedidoResource($pedido))->response()->setStatusCode(201);
    }

    /** GET /api/pedidos/{id} */
    public function show(Request $request, int $id): PedidoResource
    {
        return new PedidoResource($this->buscar($request, $id));
    }

    /** PUT /api/pedidos/{id}/estado  (avanza el flujo; idempotente) */
    public function estado(CambiarEstadoRequest $request, int $id): PedidoResource
    {
        $pedido = $this->buscar($request, $id);
        $nuevo = EstadoPedido::from($request->validated('estado'));

        return new PedidoResource($this->pedidos->cambiarEstado($pedido, $nuevo, $request->user()));
    }

    /** POST /api/pedidos/{id}/pago  (cobra con la pasarela; 402 si la tarjeta se rechaza) */
    public function pagar(PagoRequest $request, int $id): PedidoResource
    {
        $pedido = $this->buscar($request, $id);

        return new PedidoResource($this->pedidos->pagar($pedido, $request->user(), $request->validated('token_tarjeta')));
    }

    /** GET /api/resumen (admin) */
    public function resumen(): JsonResponse
    {
        $filas = Pedido::query()->toBase()
            ->selectRaw('estado, count(*) as n, coalesce(sum(total), 0) as importe')
            ->groupBy('estado')->get()->keyBy('estado');

        $resumen = [];
        foreach (EstadoPedido::cases() as $estado) {
            $fila = $filas->get($estado->value);
            $resumen[$estado->value] = ['pedidos' => (int) ($fila->n ?? 0), 'importe' => round((float) ($fila->importe ?? 0), 2)];
        }

        return response()->json($resumen);
    }

    /** POST /api/pedidos/expirar (admin) */
    public function expirar(): JsonResponse
    {
        return response()->json(['liberados' => $this->pedidos->expirarVencidos()]);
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
