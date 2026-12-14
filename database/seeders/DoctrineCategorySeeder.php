<?php

namespace Database\Seeders;

use App\Models\DoctrinalMap;
use Illuminate\Database\Seeder;

class DoctrineCategorySeeder extends Seeder
{
    private const GROUPS = [
        'army' => [
            'ESENCIAL' => ['EJÉRCITO'],
            'ACCIÓN DECISIVA' => ['MANIOBRA', 'AIE'],
            'SISTEMAS OPERATIVOS EN EL CAMPO DE BATALLA' => [
                'OPERACIONES ESPECIALES', 'INTELIGENCIA', 'MANDO TIPO MISIÓN',
                'APOYO DE FUEGOS', 'INGENIERÍA', 'SOSTENIMIENTO',
            ],
            'COMPLEMENTARIOS AL DESARROLLO DE DOCTRINA' => [
                'DOCTRINA', 'TÉRMINOS Y SÍMBOLOS MILITARES', 'PROCESO DE OPERACIONES',
                'LIDERAZGO', 'ENTRENAMIENTO DE UNIDADES',
            ],
        ],
        'publications' => [
            'EJÉRCITO' => ['EJÉRCITO'],
            'ARMAS' => [
                'INFANTERÍA', 'CABALLERÍA BLINDADA', 'INGENIERÍA',
                'COMUNICACIONES', 'INTELIGENCIA MILITAR', 'AVIACIÓN DEL EJÉRCITO',
            ],
            'OTROS' => ['FUERZAS ESPECIALES', 'SELVA'],
            'SOSTENIMIENTO' => ['PERSONAL', 'LOGÍSTICA EN GENERAL', 'INTENDENCIA', 'TRANSPORTES', 'MATERIAL DE GUERRA'],
            'ESPECIALISTAS' => [
                'SANIDAD', 'CIENCIAS DE LA EDUCACIÓN', 'MÚSICOS', 'AYUDANTÍA GENERAL',
                'COMUNICACIÓN SOCIAL', 'VETERINARIA', 'AGROPECUARIA',
            ],
        ],
    ];

    public function run(): void
    {
        foreach (DoctrinalMap::where('catalog_revision', 0)->get() as $map) {
            foreach (self::GROUPS[$map->code] ?? [] as $name => $children) {
                $category = $map->categories()->firstOrCreate(['name' => $name]);
                foreach ($children as $child) {
                    $category->subcategories()->firstOrCreate(['name' => $child]);
                }
            }
        }
    }
}
