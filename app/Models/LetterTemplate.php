<?php

namespace App\Models;

use App\Support\SafeHtml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Words of a letter with places for a client's or a loan's own figures. */
class LetterTemplate extends Model
{
    public const ABOUT = ['client' => 'A client', 'loan' => 'A loan', 'anyone' => 'Anyone else'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'is_html' => 'boolean', 'signs_itself' => 'boolean'];

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_id');
    }

    /** The words, safe to show. */
    public function words(): string
    {
        return $this->is_html ? SafeHtml::clean((string) $this->body) : nl2br(e((string) $this->body));
    }
}
