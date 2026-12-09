<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Libera cada minuto el stock de los apartados que pasaron su plazo sin pago.
Schedule::command('pedidos:expirar')->everyMinute()->withoutOverlapping();
