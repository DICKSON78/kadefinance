<?php

namespace App\Models;

use App\Models\Concerns\HasLock;
use App\Services\OfficeLocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/** A paper written inside the system: a document of the office, or a request from one department to another. */
class OfficePaper extends Model
{
    use HasLock;

    public const DOCUMENT = 'document';

    public const REQUEST = 'request';

    public const DRAFT = 'Draft';

    public const WAITING = 'Waiting';

    public const APPROVED = 'Approved';

    public const REFUSED = 'Refused';

    public const CANCELLED = 'Cancelled';

    public const HANDLED = 'Done';

    /** Who sees it before it is sent: key => words. */
    public const SHARED = ['me' => 'Only me', 'department' => 'My department reads it', 'department_write' => 'My department writes in it too', 'all' => 'All staff read it'];

    /** A picture that stands in the text; it is no attachment. */
    public const PICTURE = 'Picture in the text';

    public const PASSPORT = 'Passport photo';

    /** What can be attached, and asked for before the paper is sent. */
    public const ATTACHMENTS = [self::PASSPORT, 'ID card, front', 'ID card, back', 'Quotation', 'Invoice', 'Receipt', 'Certificate', 'Medical certificate', 'Supporting letter', 'Contract', 'Budget', 'Report', 'Other'];

    public const SETTINGS = ['size' => 'A4', 'orientation' => 'portrait', 'top' => 20, 'right' => 20, 'bottom' => 20, 'left' => 25, 'font' => 'Poppins', 'points' => 11, 'spacing' => 1.5, 'letterhead' => true, 'header' => '', 'footer' => '', 'numbers' => 'of', 'watermark' => '', 'language' => 'auto'];

    /** Millimetres, standing. */
    public const SIZES = ['A4' => [210, 297], 'A5' => [148, 210], 'Letter' => [215.9, 279.4], 'Legal' => [215.9, 355.6]];

    public const FONTS = ['Poppins', 'Arial', 'Times New Roman', 'Courier New', 'DejaVu Sans'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::DRAFT, 'shared' => 'me', 'kind' => self::DOCUMENT, 'version' => 1, 'round' => 0];

    protected $casts = ['settings' => 'array', 'needs' => 'array', 'version' => 'integer', 'round' => 'integer', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'handled_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    /** @return BelongsTo<Department, $this> */
    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    /** @return BelongsTo<OfficeFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'office_file_id');
    }

    /** @return HasMany<OfficePaperStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(OfficePaperStep::class)->orderBy('round')->orderBy('position');
    }

    /** @return HasMany<OfficePaperVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(OfficePaperVersion::class)->latest('id');
    }

    /** @return MorphMany<Document, $this> Everything kept with it, also the pictures in the text. */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->oldest('id');
    }

    /** @return MorphMany<Document, $this> */
    public function attachments(): MorphMany
    {
        return $this->documents()->where('type', '!=', self::PICTURE);
    }

    /** @return array<string, mixed> */
    public function look(): array
    {
        return array_merge(self::SETTINGS, $this->settings ?? []);
    }

    /** @return Collection<int, OfficePaperStep> The stages of the round that counts now. */
    public function stages(): Collection
    {
        return $this->steps->where('round', $this->round)->values();
    }

