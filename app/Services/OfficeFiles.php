<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Institution;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficeFileLoan;
use App\Models\OfficePaperStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Puts files in the cabinets of the office and follows them. What is not allowed is a \DomainException. */
class OfficeFiles
{
    /** What the scanned papers of a file are. */
    public const PAPERS = ['Signed copy', 'Renewal', 'Annex', 'Draft', 'Reply', 'Proof of delivery', 'Other'];

    public function __construct(private readonly Alerts $alerts) {}

    /** A new institution finds the usual cabinets ready. */
    public function begin(int $institutionId): void
    {
        if (OfficeCabinet::withoutGlobalScopes()->where('institution_id', $institutionId)->exists()) {
            return;
        }
        foreach (OfficeCabinet::FIRST as $place => [$name, $about, $icon, $roles]) {
            OfficeCabinet::firstOrCreate(['institution_id' => $institutionId, 'name' => $name], ['about' => $about, 'icon' => $icon, 'roles' => $roles, 'place' => $place]);
        }
    }

    /**
     * @param  array<string, mixed>  $about
     * @param  list<UploadedFile>  $papers
     */
    public function put(int $institutionId, User $by, array $about, array $papers = [], string $type = 'Signed copy'): OfficeFile
    {
        $file = DB::transaction(function () use ($institutionId, $by, $about): OfficeFile {
            // Under a lock, so that two files never get the same number.
            Institution::whereKey($institutionId)->lockForUpdate()->first();
            $year = CarbonImmutable::now()->format('Y');
            $last = (int) Str::afterLast((string) OfficeFile::withoutGlobalScopes()->where('institution_id', $institutionId)->where('number', 'like', "OF-{$year}-%")->orderByDesc('id')->value('number'), '-');
            $file = OfficeFile::create([...$about, 'institution_id' => $institutionId, 'created_by' => $by->id, 'number' => sprintf('OF-%s-%04d', $year, $last + 1)]);
            AuditLog::record('CREATE', $file, $file->number, 'Put in '.$file->cabinet->name.': '.$file->publicName());

            return $file;
        });
        $this->addPapers($file, $papers, $type);
        $this->alerts->officeFileGiven($file);

        return $file;
    }

    /** @param  array<string, mixed>  $about */
    public function change(OfficeFile $file, array $about): void
    {
        $file->update($about);
        if ($file->wasChanged()) {
            AuditLog::record('UPDATE', $file, $file->number, 'Changed '.$file->publicName().($file->isLocked() ? '' : AuditLog::changes($file)));
        }
        if ($file->wasChanged('owner_id')) {
            $this->alerts->officeFileGiven($file->refresh());
        }
    }

    /** Older papers stay under the newer ones. @param  list<UploadedFile>  $papers */
    public function addPapers(OfficeFile $file, array $papers, string $type): void
    {
        foreach ($papers as $paper) {
            $document = Document::attach($file, $paper, $type);
            AuditLog::record('DOCUMENT_ADD', $file, $file->number, "{$type} added".($file->isLocked() ? '' : ": {$document->name}"));
        }
    }

    public function answer(OfficeFile $file, string $words): void
    {
        if ($file->kind !== OfficeFile::LETTER_IN || $file->answered_at) {
            throw new \DomainException('Only a letter that came in and was not answered yet is answered.');
        }
        $file->update(['answered_at' => now(), 'answer' => $words]);
        AuditLog::record('UPDATE', $file, $file->number, 'Answered: '.$words);
    }

    /** The same contract goes on with new days. What it was before stays in the history. */
    public function renew(OfficeFile $file, CarbonImmutable $starts, CarbonImmutable $ends, ?float $amount): void
    {
        if (! in_array($file->kind, OfficeFile::RUNNING, true)) {
            throw new \DomainException('Only what runs from a day to a day is renewed.');
        }
        if ($ends->lte($starts) || ($file->ends_on && $ends->lte($file->ends_on))) {
            throw new \DomainException('The new last day comes after the first day, and after the last day it has now.');
        }
        $was = ($file->starts_on?->format('d M Y') ?? 'no first day').' to '.($file->ends_on?->format('d M Y') ?? 'no last day').($file->amount ? ', TZS '.number_format((float) $file->amount) : '');
        $file->update(['starts_on' => $starts, 'ends_on' => $ends, 'amount' => $amount ?? $file->amount, 'closed_at' => null, 'close_reason' => null]);
        AuditLog::record('UPDATE', $file, $file->number, 'Renewed until '.$ends->format('d M Y').'. Before it was '.$was);
    }

    public function close(OfficeFile $file, string $reason): void
    {
        if (! in_array($file->kind, OfficeFile::RUNNING, true) || $file->closed_at) {
            throw new \DomainException('This has ended already, or has no end.');
        }
        $file->update(['closed_at' => now(), 'close_reason' => $reason]);
        AuditLog::record('UPDATE', $file, $file->number, 'Ended: '.$reason);
    }

