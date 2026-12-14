<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class MilitaryUnit extends Model
{
    use HasFactory;
    protected function unitName(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtoupper($value, 'UTF-8'));
    }

    protected function unitAcronym(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtoupper($value, 'UTF-8'));
    }

    protected $fillable = ['unit_name', 'unit_acronym'];

    public function manualMilitaryUnits()
    {
        return $this->hasMany(ManualMilitaryUnit::class, 'military_units_id');
    }
}
