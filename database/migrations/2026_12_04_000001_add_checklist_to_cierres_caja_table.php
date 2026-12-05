<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cierres_caja', function (Blueprint $table) {
            // Checklist de cierre obligatorio (JSON con las 6 actividades).
            // Queda persistido como constancia en el registro del cierre.
            $table->json('checklist')->nullable()->after('observaciones');
        });
    }

    public function down(): void
    {
        Schema::table('cierres_caja', function (Blueprint $table) {
            $table->dropColumn('checklist');
        });
    }
};
