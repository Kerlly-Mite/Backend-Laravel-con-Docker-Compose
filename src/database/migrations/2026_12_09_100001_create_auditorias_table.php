<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bitácora de auditoría: quién hizo qué, sobre qué registro, desde qué IP y cuándo.
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('accion', 40);              // p. ej. libro.actualizado, pago.rechazado
            $table->string('entidad', 30)->nullable(); // libro | pedido | pago | usuario
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->json('detalle')->nullable();       // valores antes/después, montos, etc.
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['entidad', 'entidad_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
    }
};
