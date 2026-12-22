<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\OrdersDoctrineCatalog;

class DoctrineCategory extends Model
{
    use OrdersDoctrineCatalog;

    protected $fillable = ['doctrinal_map_id', 'name'];

    public function subcategories()
    {
        return $this->hasMany(DoctrineSubcategory::class)->inCatalogOrder();
    }
}
