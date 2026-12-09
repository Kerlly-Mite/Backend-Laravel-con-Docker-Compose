<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\LibroRequest;
use App\Models\Libro;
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

    public function store(LibroRequest $request)
    {
        Libro::create($request->validated());

        return redirect()->route('libros.index')->with('ok', 'Libro agregado al catálogo.');
    }

    public function edit(int $libro)
    {
        return view('libros.edit', ['libro' => Libro::findOrFail($libro)]);
    }

    public function update(LibroRequest $request, int $libro)
    {
        Libro::findOrFail($libro)->update($request->validated());

        return redirect()->route('libros.index')->with('ok', 'Libro actualizado.');
    }
}
