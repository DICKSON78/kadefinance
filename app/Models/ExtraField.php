<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One question on an own form. */
class ExtraField extends Model
{
    public const TYPES = ['text' => 'Short text', 'long' => 'Long text', 'number' => 'Number', 'date' => 'Date', 'choice' => 'One of a list', 'yes' => 'Yes or no'];

    protected $fillable = ['extra_form_id', 'label', 'type', 'choices', 'is_required', 'position'];

    protected $casts = ['choices' => 'array', 'is_required' => 'boolean'];

    /** The key of the answer in a row. */
    public function key(): string
    {
        return 'f'.$this->id;
    }

    /** @param  array<string, mixed>  $data */
    public function shown(array $data): string
    {
        $value = $data[$this->key()] ?? null;

        return match (true) {
            $this->type === 'yes' => $value === null ? '' : ($value ? 'Yes' : 'No'),
            $value === null || $value === '' => '',
            $this->type === 'number' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            $this->type === 'date' => date('d M Y', strtotime((string) $value)),
            default => (string) $value,
        };
    }

    /** @return BelongsTo<ExtraForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(ExtraForm::class, 'extra_form_id');
    }
}
