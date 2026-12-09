<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LibroRequest;
use App\Http\Resources\LibroResource;
use App\Models\Libro;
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

    public function store(LibroRequest $request): JsonResponse
    {
        $libro = Libro::create($request->validated());

        return (new LibroResource($libro))->response()->setStatusCode(201);
    }

    public function update(LibroRequest $request, int $id): LibroResource
    {
        $libro = Libro::findOrFail($id);
        $libro->update($request->validated());

        return new LibroResource($libro);
    }
}
