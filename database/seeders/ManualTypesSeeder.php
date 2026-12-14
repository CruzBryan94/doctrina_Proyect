<?php

namespace Database\Seeders;

use App\Models\DoctrinalMap;
use App\Models\ManualType;
use Illuminate\Database\Seeder;

class ManualTypesSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            'army' => ['MAPA DOCTRINARIO DEL EJÉRCITO', ['MFE' => 'MANUALES FUNDAMENTALES DEL EJÉRCITO', 'MFRE' => 'MANUALES FUNDAMENTALES DE REFERENCIA DEL EJÉRCITO', 'MCE' => 'MANUALES DE CAMPAÑA DEL EJÉRCITO', 'MTE' => 'MANUALES DE TÉCNICAS DEL EJÉRCITO']],
            'publications' => ['MAPA DE PUBLICACIONES MILITARES DEL EJÉRCITO', ['MEM' => 'EDUCACIÓN MILITAR', 'MME' => 'MANTENIMIENTO', 'MSI' => 'SEGURIDAD INTEGRADA', 'MAF' => 'ADMINISTRATIVO FUNCIONAL', 'RAE' => 'REGLAMENTOS ADMINISTRATIVOS', 'CTE' => 'CATÁLOGOS']],
        ];
        foreach ($groups as $code => [$name, $types]) {
            $map = DoctrinalMap::firstOrCreate(['code' => $code], ['name' => $name]);
            if ($map->catalog_revision) {
                continue;
            }
            foreach ($types as $typeCode => $typeName) {
                ManualType::firstOrCreate(['code' => $typeCode], ['type_name' => $typeName, 'doctrinal_map_id' => $map->id]);
            }
        }
        $this->call(DoctrineCategorySeeder::class);
    }
}
