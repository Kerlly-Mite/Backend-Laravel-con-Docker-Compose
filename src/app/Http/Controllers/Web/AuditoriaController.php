<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Illuminate\Http\Request;

/** Pantalla de auditoría (solo admin): bitácora de su librería con filtro por tipo de acción. */
class AuditoriaController extends Controller
{
    public const FILTROS = [
        '' => 'Todas las acciones',
        'login' => 'Inicios de sesión',
        'libro' => 'Cambios en el catálogo',
        'pedido' => 'Pedidos',
        'pago' => 'Pagos',
    ];

    public function __invoke(Request $request)
    {
        $filtro = (string) $request->query('accion', '');
        if (! array_key_exists($filtro, self::FILTROS)) {
            $filtro = '';
        }

        $registros = Auditoria::with('usuario')
            ->when($filtro !== '', fn ($q) => $q->where('accion', 'like', $filtro.'%'))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('auditoria.index', ['registros' => $registros, 'filtro' => $filtro, 'filtros' => self::FILTROS]);
    }
}
