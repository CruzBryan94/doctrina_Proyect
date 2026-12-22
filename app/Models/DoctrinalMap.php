<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctrinalMap extends Model
{
    protected $fillable = ['code', 'name'];

    public function categories()
    {
        return $this->hasMany(DoctrineCategory::class)->inCatalogOrder();
    }

    public function manualTypes()
    {
        return $this->hasMany(ManualType::class)->inCatalogOrder('type_name');
    }
}
