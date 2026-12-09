<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Libro;
use App\Models\Pedido;
use Illuminate\Http\Request;

class PanelController extends Controller
{
    public function __invoke(Request $request)
    {
        $usuario = $request->user();
        $admin = $usuario->esAdmin();

        $base = Pedido::query();
        if (! $admin) {
            $base->where('user_id', $usuario->id);
        }

        // Una sola consulta agregada (toBase evita los casts del modelo).
        $porEstado = (clone $base)->toBase()
            ->selectRaw('estado, count(*) as n, coalesce(sum(total), 0) as importe')
            ->groupBy('estado')->get()->keyBy('estado');

        $n = fn (string $estado) => (int) ($porEstado->get($estado)?->n ?? 0);
        $importe = fn (string $estado) => (float) ($porEstado->get($estado)?->importe ?? 0);

        $datos = [
            'porEstado' => $porEstado,
            'enCurso' => $n('pendiente') + $n('pagado') + $n('procesando') + $n('enviado'),
            'ingresos' => $importe('pagado') + $importe('procesando') + $importe('enviado') + $importe('entregado'),
            'pendientes' => $n('pendiente'),
            'entregados' => $n('entregado'),
            'recientes' => (clone $base)->with(['cliente', 'items.libro'])->latest('id')->limit(6)->get(),
        ];

        if ($admin) {
            $datos['porVencer'] = Pedido::where('estado', 'pendiente')->where('vence_en', '<=', now()->addHours(24))->count();
            $datos['stockBajo'] = Libro::where('stock', '<=', 3)->orderBy('stock')->orderBy('titulo')->limit(6)->get();
        }

        return view('panel', $datos);
    }
}
