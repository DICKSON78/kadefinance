<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one client answered on one day. */
class SurveyReply extends Model
{
    protected $fillable = ['institution_id', 'survey_id', 'client_id', 'user_id', 'taken_on', 'answers', 'score', 'band', 'likelihood'];

    protected $casts = ['taken_on' => 'date', 'answers' => 'array', 'likelihood' => 'float'];

    /** @return BelongsTo<Survey, $this> */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
