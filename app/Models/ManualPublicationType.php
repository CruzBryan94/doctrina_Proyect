<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualPublicationType extends Model
{
    protected $fillable = ['code', 'name', 'normalized_name', 'revision'];

    protected $casts = ['revision' => 'integer'];

    public function manuals()
    {
        return $this->hasMany(Manual::class, 'classification', 'code')->withTrashed();
    }
}
