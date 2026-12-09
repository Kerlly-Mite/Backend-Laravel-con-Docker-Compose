<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // cliente
            $table->string('estado', 12)->default('pendiente');
            $table->decimal('total', 10, 2)->default(0);
            $table->timestamp('vence_en')->nullable();
            $table->timestamp('pagado_en')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'estado']);
            $table->index(['estado', 'vence_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
