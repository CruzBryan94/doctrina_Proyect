<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['manual_types', 'doctrine_categories', 'doctrine_subcategories'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('position')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['manual_types', 'doctrine_categories', 'doctrine_subcategories'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('position');
            });
        }
    }
};
