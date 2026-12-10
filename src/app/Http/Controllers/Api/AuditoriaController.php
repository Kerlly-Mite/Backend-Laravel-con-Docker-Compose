<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditoriaResource;
use App\Models\Auditoria;
use Illuminate\Http\Request;

/** GET /api/auditoria?accion=&entidad=&entidad_id=  (solo admin, solo su librería) */
class AuditoriaController extends Controller
{
    public function __invoke(Request $request)
    {
        $registros = Auditoria::with('usuario')
            ->when($request->query('accion'), fn ($q, $a) => $q->where('accion', 'like', $a.'%'))
            ->when($request->query('entidad'), fn ($q, $e) => $q->where('entidad', $e))
            ->when($request->query('entidad_id'), fn ($q, $id) => $q->where('entidad_id', (int) $id))
            ->latest('id')
            ->paginate(30);

        return AuditoriaResource::collection($registros);
    }
}
