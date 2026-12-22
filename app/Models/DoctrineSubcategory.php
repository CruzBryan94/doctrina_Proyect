<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\OrdersDoctrineCatalog;

class DoctrineSubcategory extends Model
{
    use OrdersDoctrineCatalog;

    protected $fillable = ['doctrine_category_id', 'name'];

    public function category()
    {
        return $this->belongsTo(DoctrineCategory::class, 'doctrine_category_id');
    }
}
