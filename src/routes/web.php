<?php

use App\Http\Controllers\Web\AuditoriaController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\LandingController;
use App\Http\Controllers\Web\LibroController;
use App\Http\Controllers\Web\PanelController;
use App\Http\Controllers\Web\PedidoController;
use Illuminate\Support\Facades\Route;

/*
| Pantallas del sistema. ResolveTenant (grupo web) fija la librería por subdominio;
| `tenant` la exige; `auth` pide sesión; `rol:admin` restringe al administrador.
*/
Route::get('/', LandingController::class)->name('landing');

Route::middleware('tenant')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'mostrarLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::get('/registro', [AuthController::class, 'mostrarRegistro'])->name('registro');
        Route::post('/registro', [AuthController::class, 'registro']);
    });

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/panel', PanelController::class)->name('panel');

        Route::get('/catalogo', [LibroController::class, 'index'])->name('libros.index');
        Route::post('/catalogo/{libro}/apartar', [PedidoController::class, 'apartar'])->name('libros.apartar');

        Route::get('/pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::get('/pedidos/{pedido}', [PedidoController::class, 'show'])->whereNumber('pedido')->name('pedidos.show');
        Route::post('/pedidos/{pedido}/estado', [PedidoController::class, 'estado'])->whereNumber('pedido')->name('pedidos.estado');
        Route::post('/pedidos/{pedido}/pago', [PedidoController::class, 'pagar'])->whereNumber('pedido')->name('pedidos.pagar');

        Route::middleware('rol:admin')->group(function () {
            Route::post('/catalogo', [LibroController::class, 'store'])->name('libros.store');
            Route::get('/catalogo/{libro}/editar', [LibroController::class, 'edit'])->whereNumber('libro')->name('libros.edit');
            Route::put('/catalogo/{libro}', [LibroController::class, 'update'])->whereNumber('libro')->name('libros.update');
            Route::post('/pedidos-vencidos/liberar', [PedidoController::class, 'expirar'])->name('pedidos.expirar');
            Route::get('/auditoria', AuditoriaController::class)->name('auditoria.index');
        });
    });
});
