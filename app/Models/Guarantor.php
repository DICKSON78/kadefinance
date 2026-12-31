<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Guarantor extends Model
{
    protected $fillable = [
        'first_name', 'middle_name', 'last_name', 'phone',
        'email', 'address', 'id_type', 'id_number', 'photo',
        'institution_id', 'branch_id', 'is_active',
        'relationship', 'occupation', 'employer', 'monthly_income',
    ];

    protected $casts = ['is_active' => 'boolean'];

    /** @return array<string, list<string>> The details that help but are not demanded, wherever a guarantor is registered. */
    public static function optionalRules(): array
    {
        return [
            'middle_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'id_type' => ['nullable', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:255'],
            'relationship' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'employer' => ['nullable', 'string', 'max:255'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    public function photoUrl(): ?string
    {
        return str_starts_with((string) $this->photo, 'photos/') ? route('clients.guarantors.photo', ['guarantor' => $this->id, 'v' => substr($this->photo, -12, 8)], false) : null;
    }

    public function getFullNameAttribute()
    {
        return trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name,
        ])));
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
