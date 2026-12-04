<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Aumento de precios (diciembre 2026):
 *  - Pizzas: +$2.000 en las variantes "Personal 26 Cm" y "Mediano 36 Cm".
 *  - Adiciones (categoría 5): +$1.000 en todas sus variantes.
 *
 * No toca Bordes (categoría 10) ni otros productos.
 * La "Pizza Mitad y Mitad" sube sola (su precio = máx. del Mediano de sus
 * 2 sabores, que ya sube $2.000).
 *
 * Reversible vía down().
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pizzas: +$2.000 (78 variantes)
        DB::table('producto_variants')
            ->whereIn('tamanio', ['Personal 26 Cm', 'Mediano 36 Cm'])
            ->update(['precio' => DB::raw('precio + 2000')]);

        // Adiciones (categoría 5): +$1.000 (34 variantes)
        $adicionesIds = DB::table('productos')
            ->where('categoria_id', 5)
            ->pluck('id');

        DB::table('producto_variants')
            ->whereIn('producto_id', $adicionesIds)
            ->update(['precio' => DB::raw('precio + 1000')]);
    }

    public function down(): void
    {
        DB::table('producto_variants')
            ->whereIn('tamanio', ['Personal 26 Cm', 'Mediano 36 Cm'])
            ->update(['precio' => DB::raw('precio - 2000')]);

        $adicionesIds = DB::table('productos')
            ->where('categoria_id', 5)
            ->pluck('id');

        DB::table('producto_variants')
            ->whereIn('producto_id', $adicionesIds)
            ->update(['precio' => DB::raw('precio - 1000')]);
    }
};
