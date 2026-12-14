<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctrineSubcategory extends Model
{
    protected $fillable = ['doctrine_category_id', 'name'];

    public function category()
    {
        return $this->belongsTo(DoctrineCategory::class, 'doctrine_category_id');
    }
}