    /** Somebody takes the paper itself. One at a time has it. */
    public function take(OfficeFile $file, User $by, ?User $who, ?string $name, CarbonImmutable $backBy, ?string $reason): OfficeFileLoan
    {
        return DB::transaction(function () use ($file, $by, $who, $name, $backBy, $reason): OfficeFileLoan {
            OfficeFile::whereKey($file->id)->lockForUpdate()->first();
            if ($has = $file->loans()->out()->first()) {
                throw new \DomainException("{$has->name} has this paper since {$has->taken_at->format('d M Y')}. It comes back first.");
            }
            $loan = $file->loans()->create(['institution_id' => $file->institution_id, 'user_id' => $who?->id, 'name' => $who->name ?? $name, 'reason' => $reason, 'taken_at' => now(), 'back_by' => $backBy, 'given_by' => $by->id]);
            AuditLog::record('UPDATE', $file, $file->number, "{$loan->name} took the paper, to bring it back by {$backBy->format('d M Y')}".($reason ? ": {$reason}" : ''));

            return $loan;
        });
    }

    public function giveBack(OfficeFileLoan $loan): void
    {
        if ($loan->returned_at) {
            throw new \DomainException('This paper is back already.');
        }
        $loan->update(['returned_at' => now()]);
        AuditLog::record('UPDATE', $loan->file, $loan->file->number, "{$loan->name} brought the paper back");
    }

    public function remove(OfficeFile $file, User $by, string $reason): void
    {
        if ($file->loans()->out()->exists()) {
            throw new \DomainException('Somebody still has the paper. It comes back first.');
        }
        $file->update(['deleted_by' => $by->id, 'delete_reason' => $reason]);
        $file->delete();
        AuditLog::record('DELETE', $file, $file->number, 'Put in the bin: '.$reason);
    }

    public function restore(OfficeFile $file): void
    {
        $file->restore();
        $file->update(['deleted_by' => null, 'delete_reason' => null]);
        AuditLog::record('UPDATE', $file, $file->number, 'Taken out of the bin');
    }

    /** For good, with its scanned papers. Never before the day until which it has to be kept. */
    public function destroy(OfficeFile $file): void
    {
        if (! $file->trashed()) {
            throw new \DomainException('It goes to the bin first.');
        }
        if ($file->keep_until?->gte(today())) {
            throw new \DomainException('This has to be kept until '.$file->keep_until->format('d M Y').'.');
        }
        $many = DB::transaction(function () use ($file): int {
            $count = $file->documents()->count();
            $file->documents->each->delete();
            $file->forceDelete();

            return $count;
        });
        AuditLog::record('DELETE', $file, $file->number, "Deleted for good: {$file->publicName()}, with {$many} scanned papers");
    }

    /** Who opened a secret file, once an hour for each person. */
    public function noteOpened(OfficeFile $file, User $by): void
    {
        if ($file->is_secret && Cache::add("office-opened:{$file->id}:{$by->id}", true, now()->addHour())) {
            AuditLog::record('DOCUMENT_OPEN', $file, $file->number, 'Secret file opened: '.$file->publicName());
        }
    }

    /** Every morning: what ends, letters that wait for an answer, and papers that did not come back. */
    public function remindAll(): int
    {
        $told = 0;
        $on = fn (array $days): array => array_map(fn (int $day): string => today()->addDays($day)->toDateString(), $days);
        $files = fn () => OfficeFile::withoutGlobalScopes()->whereNull('deleted_at');

        $ending = $files()->whereNull('closed_at')->where(fn ($any) => collect($on([60, 30, 14, 7, 0]))->each(fn (string $day) => $any->orWhereDate('ends_on', $day)))->get();
        $ending->each(fn (OfficeFile $file) => $this->alerts->officeFileEnds($file));
        $waiting = $files()->where('kind', OfficeFile::LETTER_IN)->whereNull('answered_at')->where(fn ($any) => collect($on([3, 1, 0, -1, -7]))->each(fn (string $day) => $any->orWhereDate('answer_by', $day)))->get();
        $waiting->each(fn (OfficeFile $file) => $this->alerts->officeLetterWaits($file));
        $late = OfficeFileLoan::withoutGlobalScopes()->whereNull('returned_at')->where(fn ($any) => collect($on([-1, -7, -30]))->each(fn (string $day) => $any->orWhereDate('back_by', $day)))->get();
        $late->each(fn (OfficeFileLoan $loan) => $this->alerts->officePaperLate($loan));
        $standing = app(OfficePapers::class)->standing();
        $standing->each(fn (OfficePaperStep $step) => $this->alerts->officePaperWaits($step));
        $told += $standing->count() + $ending->count() + $waiting->count() + $late->count();

        return $told;
    }
}
