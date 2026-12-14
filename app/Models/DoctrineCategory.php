<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctrineCategory extends Model
{
    protected $fillable = ['doctrinal_map_id', 'name'];

    public function subcategories()
    {
        return $this->hasMany(DoctrineSubcategory::class)->orderBy('id');
    }
}
