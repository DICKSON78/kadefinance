<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\Institution;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\OfficePaperStep;
use App\Models\OfficePaperVersion;
use App\Models\User;
use App\Support\Pictures;
use App\Support\SafeHtml;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Papers written in the office: saved as somebody writes, sent from hand to hand for signatures, and kept as they were signed.
 * What is not allowed is a \DomainException.
 */
class OfficePapers
{
    /** An older state is kept at most this often while somebody writes. */
    private const KEEP_EVERY = 10;

    private const MOST_VERSIONS = 60;

    public function __construct(private readonly Alerts $alerts, private readonly Stamp $stamp, private readonly OfficeFiles $office) {}

    /** @param  array<string, mixed>  $about */
    public function begin(int $institutionId, User $author, string $template, array $about = []): OfficePaper
    {
        $start = config("office_papers.{$template}") ?? config('office_papers.blank');
        $kind = $about['kind'] ?? $start['kind'];
        $from = Department::find($about['from_department_id'] ?? null) ?? Department::find($author->departmentIds()[0] ?? null);
        $to = Department::with('head')->find($about['to_department_id'] ?? null);
        $fill = [
            'name' => $author->name, 'title' => $author->signature_title ?: ($author->roles->first()->name ?? ''), 'department' => $from->name ?? '…', 'to' => $to->name ?? '…', 'head' => $to?->head->name ?? '…',
            'institution' => (string) Institution::find($institutionId)?->name, 'date' => today()->format('d/m/Y'),
        ];
        $html = (string) preg_replace_callback('/\{([a-z]+)\}/', fn (array $match): string => e($fill[$match[1]] ?? $match[0]), $about['html'] ?? $start['html']);

        $paper = DB::transaction(function () use ($institutionId, $author, $about, $kind, $start, $html, $from, $to): OfficePaper {
            // Under a lock, so that two papers never get the same number.
            Institution::whereKey($institutionId)->lockForUpdate()->first();
            $mark = ($kind === OfficePaper::REQUEST ? 'REQ-' : 'DOC-').CarbonImmutable::now()->format('Y').'-';
            $last = (int) Str::afterLast((string) OfficePaper::withoutGlobalScopes()->where('institution_id', $institutionId)->where('number', 'like', $mark.'%')->orderByDesc('id')->value('number'), '-');

            return OfficePaper::create([
                'institution_id' => $institutionId, 'number' => $mark.sprintf('%04d', $last + 1), 'kind' => $kind, 'title' => $about['title'] ?? $start['title'], 'html' => $html, 'words' => $this->words($html),
                'settings' => array_merge(OfficePaper::SETTINGS, ['language' => $start['lang'] ?? 'auto'], $start['settings'] ?? [], $about['settings'] ?? []), 'needs' => $about['needs'] ?? $start['needs'] ?? [],
                'author_id' => $author->id, 'saved_by' => $author->id, 'from_department_id' => $from?->id, 'to_department_id' => $kind === OfficePaper::REQUEST ? $to?->id : null, 'shared' => 'me',
            ]);
        });
        AuditLog::record('CREATE', $paper, $paper->number, 'Began to write '.$paper->publicName());

        return $paper;
    }