    public function stageNow(): ?OfficePaperStep
    {
        return $this->status === self::WAITING ? $this->stages()->first(fn (OfficePaperStep $step) => $step->status === OfficePaperStep::WAITING) : null;
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isAgreed(): bool
    {
        return in_array($this->status, [self::APPROVED, self::HANDLED], true);
    }

    /** Whether whoever wrote it put their signature among the words. */
    public function hasInk(): bool
    {
        return str_contains((string) $this->html, "/office-files/written/{$this->id}/ink\"");
    }

    /** The signature that stands among the words: the one it was sent with, and while it is a draft only for its author. */
    public function inkFor(?User $viewer): ?string
    {
        return $this->isDraft()
            ? ($viewer?->id === $this->author_id ? $viewer?->signature_path : null)
            : $this->stages()->first(fn (OfficePaperStep $step): bool => $step->position === 0 && $step->status === OfficePaperStep::SIGNED)?->signature_path;
    }

    /** What was asked to be attached and is not there yet. @return list<string> */
    public function missing(): array
    {
        return array_values(array_diff($this->needs ?? [], $this->attachments->pluck('type')->all()));
    }

    /** What each signature stands under. If one word, picture or attachment changes, so does this. */
    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            $this->institution_id, $this->number, $this->title, (string) $this->html, array_diff_key($this->look(), ['language' => 1]), $this->from_department_id, $this->to_department_id,
            $this->documents()->get(['id', 'type', 'name', 'path', 'size'])->map(fn (Document $one) => [$one->id, $one->type, $one->name, $one->path, $one->size])->all(),
        ]));
    }

    /** Whether the words are still those that were signed. */
    public function isUntouched(): bool
    {
        $signed = $this->stages()->where('status', OfficePaperStep::SIGNED);
        $now = $this->fingerprint();

        return $signed->isNotEmpty() && $signed->every(fn (OfficePaperStep $step) => hash_equals((string) $step->seal, $now));
    }

    public function opensFor(User $user): bool
    {
        if ($this->institution_id !== $user->institution_id) {
            return false;
        }
        if ($this->author_id === $user->id || $this->steps->contains('user_id', $user->id) || $this->shared === 'all') {
            return true;
        }
        $departments = $user->departmentIds();
        if (str_starts_with($this->shared, 'department') && in_array($this->from_department_id, $departments, true)) {
            return true;
        }

        // A draft is nobody else's; the department that is asked sees it once it is agreed to.
        return match (true) {
            $this->isDraft() && $this->round === 0 => false,
            $user->can('files.manage'), $user->isAuditor() => true,
            default => $this->isAgreed() && in_array($this->to_department_id, $departments, true),
        };
    }

    public function mayWrite(User $user): bool
    {
        return $this->isDraft() && ! $user->isAuditor()
            && ($this->author_id === $user->id || ($this->shared === 'department_write' && in_array($this->from_department_id, $user->departmentIds(), true)));
    }

    /** People of the department that was asked say when it is done. */
    public function mayHandle(User $user): bool
    {
        return $this->status === self::APPROVED && $this->to_department_id !== null && ! $user->isAuditor() && ($user->can('files.manage') || in_array($this->to_department_id, $user->departmentIds(), true));
    }

    /** @param  Builder<self>  $query */
    public function scopeOpenTo(Builder $query, User $user): void
    {
        $departments = $user->departmentIds();
        $query->where(function (Builder $any) use ($user, $departments): void {
            $any->where('author_id', $user->id)->orWhere('shared', 'all')->orWhereHas('steps', fn (Builder $step) => $step->where('user_id', $user->id))
                ->orWhere(fn (Builder $own) => $own->where('shared', 'like', 'department%')->whereIn('from_department_id', $departments));
            if ($user->can('files.manage') || $user->isAuditor()) {
                $any->orWhere('status', '!=', self::DRAFT)->orWhere('round', '>', 0);
            } else {
                $any->orWhere(fn (Builder $asked) => $asked->whereIn('status', [self::APPROVED, self::HANDLED])->whereIn('to_department_id', $departments));
            }
        });
    }

    /** @param  Builder<self>  $query Without those a code still hides. */
    public function scopeNotClosed(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->whereNull('lock_code')->orWhereIn('id', app(OfficeLocks::class)->opened('paper')));
    }

    /** @param  Builder<self>  $query Those whose next signature is that of this person. */
    public function scopeWaitingFor(Builder $query, User $user): void
    {
        $query->where('status', self::WAITING)->whereHas('steps', fn (Builder $step) => $step->where('user_id', $user->id)->where('status', OfficePaperStep::WAITING)->whereNotNull('began_at'));
    }

    public function icon(): string
    {
        return $this->kind === self::REQUEST ? 'ph-hand-arrow-up' : 'ph-file-text';
    }

    /** @return array{0: string, 1: string} */
    public function state(): array
    {
        return match ($this->status) {
            self::WAITING => ['blue', 'Waits for approval'],
            self::APPROVED => ['green', $this->to_department_id ? 'Approved, to be done' : 'Approved'],
            self::HANDLED => ['green', 'Done'],
            self::REFUSED => ['red', 'Refused'],
            self::CANCELLED => ['gray', 'Withdrawn'],
            default => $this->round > 0 ? ['amber', 'To be changed'] : ['gray', 'Draft'],
        };
    }
}
