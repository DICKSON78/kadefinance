<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanProvision extends Model
{
    protected $fillable = [
        'loan_id', 'provisioning_rule_id', 'outstanding_principal',
        'provision_amount', 'provision_date', 'journal_id', 'status',
        'institution_id', 'branch_id', 'created_by',
        'method', 'stage', 'default_chance', 'loss_share',
    ];

    protected $casts = ['provision_date' => 'date'];

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    public function rule()
    {
        return $this->belongsTo(ProvisioningRule::class, 'provisioning_rule_id');
    }
}
