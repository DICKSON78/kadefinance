<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Work somebody did that takes effect only when a second person agrees. */
class ApprovalRequest extends Model
{
    public const WAITING = 'Waiting';

    protected $fillable = [
        'institution_id', 'action', 'method', 'path', 'from_path', 'subject', 'amount', 'input', 'status', 'made_by', 'decided_by', 'decided_at', 'note',
    ];

    protected $casts = ['input' => 'array', 'amount' => 'float', 'decided_at' => 'datetime'];

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function label(): string
    {
        return config('approvals')[$this->action]['label'] ?? $this->action;
    }

    public function describe(): string
    {
        return implode(', ', array_filter([$this->label(), $this->subject, $this->amount !== null ? 'TZS '.number_format($this->amount) : null]));
    }

    /** @return array<string, string> What was filled in, in words. */
    public function details(): array
    {
        return collect($this->input)->filter(fn ($value) => is_scalar($value) && filled($value))
            ->mapWithKeys(fn ($value, string $key) => $key === 'coa_id' ? ['Account' => ($account = Coa::find($value)) ? $account->code.' '.$account->name : (string) $value] : [Str::headline(preg_replace('/_id$/', '', $key)) => (string) $value])->all();
    }
}
