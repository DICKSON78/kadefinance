<?php

namespace App\Models;

use App\Support\MoneyPlaces;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Where the money of a loan went: from which account of ours, to which account of the borrower, under which reference. */
class MoneySending extends Model
{
    public const SENT = 'Sent';

    public const RECEIVED = 'Received';

    /** The bank or network gave it back, or the borrower says it never came. */
    public const NOT_RECEIVED = 'Not_Received';

    /** The payout itself was undone. */
    public const TAKEN_BACK = 'Taken_Back';

    public const STATUSES = [self::SENT => ['Not confirmed yet', 'amber'], self::RECEIVED => ['Received', 'green'], self::NOT_RECEIVED => ['Did not arrive', 'red'], self::TAKEN_BACK => ['Taken back', 'gray']];

    protected $guarded = ['id'];

    protected $casts = ['sent_on' => 'date', 'amount' => 'float', 'settled_at' => 'datetime'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasOne<GatewayPayout, $this> */
    public function gateway(): HasOne
    {
        return $this->hasOne(GatewayPayout::class);
    }

    /** @return BelongsTo<Coa, $this> */
    public function coa(): BelongsTo
    {
        return $this->belongsTo(Coa::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function place(): string
    {
        return MoneyPlaces::name($this->method, $this->provider);
    }
}
