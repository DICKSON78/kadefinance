<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;

/** Reserves at the end of a month: premium not earned yet, and losses not reported yet. */
class Closing extends Model
{
    protected $table = 'ins_closings';

    protected $guarded = ['id'];

    protected $casts = [
        'closed_to' => 'date',
        'unearned' => 'decimal:2',
        'ceded_unearned' => 'decimal:2',
        'deferred_commission' => 'decimal:2',
        'deferred_ceded_commission' => 'decimal:2',
        'ibnr' => 'decimal:2',
    ];
}
