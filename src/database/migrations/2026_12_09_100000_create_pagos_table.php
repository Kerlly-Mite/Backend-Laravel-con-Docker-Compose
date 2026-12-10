<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada intento de cobro (aprobado o rechazado) queda registrado.
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // quién registró el pago
            $table->decimal('monto', 10, 2);
            $table->string('metodo', 12);              // tarjeta | caja
            $table->string('estado', 12);              // aprobado | rechazado
            $table->string('referencia', 40)->nullable();
            $table->string('tarjeta', 30)->nullable(); // p. ej. "Visa •••• 4242"
            $table->string('mensaje')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'estado']);
            $table->index('pedido_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
