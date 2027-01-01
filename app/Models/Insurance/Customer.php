<?php

namespace App\Models\Insurance;

use App\Models\Branch;
use App\Models\Concerns\HasLocation;
use App\Models\Document;
use Illuminate\Database\Eloquent\Collection;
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

    /** @return Collection<int, self> Everybody this phone was written down for. */
    public static function withPhone(string $phone): Collection
    {
        $digits = fn (?string $value): string => substr((string) preg_replace('/\D/', '', (string) $value), -9);
        $wanted = $digits($phone);

        // Phones are kept as they were typed, so the last figures narrow the list and the rest is compared here.
        return strlen($wanted) < 9 ? new Collection : self::where('phone', 'like', '%'.substr($wanted, -2))->get()->filter(fn (self $customer) => $digits($customer->phone) === $wanted)->values();
    }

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
