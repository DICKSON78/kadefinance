<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the register of identities answered about a client on one day. */
class IdentityLookup extends Model
{
    public const SAME = 'Same';

    /** The names agree, but something else does not, or the register did not say it. */
    public const PARTLY = 'Partly';

    public const DIFFERENT = 'Different';

    public const NOT_FOUND = 'Not_Found';

    public const OUTCOMES = [self::SAME => ['Agrees', 'green'], self::PARTLY => ['Agrees in part', 'amber'], self::DIFFERENT => ['Another person', 'red'], self::NOT_FOUND => ['Number not found', 'red']];

    protected $guarded = ['id'];

    protected $casts = ['found' => 'encrypted:array', 'compared' => 'array', 'agreed_at' => 'datetime'];

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isGood(): bool
    {
        return in_array($this->outcome, [self::SAME, self::PARTLY], true);
    }
}
