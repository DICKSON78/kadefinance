<?php

namespace App\Models\Insurance;

use App\Models\Branch;
use App\Models\Concerns\HasLocation;
use App\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A person or a company the insurer covers. */
class Customer extends Model
{
    use HasLocation;

    public const ID_TYPES = ['National ID (NIDA)', 'Passport', 'Driving licence', 'Voter ID', 'Certificate of incorporation', 'Business licence'];

    public const DOCUMENTS = ['Identity card', 'Certificate of incorporation', 'Business licence', 'TIN certificate', 'Proposal form', 'Other'];

    protected $table = 'ins_customers';

    protected $guarded = ['id'];

    protected $casts = [
        'date_of_birth' => 'date',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(Policy::class, 'customer_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest();
    }
}
