<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_publication_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('normalized_name', 100)->unique();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });

        foreach (['generated' => 'Generado', 'update' => 'Actualización'] as $code => $name) {
            DB::table('manual_publication_types')->insert([
                'code' => $code, 'name' => $name,
                'normalized_name' => \App\Services\DoctrineCatalog::normalized($name),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Este catálogo contiene clasificaciones de manuales. Restaurar una copia verificada para revertir.');
    }
};
