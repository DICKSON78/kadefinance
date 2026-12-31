<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody besides the owner on a savings account: another owner, a guardian or a person who signs for a group. */
class SavingsPerson extends Model
{
    public const ROLES = ['owner' => 'Joint owner', 'guardian' => 'Guardian', 'signatory' => 'Signs for the group'];

    protected $table = 'savings_people';

    protected $fillable = ['institution_id', 'savings_account_id', 'client_id', 'role', 'full_name', 'relationship', 'phone', 'id_number', 'may_sign'];

    protected $casts = ['may_sign' => 'boolean'];

    /** @return BelongsTo<SavingsAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class, 'savings_account_id');
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
