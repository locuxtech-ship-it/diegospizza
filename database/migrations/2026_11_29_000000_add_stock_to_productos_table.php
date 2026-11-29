<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            // NULL = sin control de stock (pizzas, mitades, etc.).
            // Número = unidades disponibles; se descuenta al venderse y se
            // repone al cancelar/borrar el pedido. En 0 se marca AGOTADO.
            $table->integer('stock')->unsigned()->nullable()->after('precio');
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('stock');
        });
    }
};
