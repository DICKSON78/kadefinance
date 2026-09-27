<?php

namespace App\Models;

use App\Models\Scopes\InstitutionScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BotMsp2Return extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id', 'year', 'quarter', 'status', 'submitted_by', 'submitted_at'];

    protected $casts = [
        'quarter' => 'integer',
        'submitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new InstitutionScope);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function entries()
    {
        return $this->hasMany(BotMsp2Entry::class, 'return_id');
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function quarterLabel(): string
    {
        return 'Q' . $this->quarter . ' ' . $this->year;
    }

    public function periodStart(): Carbon
    {
        return Carbon::create($this->year, (($this->quarter - 1) * 3) + 1, 1)->startOfMonth();
    }

    public function periodEnd(): Carbon
    {
        return Carbon::create($this->year, (($this->quarter - 1) * 3) + 3, 1)->endOfMonth();
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    /**
     * Preloaded entries keyed for the editor: report => [referenceKey => data].
     */
    public function entriesByReport(): array
    {
        $map = [];
        foreach ($this->entries()->get() as $entry) {
            $key = $entry->reference_id !== null
                ? $entry->reference_type . '_' . $entry->reference_id
                : 'single';
            $map[$entry->report][$key] = $entry->data;
        }
        return $map;
    }
}