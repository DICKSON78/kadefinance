<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The answers of one record on an own form. */
class ExtraRow extends Model
{
    protected $fillable = ['institution_id', 'extra_form_id', 'record_id', 'data', 'created_by'];

    protected $casts = ['data' => 'array'];

    /** @return BelongsTo<ExtraForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(ExtraForm::class, 'extra_form_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
