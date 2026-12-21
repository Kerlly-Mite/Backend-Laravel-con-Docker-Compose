<?php

use App\Http\Controllers\Api\AuditoriaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LibroController;
use App\Http\Controllers\Api\PedidoController;
use Illuminate\Support\Facades\Route;

/*
| API RESTful sin estado. Prefijo /api (automático).
| Cadena de middlewares:  ResolveTenant (grupo api) → tenant → auth.token → throttle → rol:admin
| Tenant: subdominio ({slug}.localhost) o cabecera  X-Tenant: cervantes
*/
// Sonda de salud (sin tenant ni token): BD y Redis por nombre de servicio interno.
Route::get('/health', HealthController::class);

Route::middleware('tenant')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth.token', 'throttle:api'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/yo', [AuthController::class, 'yo']);

        Route::get('/libros', [LibroController::class, 'index']);

        Route::get('/pedidos', [PedidoController::class, 'index']);
        Route::post('/pedidos', [PedidoController::class, 'store']);
        Route::get('/pedidos/{id}', [PedidoController::class, 'show'])->whereNumber('id');
        Route::put('/pedidos/{id}/estado', [PedidoController::class, 'estado'])->whereNumber('id');
        Route::post('/pedidos/{id}/pago', [PedidoController::class, 'pagar'])->whereNumber('id');

        Route::middleware('rol:admin')->group(function () {
            Route::post('/libros', [LibroController::class, 'store']);
            Route::put('/libros/{id}', [LibroController::class, 'update'])->whereNumber('id');
            Route::get('/resumen', [PedidoController::class, 'resumen']);
            Route::post('/pedidos/expirar', [PedidoController::class, 'expirar']);
            Route::get('/auditoria', AuditoriaController::class);
        });
    });
});
