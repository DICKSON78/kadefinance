<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** A long form somebody has not finished. Only its writer sees it, and it is encrypted in the database. */
class FormDraft extends Model
{
    /** Drafts nobody came back to are removed after this many days. */
    public const KEPT_DAYS = 60;

    protected $guarded = ['id'];

    protected $hidden = ['data'];

    protected $casts = ['data' => 'encrypted:array'];

    /** @param Builder<FormDraft> $query */
    public function scopeMine(Builder $query): void
    {
        $query->where('user_id', auth()->id());
    }

    /** @return Collection<int, FormDraft> */
    public static function forPage(string $page): Collection
    {
        return self::mine()->where('page', $page)->latest('updated_at')->latest('id')->limit(5)->get();
    }

    /** What the draft is about, when the form has a name in it. */
    public function label(): string
    {
        $name = $this->data['name'] ?? trim(($this->data['first_name'] ?? '').' '.($this->data['last_name'] ?? ''));

        return is_string($name) && $name !== '' ? $name : 'No name yet';
    }
}
