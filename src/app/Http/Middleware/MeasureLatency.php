<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Agrega la cabecera X-Process-Time-ms para medir la latencia de cada respuesta. */
class MeasureLatency
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = microtime(true);
        $respuesta = $next($request);
        $respuesta->headers->set('X-Process-Time-ms', number_format((microtime(true) - $inicio) * 1000, 1, '.', ''));

        return $respuesta;
    }
}
