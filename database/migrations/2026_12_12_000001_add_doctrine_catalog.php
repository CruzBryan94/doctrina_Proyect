<?php

use Database\Seeders\DoctrineCategorySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctrinal_maps', function (Blueprint $table) {
            $table->unsignedInteger('catalog_revision')->default(0);
        });
        Schema::create('doctrine_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctrinal_map_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unique(['doctrinal_map_id', 'name']);
            $table->timestamps();
        });
        Schema::create('doctrine_subcategories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctrine_category_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unique(['doctrine_category_id', 'name'], 'subcategory_name_unique');
            $table->timestamps();
        });
        Schema::table('manuals', function (Blueprint $table) {
            $table->foreignId('doctrine_subcategory_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::create('doctrine_catalog_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('action', 30);
            $table->json('details');
            $table->timestamp('created_at');
        });
        DB::transaction(fn () => (new DoctrineCategorySeeder)->run());
    }

    public function down(): void
    {
        throw new RuntimeException('El catálogo contiene asignaciones e historial. Restaurar una copia verificada para revertir.');
    }
};
