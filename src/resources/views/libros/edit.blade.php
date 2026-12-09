@extends('layouts.app')
@section('titulo', 'Editar libro')
@section('cabecera', 'Editar libro')
@section('content')
    <section class="tarjeta-panel">
        <form method="POST" action="{{ route('libros.update', $libro->id) }}">
            @csrf
            @method('PUT')
            <div class="rejilla2">
                <x-campo name="titulo" label="Título *" :value="$libro->titulo" :required="true" />
                <x-campo name="autor" label="Autor *" :value="$libro->autor" :required="true" />
            </div>
            <div class="rejilla3">
                <x-campo name="isbn" label="ISBN" :value="$libro->isbn" />
                <x-campo name="precio" label="Precio (USD) *" :value="number_format((float) $libro->precio, 2, '.', '')" inputmode="decimal" :required="true" />
                <x-campo name="stock" label="Stock *" :value="$libro->stock" inputmode="numeric" :required="true" />
            </div>
            <div class="fila"><a href="{{ route('libros.index') }}">← Volver al catálogo</a><button class="btn" type="submit">Guardar cambios</button></div>
        </form>
    </section>
@endsection
