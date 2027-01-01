<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A folder in a cabinet of the office. */
class OfficeFolder extends Model
{
    protected $fillable = ['institution_id', 'office_cabinet_id', 'name'];

    /** @return BelongsTo<OfficeCabinet, $this> */
    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(OfficeCabinet::class, 'office_cabinet_id');
    }

    /** @return HasMany<OfficeFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(OfficeFile::class);
    }
}
