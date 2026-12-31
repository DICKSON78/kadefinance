<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money put into the institution, taken out of it, or moved between its own accounts. */
class MoneyMove extends Model
{
    public const IN = 'In';

    public const OUT = 'Out';

    public const BETWEEN = 'Between';

    /** Whose money it is => [name, account in the books]. */
    public const SOURCES = [
        'owners' => ['Capital of the owners', '3000'],
        'lender' => ['Loan from a bank or lender', '2600'],
        'grant' => ['Grant or donation', '3300'],
        'opening' => ['Balance when starting with FedhaDesk', '3900'],
    ];

    protected $guarded = ['id'];

    protected $casts = ['moved_on' => 'date', 'amount' => 'float', 'fee' => 'float', 'fx_amount' => 'float', 'reversed_at' => 'datetime'];

    /** @return BelongsTo<Coa, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Coa::class, 'from_coa_id');
    }

    /** @return BelongsTo<Coa, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Coa::class, 'to_coa_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function describe(): string
    {
        return match ($this->kind) {
            self::IN => 'Put in: '.self::SOURCES[$this->source][0],
            self::OUT => 'Taken out: '.self::SOURCES[$this->source][0],
            default => 'Moved between own accounts',
        };
    }
}
