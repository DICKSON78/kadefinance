<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One signature on a paper, or the place of one still to come. Place 0 is whoever wrote it. */
class OfficePaperStep extends Model
{
    public const WAITING = 'Waiting';

    public const SIGNED = 'Signed';

    public const SENT_BACK = 'Sent back';

    public const REFUSED = 'Refused';

    /** The round ended before it came to this one. */
    public const NOT_REACHED = 'Not reached';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::WAITING];

    protected $casts = ['began_at' => 'datetime', 'decided_at' => 'datetime', 'round' => 'integer', 'position' => 'integer'];

    /** @return BelongsTo<OfficePaper, $this> */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(OfficePaper::class, 'office_paper_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** How long it stood, or stands, with this person. */
    public function took(): ?string
    {
        if (! $this->began_at || $this->position === 0) {
            return null;
        }
        $minutes = (int) $this->began_at->diffInMinutes($this->decided_at ?? now());

        return match (true) {
            $minutes < 1 => 'less than a minute',
            $minutes < 60 => $minutes.' min',
            $minutes < 1440 => intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : ''),
            default => ($days = intdiv($minutes, 1440)).($days === 1 ? ' day' : ' days'),
        };
    }

    /** @return array{0: string, 1: string, 2: string} Colour, icon and words of how it stands. */
    public function look(): array
    {
        return match (true) {
            $this->status === self::SIGNED => ['green', 'ph-check', $this->position === 0 ? 'Signed and sent' : 'Approved and signed'],
            $this->status === self::SENT_BACK => ['amber', 'ph-arrow-u-up-left', 'Sent back to be changed'],
            $this->status === self::REFUSED => ['red', 'ph-x', 'Refused'],
            $this->status === self::NOT_REACHED => ['gray', 'ph-minus', 'Did not come to this stage'],
            $this->began_at !== null => ['blue', 'ph-hourglass-medium', 'Waiting now'],
            default => ['gray', 'ph-clock', 'Comes later'],
        };
    }
}