    /**
     * Saves what is on the page. Given the version somebody began from, a newer one of somebody else is not written over.
     *
     * @param  array{title: string, html: ?string, settings?: array<string, mixed>}  $values
     */
    public function save(OfficePaper $paper, User $by, int $version, array $values): OfficePaper
    {
        return DB::transaction(function () use ($paper, $by, $version, $values): OfficePaper {
            $paper->setRawAttributes(OfficePaper::whereKey($paper->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            $this->ensureDraft($paper);
            if ($paper->version !== $version) {
                throw new PaperChanged($paper);
            }
            $html = SafeHtml::paper((string) $values['html'], $paper->id);
            if ($paper->author_id !== $by->id && ! $paper->hasInk()) {
                // Nobody else puts the signature of the author on the paper.
                $html = (string) preg_replace('#<img[^>]*/ink"[^>]*>#', '', $html);
            }
            $settings = array_merge($paper->look(), array_intersect_key($values['settings'] ?? [], OfficePaper::SETTINGS));
            $paper->fill(['title' => $values['title'], 'html' => $html, 'settings' => $settings]);
            if (! $paper->isDirty(['title', 'html', 'settings'])) {
                return $paper;
            }
            $this->keepBefore($paper, $by);
            $paper->fill(['words' => $this->words($html), 'version' => $version + 1, 'saved_by' => $by->id])->save();

            return $paper;
        });
    }

    /** @return Collection<int, array{user: User, as: string}> Who signs when nobody chooses: the head of one's own department, of the one that is asked, and a director. */
    public function usualWay(OfficePaper $paper): Collection
    {
        $own = $paper->fromDepartment?->head;
        $asked = $paper->toDepartment?->head;
        $director = $this->mayApprove($paper)->first(fn (User $user): bool => in_array('director', $user->roleCodes(), true));

        return collect([
            $own ? ['user' => $own, 'as' => 'Head of '.$paper->fromDepartment->name] : null,
            $asked ? ['user' => $asked, 'as' => 'Head of '.$paper->toDepartment->name] : null,
            $director ? ['user' => $director, 'as' => 'Director'] : null,
        ])->filter(fn (?array $one): bool => $one !== null && $one['user']->is_active && $one['user']->id !== $paper->author_id)->unique(fn (array $one): int => $one['user']->id)->values();
    }

    /** @return Collection<int, User> */
    public function mayApprove(OfficePaper $paper): Collection
    {
        return User::with('roles')->where('institution_id', $paper->institution_id)->where('is_active', true)->whereKeyNot($paper->author_id)->orderBy('name')->get()->reject(fn (User $user): bool => $user->isAuditor())->values();
    }

    /**
     * The author signs, and it goes to the first of those who have to agree.
     *
     * @param  list<int>  $people  In the order they sign.
     */
    public function send(OfficePaper $paper, User $author, array $people, ?string $seen = null): void
    {
        $paper = DB::transaction(function () use ($paper, $author, $people, $seen): OfficePaper {
            $paper->setRawAttributes(OfficePaper::whereKey($paper->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            $paper->unsetRelations();
            $this->ensureDraft($paper);
            if ($paper->author_id !== $author->id) {
                throw new \DomainException('Whoever began the paper signs and sends it.');
            }
            if (trim(SafeHtml::text((string) $paper->html)) === '') {
                throw new \DomainException('There is nothing on the paper yet.');
            }
            if ($paper->kind === OfficePaper::REQUEST && ! $paper->to_department_id) {
                throw new \DomainException('Choose the department that is asked.');
            }
            if ($paper->toDepartment && ! $paper->toDepartment->head?->is_active) {
                throw new \DomainException("{$paper->toDepartment->name} has no head yet, so nobody there can agree. A director chooses one under Departments.");
            }
            if ($missing = $paper->missing()) {
                throw new \DomainException('Attach these first: '.implode(', ', $missing).'.');
            }
            $this->ensureSeen($paper, $seen);
            $this->ensureInk($author);

            $allowed = $this->mayApprove($paper)->keyBy('id');
            $people = array_values(array_unique(array_map('intval', $people)));
            if ($people === [] || array_diff($people, $allowed->keys()->all()) !== []) {
                throw new \DomainException('Choose who has to agree: colleagues who work here, not yourself and not an auditor.');
            }
            $head = $paper->toDepartment?->head_id;
            if ($head && $head !== $author->id && ! in_array($head, $people, true)) {
                throw new \DomainException("{$allowed[$head]->name} heads {$paper->toDepartment->name}, so they have to be among those who agree.");
            }
            $names = $this->usualWay($paper)->mapWithKeys(fn (array $one): array => [$one['user']->id => $one['as']]);

            $now = now()->startOfSecond();
            $this->keep($paper, $author, 'Sent for approval');
            $paper->fill(['status' => OfficePaper::WAITING, 'round' => $paper->round + 1, 'sent_at' => $now, 'decided_at' => null])->save();
            $paper->steps()->create($this->ink($author) + ['institution_id' => $paper->institution_id, 'round' => $paper->round, 'position' => 0, 'as' => $paper->fromDepartment->name ?? null, 'status' => OfficePaperStep::SIGNED, 'began_at' => $now, 'decided_at' => $now, 'seal' => $paper->fingerprint()]);
            foreach ($people as $at => $id) {
                $paper->steps()->create(['institution_id' => $paper->institution_id, 'round' => $paper->round, 'position' => $at + 1, 'user_id' => $id, 'as' => $names[$id] ?? $allowed[$id]->roles->first()?->name, 'began_at' => $at === 0 ? $now : null]);
            }
            AuditLog::record('SIGN', $paper, $paper->number, "Signed by {$author->name} and sent to ".collect($people)->map(fn (int $id) => $allowed[$id]->name)->implode(', then '));

            return $paper->unsetRelation('steps');
        });
        $this->alerts->officePaperWaits($paper->stageNow());
    }

    /** @param  string  $seen  Fingerprint of what the signer had before their eyes. */
    public function approve(OfficePaper $paper, User $by, string $seen, ?string $note = null): void
    {
        [$paper, $next] = $this->decide($paper, $by, function (OfficePaper $paper, OfficePaperStep $step) use ($by, $seen, $note): ?OfficePaperStep {
            $this->ensureSeen($paper, $seen);
            $this->ensureInk($by);
            $now = now()->startOfSecond();
            $step->update($this->ink($by) + ['status' => OfficePaperStep::SIGNED, 'decided_at' => $now, 'note' => $note, 'seal' => $seen]);
            AuditLog::record('SIGN', $paper, $paper->number, "Approved and signed by {$by->name}".($note ? ": {$note}" : ''));
            $next = $paper->steps()->where('round', $paper->round)->where('status', OfficePaperStep::WAITING)->first();
            if ($next) {
                $next->update(['began_at' => $now]);
            } else {
                $paper->update(['status' => OfficePaper::APPROVED, 'decided_at' => $now, 'stamp_path' => $this->stamp->path($paper->institution, $now), 'seal' => $seen, 'check_code' => Str::upper(Str::random(12))]);
            }

            return $next;
        });
        $next ? $this->alerts->officePaperWaits($next) : $this->alerts->officePaperDecided($paper, $by);
    }

    /** The author changes it and sends it again; the reason stays beside the stage. */
    public function sendBack(OfficePaper $paper, User $by, string $note): void
    {
        $this->end($paper, $by, $note, OfficePaperStep::SENT_BACK, OfficePaper::DRAFT, 'Sent back');
    }

    public function refuse(OfficePaper $paper, User $by, string $note): void
    {
        $this->end($paper, $by, $note, OfficePaperStep::REFUSED, OfficePaper::REFUSED, 'Refused');
    }

    /** Somebody is away or has left: another person signs in their place. */
    public function passOn(OfficePaper $paper, User $by, User $to, string $reason): void
    {
        $step = DB::transaction(function () use ($paper, $by, $to, $reason): OfficePaperStep {
            $step = $this->stage($paper);
            if ($step->user_id !== $by->id && ! $by->can('files.manage')) {
                throw new \DomainException('Only whoever it waits for, or a director, gives it to another person.');
            }
            if (! $this->mayApprove($paper)->contains('id', $to->id) || $paper->steps()->where('round', $paper->round)->where('user_id', $to->id)->exists()) {
                throw new \DomainException($to->name.' cannot sign this: they wrote it, sign it already, or may not sign.');
            }
            $was = $step->user->name ?? 'somebody who left';
            $step->update(['user_id' => $to->id, 'note' => Str::limit("In place of {$was}: {$reason}", 990), 'began_at' => now()]);
            AuditLog::record('UPDATE', $paper, $paper->number, "{$by->name} gave the signature of {$was} to {$to->name}: {$reason}");

            return $step;
        });
        $this->alerts->officePaperWaits($step->setRelation('paper', $paper));
    }

    /** The author takes it back before anybody decided it. */
    public function withdraw(OfficePaper $paper, User $by, string $reason): void
    {
        DB::transaction(function () use ($paper, $by, $reason): void {
            $step = $this->stage($paper);
            if ($paper->author_id !== $by->id) {
                throw new \DomainException('Only whoever wrote it takes it back.');
            }
            $paper->steps()->where('round', $paper->round)->whereKeyNot($step->id)->where('status', OfficePaperStep::WAITING)->update(['status' => OfficePaperStep::NOT_REACHED]);
            $step->update(['status' => OfficePaperStep::NOT_REACHED, 'decided_at' => now(), 'note' => 'Taken back: '.Str::limit($reason, 900)]);
            $paper->update(['status' => OfficePaper::CANCELLED, 'decided_at' => now()]);
            AuditLog::record('CANCEL', $paper, $paper->number, 'Taken back by its author: '.$reason);
        });
    }

    /** The department that was asked has done it. */
    public function finish(OfficePaper $paper, User $by, string $note): void
    {
        DB::transaction(function () use ($paper, $by, $note): void {
            $paper->setRawAttributes(OfficePaper::whereKey($paper->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            if ($paper->status !== OfficePaper::APPROVED) {
                throw new \DomainException('Only what was approved, and is not done yet, is marked as done.');
            }
            $paper->update(['status' => OfficePaper::HANDLED, 'handled_at' => now(), 'handled_by' => $by->id, 'handled_note' => $note]);
            AuditLog::record('UPDATE', $paper, $paper->number, 'Done: '.$note);
        });
        $this->alerts->officePaperDone($paper);
    }

    /** @param  list<UploadedFile>  $files */
    public function attach(OfficePaper $paper, array $files, string $type): void
    {
        $this->ensureDraft($paper);
        foreach ($files as $file) {
            $document = Document::attach($paper, $file, $type);
            AuditLog::record('DOCUMENT_ADD', $paper, $paper->number, "{$type} attached".($paper->isLocked() ? '' : ": {$document->name}"));
        }
        $paper->unsetRelation('attachments');
    }

    public function detach(OfficePaper $paper, Document $document): void
    {
        $this->ensureDraft($paper);
        $document->delete();
        AuditLog::record('DOCUMENT_DELETE', $paper, $paper->number, "{$document->type} taken off".($paper->isLocked() ? '' : ": {$document->name}"));
    }

    /** A picture in the text. Each is drawn anew, so nothing that was hidden in the file stays. */
    public function picture(OfficePaper $paper, UploadedFile|string $file, bool $isPassport = false, string $name = 'Picture'): Document
    {
        $this->ensureDraft($paper);
        // Each has a folder of its own: the same picture twice must not disappear when one of them does.
        $folder = 'documents/'.$paper->institution_id.'/papers/'.$paper->id.'/'.Str::lower(Str::random(10));
        [$path, $size] = Pictures::forPaper($file instanceof UploadedFile ? (string) $file->getContent() : $file, $folder, $isPassport);

        return $paper->documents()->create(['institution_id' => $paper->institution_id, 'type' => $isPassport ? OfficePaper::PASSPORT : OfficePaper::PICTURE, 'name' => Str::limit($file instanceof UploadedFile ? $file->getClientOriginalName() : $name, 200), 'path' => $path, 'size' => $size, 'created_by' => auth()->id()]);
    }

    /** The same words in a new paper, without signatures and attachments. */
    public function copy(OfficePaper $of, User $by): OfficePaper
    {
        $paper = $this->begin($of->institution_id, $by, 'blank', [
            'kind' => $of->kind, 'title' => Str::limit('Copy of '.$of->title, 195), 'html' => '', 'settings' => $of->look(), 'needs' => $of->needs ?? [], 'to_department_id' => $of->to_department_id,
        ]);
        $new = [];
        foreach ($of->documents()->get() as $picture) {
            if (str_contains((string) $of->html, "/pictures/{$picture->id}\"") && Storage::disk('local')->exists($picture->path)) {
                $new["/office-files/written/{$of->id}/pictures/{$picture->id}\""] = '/office-files/written/'.$paper->id.'/pictures/'.$this->picture($paper, (string) Storage::disk('local')->get($picture->path), $picture->type === OfficePaper::PASSPORT, $picture->name)->id.'"';
            }
        }
        $html = (string) preg_replace('#src="https?://[^/"]+/#', 'src="/', (string) $of->html);
        $paper->update(['html' => SafeHtml::paper(strtr($html, $new), $paper->id), 'words' => $of->words]);
        if ($of->lock_code) {
            // A copy of something secret is as secret.
            $paper->forceFill(['lock_code' => $of->lock_code, 'locked_by' => $of->locked_by])->save();
        }

        return $paper;
    }

    public function restore(OfficePaper $paper, OfficePaperVersion $version, User $by): void
    {
        DB::transaction(function () use ($paper, $version, $by): void {
            $paper->setRawAttributes(OfficePaper::whereKey($paper->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            $this->ensureDraft($paper);
            $this->keep($paper, $by, 'Before going back to version '.$version->version);
            $paper->update(['title' => $version->title, 'html' => $version->html, 'settings' => $version->settings, 'words' => $version->words, 'version' => $paper->version + 1, 'saved_by' => $by->id]);
            AuditLog::record('UPDATE', $paper, $paper->number, 'Went back to version '.$version->version);
        });
    }

    /** Puts the PDF into a cabinet, where it is followed like any other file. */
    public function keepInCabinet(OfficePaper $paper, User $by, OfficeCabinet $cabinet, string $kind): OfficeFile
    {
        if ($paper->office_file_id && $paper->file) {
            throw new \DomainException($paper->file->number.' holds this paper already.');
        }
        if ($paper->status === OfficePaper::WAITING) {
            throw new \DomainException('It still waits for signatures. Put it in the cabinet once it is decided.');
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'paper');
        try {
            file_put_contents($path, app(PaperSheet::class)->pdf($paper));
            $file = $this->office->put($paper->institution_id, $by, [
                'office_cabinet_id' => $cabinet->id, 'kind' => $kind, 'title' => $paper->title, 'dated_on' => ($paper->decided_at ?? today())->toDateString(), 'owner_id' => $paper->author_id, 'is_secret' => $paper->isLocked(),
                'notes' => 'Written in FedhaDesk as '.$paper->number.'.', 'lock_code' => $paper->lock_code, 'locked_by' => $paper->locked_by,
            ], [new UploadedFile($path, $paper->number.'.pdf', 'application/pdf', null, true)], $paper->isAgreed() ? 'Signed copy' : 'Draft');
        } finally {
            @unlink($path);
        }
        $paper->update(['office_file_id' => $file->id]);

        return $file;
    }

    /** Only a draft that was never sent goes away; what somebody signed is kept. */
    public function delete(OfficePaper $paper): void
    {
        if (! $paper->isDraft() || $paper->round > 0) {
            throw new \DomainException('This was sent and signed, so it is kept. Take it back instead.');
        }
        DB::transaction(function () use ($paper): void {
            $paper->documents->each->delete();
            $paper->delete();
            AuditLog::record('DELETE', $paper, $paper->number, 'Draft deleted: '.$paper->publicName());
        });
    }

    /** @return Collection<int, OfficePaperStep> Signatures that stand still for two days or more; told every second day. */
    public function standing(): Collection
    {
        return OfficePaperStep::withoutGlobalScopes()->with(['paper' => fn ($query) => $query->withoutGlobalScopes()])->where('status', OfficePaperStep::WAITING)->whereNotNull('began_at')->where('began_at', '<', now()->subDays(2))->get()
            ->filter(fn (OfficePaperStep $step): bool => $step->paper?->status === OfficePaper::WAITING && (int) $step->began_at->diffInDays(now()) % 2 === 0)->values();
    }

    private function end(OfficePaper $paper, User $by, string $note, string $as, string $status, string $word): void
    {
        [$paper] = $this->decide($paper, $by, function (OfficePaper $paper, OfficePaperStep $step) use ($by, $note, $as, $status, $word): null {
            $step->update(['status' => $as, 'decided_at' => now(), 'note' => $note, 'name' => $by->name, 'title' => $this->titleOf($by), 'seal' => $paper->fingerprint()]);
            $paper->steps()->where('round', $paper->round)->where('status', OfficePaperStep::WAITING)->update(['status' => OfficePaperStep::NOT_REACHED]);
            $paper->update(['status' => $status, 'decided_at' => $status === OfficePaper::DRAFT ? null : now()]);
            AuditLog::record('REJECT', $paper, $paper->number, "{$word} by {$by->name}: {$note}");

            return null;
        });
        $this->alerts->officePaperDecided($paper, $by, $note);
    }

    /**
     * @param  \Closure(OfficePaper, OfficePaperStep): ?OfficePaperStep  $do
     * @return array{0: OfficePaper, 1: ?OfficePaperStep}
     */
    private function decide(OfficePaper $paper, User $by, \Closure $do): array
    {
        return DB::transaction(function () use ($paper, $by, $do): array {
            $step = $this->stage($paper);
            if ($step->user_id !== $by->id) {
                throw new \DomainException('It does not wait for you now. '.($step->user->name ?? 'Somebody else').' signs first.');
            }
            $next = $do($paper, $step);

            return [$paper->unsetRelation('steps'), $next?->setRelation('paper', $paper)];
        });
    }

    /** The stage it stands at, with the paper locked so that two do not decide at once. */
    private function stage(OfficePaper $paper): OfficePaperStep
    {
        $paper->setRawAttributes(OfficePaper::whereKey($paper->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
        $paper->unsetRelation('steps');

        return $paper->stageNow() ?? throw new \DomainException('This paper waits for no signature now.');
    }

    private function ensureDraft(OfficePaper $paper): void
    {
        if (! $paper->isDraft()) {
            throw new \DomainException('This paper was sent already, so its words and papers do not change any more.');
        }
    }

    private function ensureSeen(OfficePaper $paper, ?string $seen): void
    {
        if ($seen !== null && ! hash_equals($paper->fingerprint(), $seen)) {
            throw new \DomainException('The paper was changed after you opened it. Read it again, then sign.');
        }
    }

    private function ensureInk(User $user): void
    {
        if (blank($user->signature_path)) {
            throw new \DomainException('Put your signature in first: press My signature.');
        }
    }

    /** @return array<string, mixed> */
    private function ink(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'title' => $this->titleOf($user), 'signature_path' => $user->signature_path];
    }

    private function titleOf(User $user): ?string
    {
        return $user->signature_title ?: $user->roles->first()?->name;
    }

    private function words(string $html): int
    {
        return preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’\-]*/u', SafeHtml::text($html)) ?: 0;
    }

    /** Keeps how it stood before this save, when the last kept state is old enough or another person writes now. */
    private function keepBefore(OfficePaper $paper, User $by): void
    {
        $last = $paper->versions()->first();
        if (! $last || $last->created_at->lt(now()->subMinutes(self::KEEP_EVERY)) || $last->user_id !== $by->id) {
            $was = new OfficePaper;
            $was->setRawAttributes($paper->getRawOriginal(), true);
            $this->keep($was, User::find($was->saved_by) ?? $by, null);
        }
    }

    private function keep(OfficePaper $paper, User $by, ?string $why): void
    {
        $paper->versions()->create(['institution_id' => $paper->institution_id, 'version' => $paper->version, 'why' => $why, 'title' => $paper->title, 'html' => $paper->html, 'settings' => $paper->settings, 'words' => $paper->words, 'user_id' => $by->id]);
        // Those with a reason are never thrown away.
        $old = $paper->versions()->whereNull('why')->skip(self::MOST_VERSIONS)->take(100)->pluck('id');
        $old->isEmpty() || OfficePaperVersion::whereIn('id', $old)->delete();
    }
}
