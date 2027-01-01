<?php

namespace App\Models;

use App\Models\Concerns\HasLock;
use App\Services\OfficeLocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One file of the office: what it is, whose it is, until when it counts, and the scanned papers in it. */
class OfficeFile extends Model
{
    use HasLock, SoftDeletes;

    public const LETTER_IN = 'letter_in';

    public const LETTER_OUT = 'letter_out';

    /** Key => what it is called, and its icon. */
    public const KINDS = [
        'contract' => ['Contract', 'ph-handshake'],
        'staff' => ['Staff paper', 'ph-identification-card'],
        self::LETTER_IN => ['Letter received', 'ph-envelope-simple-open'],
        self::LETTER_OUT => ['Letter sent', 'ph-paper-plane-tilt'],
        'licence' => ['Licence or registration', 'ph-seal-check'],
        'policy' => ['Policy or form', 'ph-book-open-text'],
        'finance' => ['Finance or tax paper', 'ph-calculator'],
        'property' => ['Property paper', 'ph-house-line'],
        'minutes' => ['Minutes or resolution', 'ph-notebook'],
        'other' => ['Other', 'ph-file-text'],
    ];

    /** Kinds that run from a day to a day. */
    public const RUNNING = ['contract', 'staff', 'licence', 'property'];

    /** A paper about to end is followed this many days ahead. */
    public const SOON = 60;

    protected $guarded = ['id'];

    protected $attributes = ['is_secret' => false, 'kind' => 'other'];

    protected $casts = [
        'dated_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date', 'keep_until' => 'date', 'came_on' => 'date', 'answer_by' => 'date',
        'answered_at' => 'datetime', 'closed_at' => 'datetime', 'amount' => 'decimal:2', 'is_secret' => 'boolean',
    ];

    /** @return BelongsTo<OfficeCabinet, $this> */
    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(OfficeCabinet::class, 'office_cabinet_id');
    }

    /** @return BelongsTo<OfficeFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(OfficeFolder::class, 'office_folder_id');
    }

    /** @return BelongsTo<Department, $this> The only department that sees it, when one is named. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The code of the file itself, or else that of its cabinet. */
    public function lockHolder(): OfficeCabinet|self|null
    {
        return match (true) {
            $this->lock_code !== null => $this, $this->cabinet?->lock_code !== null => $this->cabinet, default => null
        };
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function remover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** @return BelongsTo<PayrollEmployee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    /** @return HasMany<OfficeFileLoan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(OfficeFileLoan::class)->latest('id');
    }

    /** @return HasOne<OfficeFileLoan, $this> Who has the paper now. */
    public function out(): HasOne
    {
        return $this->hasOne(OfficeFileLoan::class)->whereNull('returned_at')->latestOfMany();
    }

    /** @param  Builder<self>  $query */
    public function scopeOpenTo(Builder $query, User $user): void
    {
        if ($user->can('files.manage')) {
            return;
        }
        $own = fn (Builder $any) => $any->where('owner_id', $user->id)->orWhere('created_by', $user->id);
        $query->where(fn (Builder $any) => $any->where('owner_id', $user->id)->orWhere(fn (Builder $seen) => $seen
            ->whereIn('office_cabinet_id', OfficeCabinet::query()->openTo($user)->select('id'))
            ->where(fn (Builder $open) => $open->where('is_secret', false)->orWhere($own))
            ->where(fn (Builder $open) => $open->whereNull('department_id')->orWhereIn('department_id', $user->departmentIds())->orWhere($own))));
    }

    /** @param  Builder<self>  $query Without those a code still hides, so that a search does not tell what is in them. */
    public function scopeNotClosed(Builder $query): void
    {
        $locks = app(OfficeLocks::class);
        $query->where(fn (Builder $any) => $any->whereIn('office_files.id', $locks->opened('file'))->orWhere(fn (Builder $free) => $free->whereNull('office_files.lock_code')
            ->whereIn('office_cabinet_id', OfficeCabinet::query()->where(fn (Builder $cabinet) => $cabinet->whereNull('lock_code')->orWhereIn('id', $locks->opened('cabinet')))->select('id'))));
    }

    /** Whoever answers for a file opens it wherever it stands; a secret one, or one of another department, is closed to the others who open the cabinet. */
    public function opensFor(User $user): bool
    {
        if ($user->can('files.manage') || ($this->owner_id !== null && $this->owner_id === $user->id)) {
            return true;
        }

        if (! ($this->cabinet?->opensFor($user) ?? false)) {
            return false;
        }

        return $this->created_by === $user->id || (! $this->is_secret && ($this->department_id === null || in_array($this->department_id, $user->departmentIds(), true)));
    }

    /** Its words are changed by whoever put it in, whoever answers for it, and those who look after the cabinets. */
    public function mayChange(User $user): bool
    {
        return $this->opensFor($user) && ! $user->isAuditor() && ($user->can('files.manage') || in_array($user->id, [$this->owner_id, $this->created_by], true));
    }

    /** @param  Builder<self>  $query */
    public function scopeEnding(Builder $query): void
    {
        $query->whereNull('closed_at')->whereNotNull('ends_on')->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<=', today()->addDays(self::SOON));
    }

    /** @param  Builder<self>  $query */
    public function scopeEnded(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->whereNotNull('closed_at')->orWhereDate('ends_on', '<', today()));
    }

    /** @param  Builder<self>  $query Letters that still wait for an answer. */
    public function scopeUnanswered(Builder $query): void
    {
        $query->where('kind', self::LETTER_IN)->whereNull('answered_at')->whereNotNull('answer_by');
    }

    /** The paper that counts now: the last signed copy or renewal, and without one the last that was added. */
    public function paper(): ?Document
    {
        return $this->documents->first(fn (Document $paper) => in_array($paper->type, ['Signed copy', 'Renewal'], true)) ?? $this->documents->first();
    }

    public function kindName(): string
    {
        return self::KINDS[$this->kind][0] ?? 'Other';
    }

    public function icon(): string
    {
        return self::KINDS[$this->kind][1] ?? 'ph-file-text';
    }

    /** @return array{0: string, 1: string} The colour of its badge, and the words. */
    public function state(): array
    {
        if ($this->kind === self::LETTER_IN) {
            return match (true) {
                $this->answered_at !== null => ['green', 'Answered'],
                $this->answer_by === null => ['gray', 'To keep'],
                $this->answer_by->lt(today()) => ['red', 'Answer is late'],
                default => ['amber', 'To be answered'],
            };
        }

        return match (true) {
            $this->closed_at !== null => ['gray', 'Ended'],
            $this->ends_on === null => ['gray', 'On file'],
            $this->ends_on->lt(today()) => ['red', 'Out of date'],
            $this->ends_on->lte(today()->addDays(self::SOON)) => ['amber', 'Ends soon'],
            $this->starts_on?->gt(today()) => ['blue', 'Not begun'],
            default => ['green', 'In force'],
        };
    }
}
