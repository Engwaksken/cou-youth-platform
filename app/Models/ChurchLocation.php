<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChurchLocation extends Model
{
    protected $guarded = [];

    public function organisationUnit()
    {
        return $this->belongsTo(OrganisationUnit::class);
    }

    /** A location is named after its church; church_locations has no name column. */
    public function getNameAttribute(): string
    {
        return (string) ($this->organisationUnit?->name ?? 'Church location');
    }
}
