<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LibroRequest;
use App\Http\Resources\LibroResource;
use App\Models\Libro;
use App\Services\Auditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibroController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        return LibroResource::collection(
            Libro::query()
                ->when($q !== '', fn ($c) => $c->whereRaw('lower(titulo) like ?', ['%'.mb_strtolower($q).'%']))
                ->orderBy('titulo')
                ->paginate(20)
        );
    }

    public function store(LibroRequest $request, Auditor $auditor): JsonResponse
    {
        $libro = Libro::create($request->validated());
        $auditor->registrar('libro.creado', $libro, ['titulo' => $libro->titulo, 'precio' => (float) $libro->precio, 'stock' => $libro->stock]);

        return (new LibroResource($libro))->response()->setStatusCode(201);
    }

    public function update(LibroRequest $request, int $id, Auditor $auditor): LibroResource
    {
        $libro = Libro::findOrFail($id);
        $antes = $libro->getAttributes();
        $libro->update($request->validated());
        if ($cambios = Auditor::cambios($antes, $libro)) {
            $auditor->registrar('libro.actualizado', $libro, ['titulo' => $libro->titulo, 'cambios' => $cambios]);
        }

        return new LibroResource($libro);
    }
}
