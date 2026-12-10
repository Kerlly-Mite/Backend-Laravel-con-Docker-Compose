<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\LibroRequest;
use App\Models\Libro;
use App\Services\Auditor;
use Illuminate\Http\Request;

class LibroController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $libros = Libro::query()
            ->when($q !== '', fn ($c) => $c->whereRaw('lower(titulo) like ?', ['%'.mb_strtolower($q).'%']))
            ->orderBy('titulo')
            ->paginate(12)
            ->withQueryString();

        return view('libros.index', compact('libros', 'q'));
    }

    public function store(LibroRequest $request, Auditor $auditor)
    {
        $libro = Libro::create($request->validated());
        $auditor->registrar('libro.creado', $libro, ['titulo' => $libro->titulo, 'precio' => (float) $libro->precio, 'stock' => $libro->stock]);

        return redirect()->route('libros.index')->with('ok', 'Libro agregado al catálogo.');
    }

    public function edit(int $libro)
    {
        return view('libros.edit', ['libro' => Libro::findOrFail($libro)]);
    }

    public function update(LibroRequest $request, int $libro, Auditor $auditor)
    {
        $modelo = Libro::findOrFail($libro);
        $antes = $modelo->getAttributes();
        $modelo->update($request->validated());
        if ($cambios = Auditor::cambios($antes, $modelo)) {
            $auditor->registrar('libro.actualizado', $modelo, ['titulo' => $modelo->titulo, 'cambios' => $cambios]);
        }

        return redirect()->route('libros.index')->with('ok', 'Libro actualizado.');
    }
}
