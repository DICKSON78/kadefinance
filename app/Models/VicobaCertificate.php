<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A certificate as it was printed: of the group itself, or of the shares of one member. */
class VicobaCertificate extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'member_id', 'number', 'code', 'details', 'issued_on', 'issued_by', 'replaced_at'];

    protected $casts = ['details' => 'array', 'issued_on' => 'date', 'replaced_at' => 'datetime'];

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<VicobaMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    /** Why the certificate no longer stands, or null while it does. */
    public function fault(): ?string
    {
        return match (true) {
            $this->replaced_at !== null => 'A newer certificate was given on '.$this->replaced_at->format('d M Y').'.',
            ! $this->group?->is_active => 'The group is closed.',
            $this->member_id !== null && ! $this->member?->is_active => 'The member has left the group.',
            default => null,
        };
    }
}
