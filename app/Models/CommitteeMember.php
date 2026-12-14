<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class CommitteeMember extends Model
{
    use HasFactory;

    protected function fullName(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtoupper($value, 'UTF-8'));
    }

    protected $fillable = ['grades_id','full_name','identification','cellphone'];

    public function grade()
    {
        return $this->belongsTo(Grade::class, 'grades_id');
    }

    public function manualCommitteeMembers()
    {
        return $this->hasMany(ManualCommitteeMember::class, 'committee_members_id');
    }
}
