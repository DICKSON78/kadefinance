<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\OfficePaperStep;
use App\Models\OfficePaperVersion;
use App\Models\User;
use App\Services\OfficeLocks;
use App\Services\OfficePapers;
use App\Services\PaperChanged;
use App\Services\PaperSheet;
use App\Services\Stamp;
use App\Support\Docx;
use App\Support\Pictures;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Papers written inside the office, and requests that go from department to department. */
class OfficePaperController extends Controller
{
    public function __construct(private readonly OfficePapers $papers, private readonly PaperSheet $sheet) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $show = in_array($request->query('show'), ['shared', 'decided'], true) ? $request->query('show') : 'mine';
        $papers = fn (): Builder => OfficePaper::query()->openTo($user)->where('kind', OfficePaper::DOCUMENT);
        $mine = fn (): Builder => $papers()->where('author_id', $user->id);

        return view('files.written.index', $this->forStart($user) + [
            'show' => $show,
            'papers' => $this->hidden($request, $papers())->with(['author', 'fromDepartment', 'steps.user'])
                ->when($show === 'mine', fn (Builder $query) => $query->where('author_id', $user->id))->when($show === 'shared', fn (Builder $query) => $query->where('author_id', '!=', $user->id))
                ->when($show === 'decided', fn (Builder $query) => $query->whereIn('status', [OfficePaper::APPROVED, OfficePaper::HANDLED, OfficePaper::REFUSED]))->latest('updated_at')->listing(),
            'cards' => [
                ['ph-file-text', 'Written by you', number_format($mine()->count()), number_format($mine()->where('updated_at', '>=', now()->startOfWeek())->count()).' touched this week'],
                ['ph-pencil-simple-line', 'Drafts', number_format($mine()->where('status', OfficePaper::DRAFT)->count()), 'Yours, not sent to anybody'],
                ['ph-signature', 'With others', number_format($mine()->where('status', OfficePaper::WAITING)->count()), 'Wait for a signature'],
                ['ph-seal-check', 'Approved', number_format($papers()->whereIn('status', [OfficePaper::APPROVED, OfficePaper::HANDLED])->count()), 'Signed, with a code to check them'],
            ],
        ]);
    }

    /** What one department asks of another: where each stands, and with whom. */
    public function requests(Request $request): View
    {
        $user = $request->user();
        $waiting = OfficePaper::query()->waitingFor($user)->count();
        $tabs = ['sign', 'mine', 'department', 'all'];
        $show = in_array($request->query('show'), $tabs, true) ? $request->query('show') : ($waiting ? 'sign' : 'mine');
        $papers = fn (): Builder => OfficePaper::query()->openTo($user)->where('kind', OfficePaper::REQUEST);
        $ours = fn (): Builder => $papers()->whereIn('to_department_id', $user->departmentIds());
        // What waits for a signature may be a document as well as a request.
        $rows = $show === 'sign' ? OfficePaper::query()->waitingFor($user) : $papers();

        return view('files.written.requests', $this->forStart($user) + [
            'show' => $show, 'waiting' => $waiting, 'hasDepartments' => Department::query()->exists(),
            'papers' => $this->hidden($request, $rows)->with(['author', 'fromDepartment', 'toDepartment', 'steps.user'])
                ->when($show === 'mine', fn (Builder $query) => $query->where('author_id', $user->id))->when($show === 'department', fn (Builder $query) => $query->whereIn('to_department_id', $user->departmentIds())->whereIn('status', [OfficePaper::APPROVED, OfficePaper::HANDLED]))
                ->latest('updated_at')->listing(),
            'cards' => [
                ['ph-signature', 'Wait for you', number_format($waiting), 'Your signature is next'],
                ['ph-hourglass-medium', 'On the way', number_format($papers()->where('status', OfficePaper::WAITING)->count()), number_format($papers()->where('status', OfficePaper::WAITING)->where('sent_at', '<', now()->subDays(3))->count()).' for more than three days'],
                ['ph-hand-arrow-up', 'To be done by you', number_format($ours()->where('status', OfficePaper::APPROVED)->count()), 'Approved, asked of your department'],
                ['ph-check-circle', 'Done', number_format($papers()->where('status', OfficePaper::HANDLED)->count()), number_format($papers()->where('status', OfficePaper::REFUSED)->count()).' refused'],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'template' => ['required', Rule::in(array_keys(config('office_papers')))], 'title' => ['nullable', 'string', 'max:200'],
            'from_department_id' => ['nullable', 'integer', Tenant::exists('departments')], 'to_department_id' => ['nullable', 'integer', Tenant::exists('departments')],
        ]);
        $paper = $this->papers->begin(Tenant::require(), $request->user(), $data['template'], array_filter($data));

        return redirect()->route('files.written.edit', $paper);
    }

    /** Opens a file of Word in the editor. */
    public function open(Request $request): RedirectResponse
    {
        $file = $request->validate(['word' => ['required', 'file', 'extensions:docx', 'max:'.Document::maxKilobytes(true)]], ['word.extensions' => 'Choose a Word file that ends with .docx. An older .doc is saved as .docx in Word first.'])['word'];
        $user = $request->user();
        $paper = $this->papers->begin(Tenant::require(), $user, 'blank', ['title' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 195) ?: 'Document']);
        try {
            $read = Docx::read($file->getRealPath(), fn (string $picture): ?string => rescue(fn () => $this->address($paper, $this->papers->picture($paper, $picture)), report: false));
        } catch (\DomainException $e) {
            $this->papers->delete($paper);

            return back()->withErrors(['word' => $e->getMessage()]);
        }
        $this->papers->save($paper, $user, $paper->version, ['title' => $paper->title, 'html' => $read['html'], 'settings' => $this->settings($read['settings'])]);

        return redirect()->route('files.written.edit', $paper);
    }

    public function show(Request $request, OfficePaper $paper): View|RedirectResponse
    {
        $user = $request->user();
        if ($closed = $this->closed($request, $paper)) {
            return $closed;
        }
        $paper->load(['author', 'institution', 'fromDepartment', 'toDepartment', 'steps.user', 'attachments.author', 'handler', 'file', 'locker']);
        $stage = $paper->stageNow();

        return view('files.written.show', [
            'paper' => $paper, 'stage' => $stage, 'isMyTurn' => $stage?->user_id === $user->id, 'mayWrite' => $paper->mayWrite($user), 'isAuthor' => $paper->author_id === $user->id, 'manages' => $user->can('files.manage'),
            'mayHandle' => $paper->mayHandle($user), 'seen' => $paper->fingerprint(), 'isUntouched' => $paper->round === 0 || $paper->isDraft() || $paper->isUntouched(), 'head' => Stamp::letterhead($paper->institution_id),
            'others' => $stage ? $this->papers->mayApprove($paper)->whereNotIn('id', $paper->stages()->pluck('user_id')) : collect(),
            'cabinets' => OfficeCabinet::query()->openTo($user)->orderBy('place')->orderBy('name')->get(['id', 'name', 'icon']),
            'history' => AuditLog::query()->where('entity_type', 'OfficePaper')->where('entity_id', $paper->id)->with('user')->latest('id')->limit(30)->get(),
        ]);
    }

    public function edit(Request $request, OfficePaper $paper): View|RedirectResponse
    {
        if ($closed = $this->closed($request, $paper)) {
            return $closed;
        }
        if (! $paper->mayWrite($request->user())) {
            return redirect()->route('files.written.show', $paper);
        }
        $paper->load(['author', 'institution', 'fromDepartment', 'toDepartment.head', 'attachments']);
        $last = $paper->steps()->where('status', OfficePaperStep::SENT_BACK)->latest('id')->first();

        return view('files.written.edit', [
            'paper' => $paper, 'look' => $paper->look(), 'head' => Stamp::letterhead($paper->institution_id), 'isAuthor' => $paper->author_id === $request->user()->id, 'sentBack' => $last?->round === $paper->round ? $last : null,
            'departments' => Department::with('head')->orderBy('name')->get(), 'people' => $this->papers->mayApprove($paper), 'way' => $this->papers->usualWay($paper), 'seen' => $paper->fingerprint(),
            'cabinets' => OfficeCabinet::query()->openTo($request->user())->orderBy('place')->orderBy('name')->get(['id', 'name', 'icon']),
        ]);
    }

    /** Saved by itself while somebody writes. */
    public function update(Request $request, OfficePaper $paper): JsonResponse
    {
        $this->mustWrite($request, $paper);
        app(OfficeLocks::class)->goOn($paper);
        $data = $request->validate(['version' => ['required', 'integer'], 'title' => ['required', 'string', 'max:200'], 'html' => ['nullable', 'string', 'max:3000000'], 'settings' => ['nullable', 'array']]);
        try {
            $paper = $this->papers->save($paper, $request->user(), $data['version'], ['title' => $data['title'], 'html' => $data['html'] ?? '', 'settings' => $this->settings($data['settings'] ?? [])]);
        } catch (PaperChanged $e) {
            return response()->json(['message' => (User::find($e->paper->saved_by)->name ?? 'Somebody else').' saved this paper after you opened it.'], 409);
        }

        return response()->json(['version' => $paper->version, 'words' => $paper->words, 'saved' => now()->format('H:i'), 'seen' => $paper->fingerprint()]);
    }

    /** What stands beside the words: departments, who reads it, and what has to be attached. */
    public function about(Request $request, OfficePaper $paper): JsonResponse
    {
        $this->mustWrite($request, $paper);
        abort_unless($paper->author_id === $request->user()->id, 403, 'Only whoever began the paper changes this.');
        $data = $request->validate([
            'from_department_id' => ['nullable', 'integer', Tenant::exists('departments')], 'to_department_id' => ['nullable', 'integer', Tenant::exists('departments')],
            'shared' => ['required', Rule::in(array_keys(OfficePaper::SHARED))], 'needs' => ['nullable', 'array'], 'needs.*' => [Rule::in(OfficePaper::ATTACHMENTS)],
        ]);
        $paper->update(['from_department_id' => $data['from_department_id'] ?? null, 'to_department_id' => $data['to_department_id'] ?? null, 'kind' => $paper->round === 0 && ($data['to_department_id'] ?? null) && str_starts_with($paper->number, 'REQ') ? OfficePaper::REQUEST : $paper->kind, 'shared' => $data['shared'], 'needs' => array_values(array_unique($data['needs'] ?? []))]);
        $paper->unsetRelations();

        return response()->json($this->sending($paper));
    }

    /** Who would sign now, and what still has to be attached. */
    public function way(Request $request, OfficePaper $paper): JsonResponse
    {
        $this->mustWrite($request, $paper);

        return response()->json($this->sending($paper));
    }

    public function pdf(Request $request, OfficePaper $paper): Response
    {
        $this->mustOpen($request, $paper);

        return $this->sheet->showPdf($paper);
    }

    public function word(Request $request, OfficePaper $paper): Response
    {
        $this->mustOpen($request, $paper);

        return response($this->sheet->word($paper), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Content-Disposition' => 'attachment; filename="'.$paper->number.'.docx"', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** A picture that stands in the words. */
    public function storePicture(Request $request, OfficePaper $paper): JsonResponse
    {
        $this->mustWrite($request, $paper);
        $request->validate(['picture' => ['required', ...Pictures::rules()], 'passport' => ['nullable', 'boolean']]);
        $picture = $this->papers->picture($paper, $request->file('picture'), $request->boolean('passport'));

        return response()->json(['url' => $this->address($paper, $picture), 'id' => $picture->id, 'seen' => $paper->fingerprint()]);
    }

    public function picture(Request $request, OfficePaper $paper, Document $document): StreamedResponse
    {
        $this->mustOpen($request, $paper);
        $this->ensureOf($paper, $document);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $paper->isLocked() ? 'private, no-store' : 'private, max-age=86400']);
    }

    /** The signature of the author, where it stands among the words. */
    public function ink(Request $request, OfficePaper $paper): StreamedResponse
    {
        $this->mustOpen($request, $paper);
        $path = $paper->inkFor($request->user());
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function attach(Request $request, OfficePaper $paper): JsonResponse|RedirectResponse
    {
        $this->mustWrite($request, $paper);
        $data = $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => Document::fileRules(true), 'type' => ['required', Rule::in(OfficePaper::ATTACHMENTS)]], ['files.required' => 'Choose the paper first.']);
        $this->papers->attach($paper, $data['files'], $data['type']);

        return $request->expectsJson() ? response()->json($this->sending($paper)) : back()->with('success', 'Attached.');
    }

    public function detach(Request $request, OfficePaper $paper, Document $document): JsonResponse
    {
        $this->mustWrite($request, $paper);
        $this->ensureOf($paper, $document);
        $this->papers->detach($paper, $document);

        return response()->json($this->sending($paper->unsetRelation('attachments')));
    }

    public function send(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustWrite($request, $paper);
        $data = $request->validate(['people' => ['required', 'array', 'min:1', 'max:10'], 'people.*' => ['required', 'integer', 'distinct'], 'seen' => ['required', 'string', 'size:64']], ['people.required' => 'Choose who has to agree.', 'people.*.distinct' => 'The same person is there twice.']);
        $this->papers->send($paper, $request->user(), array_values($data['people']), $data['seen']);

        return redirect()->route('files.written.show', $paper)->with('success', $paper->number.' is signed and sent. You are told at every stage.');
    }

    public function decide(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);
        $data = $request->validate(['do' => ['required', 'in:approve,back,refuse'], 'note' => ['nullable', 'required_unless:do,approve', 'string', 'min:3', 'max:1000'], 'seen' => ['required_if:do,approve', 'string', 'size:64']], ['note.required_unless' => 'Write the reason.']);
        match ($data['do']) {
            'approve' => $this->papers->approve($paper, $request->user(), $data['seen'], $data['note'] ?? null),
            'back' => $this->papers->sendBack($paper, $request->user(), $data['note']),
            default => $this->papers->refuse($paper, $request->user(), $data['note']),
        };

        return back()->with('success', ['approve' => 'Approved and signed.', 'back' => 'It is back with whoever wrote it.', 'refuse' => 'It is refused.'][$data['do']]);
    }

    public function passOn(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $to = User::where('institution_id', $paper->institution_id)->findOrFail($data['user_id']);
        $this->papers->passOn($paper, $request->user(), $to, $data['reason']);

        return redirect()->route('files.requests')->with('success', 'It now waits for '.$to->name.'.');
    }

    public function withdraw(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);
        $this->papers->withdraw($paper, $request->user(), $this->reason($request));

        return back()->with('success', 'It is taken back.');
    }

    public function finish(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);
        abort_unless($paper->mayHandle($request->user()), 403, 'Only the department that was asked says that it is done.');
        $this->papers->finish($paper, $request->user(), $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']])['note']);

        return back()->with('success', 'It is done, and whoever asked is told.');
    }

    public function copy(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);

        return redirect()->route('files.written.edit', $this->papers->copy($paper, $request->user()));
    }

    public function keep(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);
        $user = $request->user();
        abort_unless($paper->author_id === $user->id || $user->can('files.manage') || $paper->mayHandle($user), 403);
        $data = $request->validate(['cabinet_id' => ['required', 'integer'], 'kind' => ['required', Rule::in(array_keys(OfficeFile::KINDS))]]);
        $cabinet = OfficeCabinet::query()->openTo($user)->findOrFail($data['cabinet_id']);
        $file = $this->papers->keepInCabinet($paper, $user, $cabinet, $data['kind']);

        return redirect()->route('files.show', $file)->with('success', $file->number.' is in '.$cabinet->name.'.');
    }

    public function destroy(Request $request, OfficePaper $paper): RedirectResponse
    {
        $this->mustOpen($request, $paper);
        abort_unless($paper->author_id === $request->user()->id, 403, 'Only whoever wrote it deletes a draft.');
        $this->papers->delete($paper);

        return redirect()->route($paper->kind === OfficePaper::REQUEST ? 'files.requests' : 'files.written')->with('success', 'The draft is deleted.');
    }

    public function versions(Request $request, OfficePaper $paper): JsonResponse
    {
        $this->mustWrite($request, $paper);

        return response()->json($paper->versions()->with('user')->limit(60)->get()->map(fn (OfficePaperVersion $one): array => [
            'id' => $one->id, 'version' => $one->version, 'why' => $one->why, 'by' => $one->user->name ?? 'Somebody who left', 'at' => $one->created_at->format('d M Y H:i'), 'words' => $one->words, 'url' => route('files.written.version', [$paper, $one]),
        ]));
    }

    public function version(Request $request, OfficePaper $paper, OfficePaperVersion $version): JsonResponse
    {
        $this->mustWrite($request, $paper);
        abort_unless($version->office_paper_id === $paper->id, 404);

        return response()->json(['html' => $version->html, 'title' => $version->title]);
    }

    public function restore(Request $request, OfficePaper $paper, OfficePaperVersion $version): RedirectResponse
    {
        $this->mustWrite($request, $paper);
        abort_unless($version->office_paper_id === $paper->id, 404);
        $this->papers->restore($paper, $version, $request->user());

        return redirect()->route('files.written.edit', $paper)->with('success', 'The paper stands again as in version '.$version->version.'.');
    }

    /** @return array<string, mixed> */
    private function forStart(User $user): array
    {
        return [
            'templates' => collect(config('office_papers')), 'departments' => Department::query()->with('head')->orderBy('name')->get(), 'own' => $user->departmentIds()[0] ?? null,
            'start' => in_array(request('new'), array_keys(config('office_papers')), true) ? request('new') : null,
        ];
    }

    /** A search does not tell what a code still hides. @param  Builder<OfficePaper>  $query */
    private function hidden(Request $request, Builder $query): Builder
    {
        return $query->when($request->filled('search'), fn (Builder $found) => $found->notClosed());
    }

    /** @return array<string, mixed> */
    private function sending(OfficePaper $paper): array
    {
        $paper->load(['toDepartment.head', 'fromDepartment.head', 'attachments']);

        return [
            'way' => $this->papers->usualWay($paper)->map(fn (array $one): array => ['id' => $one['user']->id, 'as' => $one['as']])->all(), 'missing' => $paper->missing(), 'seen' => $paper->fingerprint(),
            'noHead' => $paper->toDepartment && ! $paper->toDepartment->head ? $paper->toDepartment->name : null,
            'attachments' => $paper->attachments->map(fn (Document $one): array => ['id' => $one->id, 'type' => $one->type, 'name' => $one->name, 'look' => $one->look(), 'url' => route('documents.show', $one), 'remove' => route('files.written.detach', [$paper, $one])])->all(),
        ];
    }

    /**
     * Only what the editor knows, within what a printer can do.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private function settings(array $given): array
    {
        $number = fn (string $key, float $least, float $most, float $else): float => is_numeric($given[$key] ?? null) ? min($most, max($least, round((float) $given[$key], 2))) : $else;
        $choice = fn (string $key, array $of): mixed => in_array($given[$key] ?? null, $of, true) ? $given[$key] : OfficePaper::SETTINGS[$key];
        $clean = [
            'size' => $choice('size', array_keys(OfficePaper::SIZES)), 'orientation' => $choice('orientation', ['portrait', 'landscape']), 'font' => $choice('font', OfficePaper::FONTS), 'numbers' => $choice('numbers', ['of', 'plain', 'none']), 'language' => $choice('language', ['auto', 'en', 'sw']),
            'points' => $number('points', 6, 36, 11), 'spacing' => $number('spacing', .8, 3, 1.5), 'letterhead' => filter_var($given['letterhead'] ?? false, FILTER_VALIDATE_BOOL),
        ];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $clean[$side] = (int) $number($side, 5, 60, 20);
        }
        foreach (['header' => 200, 'footer' => 200, 'watermark' => 30] as $key => $most) {
            $clean[$key] = Str::limit(trim(is_string($given[$key] ?? null) ? $given[$key] : ''), $most, '');
        }

        return array_intersect_key($clean, $given);
    }

    private function address(OfficePaper $paper, Document $picture): string
    {
        return route('files.written.picture', [$paper, $picture], false);
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];
    }

    /** The page that asks for the code, or null when it is open. */
    private function closed(Request $request, OfficePaper $paper): ?View
    {
        abort_unless($paper->opensFor($request->user()), 404);
        if ($paper->isClosedNow()) {
            return view('files.locked', ['holder' => $paper, 'kind' => 'paper', 'name' => $paper->number, 'manages' => $request->user()->can('files.manage')]);
        }
        if ($paper->isLocked() && Cache::add("office-paper-opened:{$paper->id}:{$request->user()->id}", true, now()->addHour())) {
            AuditLog::record('DOCUMENT_OPEN', $paper, $paper->number, 'Read behind its code');
        }

        return null;
    }

    private function mustOpen(Request $request, OfficePaper $paper): void
    {
        abort_unless($paper->opensFor($request->user()), 404);
        abort_if($paper->isClosedNow(), 423, 'Write the code number of this paper first.');
    }

    private function mustWrite(Request $request, OfficePaper $paper): void
    {
        $this->mustOpen($request, $paper);
        if (! $paper->isDraft()) {
            throw new \DomainException('This paper was sent already, so it does not change any more.');
        }
        abort_unless($paper->mayWrite($request->user()), 403, 'Only whoever wrote it changes it.');
    }

    private function ensureOf(OfficePaper $paper, Document $document): void
    {
        abort_unless($document->documentable_type === $paper->getMorphClass() && $document->documentable_id === $paper->id, 404);
    }
}
