<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\Letter;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficeFileLoan;
use App\Models\OfficeFolder;
use App\Models\PayrollEmployee;
use App\Models\Role;
use App\Models\User;
use App\Services\OfficeElsewhere;
use App\Services\OfficeFiles;
use App\Services\PdfPaper;
use App\Support\Abilities;
use App\Support\Money;
use App\Support\QrCode;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The cabinets of the office. To whoever may not open a cabinet, it and its files do not exist. */
class OfficeFileController extends Controller
{
    public function __construct(private readonly OfficeFiles $office, private readonly OfficeElsewhere $elsewhere) {}

    public function index(Request $request): View
    {
        $this->office->begin(Tenant::require());
        $user = $request->user();
        $files = fn (): Builder => OfficeFile::query()->openTo($user);
        $out = fn (): Builder => $this->loans($user)->out();
        $letters = $files()->unanswered()->orderBy('answer_by')->limit(5)->get();
        $ending = $files()->ending()->orderBy('ends_on')->limit(5)->get();
        $late = $out()->whereDate('back_by', '<', today())->with('file')->orderBy('back_by')->limit(5)->get();

        return view('files.index', $this->forForm($user) + [
            'cabinets' => OfficeCabinet::query()->openTo($user)->withCount(['files' => fn (Builder $query) => $query->openTo($user), 'folders'])->orderBy('place')->orderBy('name')->get(),
            'recent' => $files()->with(['cabinet', 'author', 'documents'])->latest('id')->limit(6)->get(),
            'due' => collect()
                ->concat($letters->map(fn (OfficeFile $file) => ['icon' => 'ph-envelope-simple-open', 'title' => $file->shownName(), 'text' => 'Answer by '.$file->answer_by->format('d M Y'), 'on' => $file->answer_by, 'late' => $file->answer_by->lt(today()), 'url' => route('files.show', $file)]))
                ->concat($ending->map(fn (OfficeFile $file) => ['icon' => 'ph-calendar-x', 'title' => $file->shownName(), 'text' => $file->kindName().' ends on '.$file->ends_on->format('d M Y'), 'on' => $file->ends_on, 'late' => false, 'url' => route('files.show', $file)]))
                ->concat($late->map(fn (OfficeFileLoan $loan) => ['icon' => 'ph-hand-arrow-up', 'title' => $loan->file->shownName(), 'text' => $loan->name.' has the paper, due back '.$loan->back_by->format('d M Y'), 'on' => $loan->back_by, 'late' => true, 'url' => route('files.show', $loan->file)]))
                ->sortBy('on')->take(6),
            'manages' => $user->can('files.manage'), 'roles' => $this->roles(),
            'cards' => [
                ['ph-files', 'Files', number_format($files()->count()), number_format($files()->where('created_at', '>=', now()->startOfMonth())->count()).' put in this month'],
                ['ph-calendar-x', 'End soon', number_format($files()->ending()->count()), 'In the next '.OfficeFile::SOON.' days'],
                ['ph-envelope-simple-open', 'Letters to answer', number_format($files()->unanswered()->count()), number_format($files()->unanswered()->whereDate('answer_by', '<', today())->count()).' late'],
                ['ph-hand-arrow-up', 'Papers taken out', number_format($out()->count()), number_format($out()->whereDate('back_by', '<', today())->count()).' did not come back in time'],
            ],
        ]);
    }

    public function all(Request $request): View
    {
        $user = $request->user();
        $filter = $request->validate(['kind' => ['nullable', Rule::in(array_keys(OfficeFile::KINDS))]]);
        $files = fn (): Builder => OfficeFile::query()->openTo($user);

        return view('files.all', $this->forForm($user) + [
            'kind' => $filter['kind'] ?? '', 'kinds' => $files()->select('kind', DB::raw('count(*) as many'))->groupBy('kind')->pluck('many', 'kind'),
            'files' => $this->withAll($files())->when($filter['kind'] ?? null, fn (Builder $query, string $kind) => $query->where('kind', $kind))->latest('id')->listing(),
        ]);
    }

    public function cabinet(Request $request, OfficeCabinet $cabinet): View
    {
        $user = $request->user();
        abort_unless($cabinet->opensFor($user), 404);
        if ($cabinet->isClosedNow()) {
            return view('files.locked', ['holder' => $cabinet, 'kind' => 'cabinet', 'name' => $cabinet->name, 'manages' => $user->can('files.manage')]);
        }
        $cabinet->load(['folders' => fn ($query) => $query->withCount(['files' => fn (Builder $files) => $files->openTo($user)])]);
        $files = fn (): Builder => $cabinet->files()->getQuery()->openTo($user);
        $folder = $request->filled('folder') ? $cabinet->folders->firstWhere('id', $request->integer('folder')) : null;
        $loose = $request->query('folder') === '0';

        return view('files.cabinet', $this->forForm($user) + [
            'cabinet' => $cabinet, 'folder' => $folder, 'loose' => $loose, 'manages' => $user->can('files.manage'), 'roles' => $this->roles(), 'many' => $files()->count(), 'looseMany' => $files()->whereNull('office_folder_id')->count(),
            'files' => $this->withAll($files())->when($folder, fn (Builder $query) => $query->where('office_folder_id', $folder->id))->when($loose, fn (Builder $query) => $query->whereNull('office_folder_id'))->latest('id')->listing(),
            'cards' => [
                ['ph-files', 'Files', number_format($files()->count()), $cabinet->folders->count().' '.Str::plural('folder', $cabinet->folders->count())],
                ['ph-check-circle', 'In force', number_format($files()->whereIn('kind', OfficeFile::RUNNING)->whereNull('closed_at')->whereDate('ends_on', '>=', today())->count()), 'Run to a day still to come'],
                ['ph-calendar-x', 'End soon', number_format($files()->ending()->count()), 'In the next '.OfficeFile::SOON.' days'],
                ['ph-warning-circle', 'Without a scan', number_format($files()->whereDoesntHave('documents')->count()), 'Only the words are here'],
            ],
        ]);
    }

    /** Contracts and everything else that runs from a day to a day, with those of the staff. */
    public function contracts(Request $request): View
    {
        $user = $request->user();
        $show = in_array($request->query('show'), ['soon', 'ended', 'staff'], true) ? $request->query('show') : 'running';
        $files = fn (): Builder => OfficeFile::query()->openTo($user)->whereIn('kind', OfficeFile::RUNNING);
        $running = fn (Builder $query) => $query->whereNull('closed_at')->where(fn (Builder $any) => $any->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
        $seesStaff = $user->can('hr.manage') && (Tenant::institution()?->appInstalled('hr') ?? true);
        abort_if($show === 'staff' && ! $seesStaff, 404);
        $staff = fn (): Builder => PayrollEmployee::query()->where('status', 'Active');

        return view('files.contracts', $this->forForm($user) + [
            'show' => $show, 'seesStaff' => $seesStaff,
            'staffRows' => $show === 'staff' ? $staff()->withCount(['documents as contracts' => fn (Builder $query) => $query->where('type', 'Contract')])->orderByRaw('contract_ends_on is null')->orderBy('contract_ends_on')->listing() : null,
            'files' => $show === 'staff' ? null : $this->withAll($files())
                ->when($show === 'running', fn (Builder $query) => $query->where($running))->when($show === 'soon', fn (Builder $query) => $query->ending())->when($show === 'ended', fn (Builder $query) => $query->ended())
                ->orderByRaw('ends_on is null')->orderBy('ends_on', $show === 'ended' ? 'desc' : 'asc')->listing(),
            'cards' => [
                ['ph-handshake', 'In force', number_format($files()->where($running)->count()), Money::short($files()->where($running)->where('kind', 'contract')->sum('amount')).' in contracts'],
                ['ph-calendar-x', 'End soon', number_format($files()->ending()->count()), number_format($files()->ending()->whereDate('ends_on', '<=', today()->addDays(14))->count()).' within two weeks'],
                ['ph-warning-circle', 'Out of date', number_format($files()->whereNull('closed_at')->whereDate('ends_on', '<', today())->count()), 'Renew them, or end them'],
                $seesStaff ? ['ph-identification-badge', 'Staff without a scan', number_format($staff()->whereDoesntHave('documents', fn (Builder $query) => $query->where('type', 'Contract'))->count()), 'Of '.number_format($staff()->count()).' employees'] : ['ph-check-circle', 'Ended', number_format($files()->ended()->count()), 'Kept to look at'],
            ],
        ]);
    }

    public function letters(Request $request): View
    {
        $user = $request->user();
        $seesWritten = $user->can('letters.write') && (Tenant::institution()?->appInstalled('outreach') ?? true);
        $show = in_array($request->query('show'), ['sent', 'written'], true) ? $request->query('show') : 'received';
        abort_if($show === 'written' && ! $seesWritten, 404);
        $files = fn (string $kind): Builder => OfficeFile::query()->openTo($user)->where('kind', $kind);
        $in = fn (): Builder => $files(OfficeFile::LETTER_IN);

        return view('files.letters', $this->forForm($user) + [
            'show' => $show, 'seesWritten' => $seesWritten,
            'written' => $show === 'written' ? Letter::query()->visibleTo($user)->where('status', Letter::SIGNED)->with(['client', 'signer'])->latest('id')->listing() : null,
            'files' => $show === 'written' ? null : $this->withAll($show === 'sent' ? $files(OfficeFile::LETTER_OUT) : $in())->orderByDesc($show === 'sent' ? 'dated_on' : 'came_on')->orderByDesc('id')->listing(),
            'cards' => [
                ['ph-envelope-simple-open', 'Received', number_format($in()->count()), number_format($in()->where('came_on', '>=', today()->startOfMonth()->toDateString())->count()).' this month'],
                ['ph-hourglass-medium', 'To be answered', number_format($in()->unanswered()->count()), number_format($in()->unanswered()->where('owner_id', $user->id)->count()).' by you'],
                ['ph-warning-circle', 'Late', number_format($in()->unanswered()->whereDate('answer_by', '<', today())->count()), 'Past the day of the answer'],
                ['ph-paper-plane-tilt', 'Sent', number_format($files(OfficeFile::LETTER_OUT)->count()), $seesWritten ? number_format(Letter::query()->visibleTo($user)->where('status', Letter::SIGNED)->count()).' more written in FedhaDesk' : 'Copies on file'],
            ],
        ]);
    }

    /** Who has which paper now, and who had them before. */
    public function out(Request $request): View
    {
        $user = $request->user();
        $show = $request->query('show') === 'back' ? 'back' : 'out';
        $loans = fn (): Builder => $this->loans($user);

        return view('files.out', [
            'show' => $show, 'loans' => $loans()->with(['file.cabinet', 'user', 'giver'])->when($show === 'out', fn (Builder $query) => $query->out()->orderBy('back_by'), fn (Builder $query) => $query->whereNotNull('returned_at')->orderByDesc('returned_at'))->listing(),
            'cards' => [
                ['ph-hand-arrow-up', 'Out now', number_format($loans()->out()->count()), number_format($loans()->out()->where('user_id', $user->id)->count()).' with you'],
                ['ph-warning-circle', 'Late', number_format($loans()->out()->whereDate('back_by', '<', today())->count()), 'Past the day'],
                ['ph-calendar-dots', 'Back this week', number_format($loans()->out()->whereBetween('back_by', [today()->toDateString(), today()->endOfWeek()->toDateString()])->count()), 'Should come back'],
                ['ph-arrow-u-down-left', 'Came back', number_format($loans()->where('returned_at', '>=', now()->startOfMonth())->count()), 'This month'],
            ],
        ]);
    }

    /** Papers that the other apps keep, for those who may open them there. */
    public function elsewhere(Request $request): View
    {
        $places = $this->elsewhere->places($request->user());
        $many = collect($places)->map(fn (array $place, string $key) => $this->elsewhere->papers($key)->count());
        // Opens where there is something to see.
        $show = (string) $request->query('in', $many->filter()->keys()->first() ?? array_key_first($places) ?? '');
        abort_if($request->has('in') && ! isset($places[$show]), 404);

        return view('files.elsewhere', [
            'places' => $places, 'show' => $show, 'many' => $many,
            'papers' => $places === [] ? null : $this->elsewhere->papers($show)->with(['documentable', 'author'])->latest('id')->listing(),
        ]);
    }

    public function bin(): View
    {
        return view('files.bin', ['files' => $this->withAll(OfficeFile::onlyTrashed())->with('remover')->orderByDesc('deleted_at')->listing()]);
    }

    public function show(Request $request, OfficeFile $file): View
    {
        $user = $request->user();
        abort_unless($file->opensFor($user), 404);
        if ($file->isClosedNow()) {
            $holder = $file->lockHolder();

            return view('files.locked', ['holder' => $holder, 'kind' => $holder instanceof OfficeCabinet ? 'cabinet' : 'file', 'name' => $file->number, 'manages' => $user->can('files.manage')]);
        }
        $this->office->noteOpened($file, $user);
        $file->load(['cabinet', 'folder', 'owner', 'author', 'employee', 'documents.author', 'loans.user', 'loans.giver', 'out.user']);

        return view('files.show', $this->forForm($user) + [
            'file' => $file, 'mayChange' => $file->mayChange($user), 'manages' => $user->can('files.manage'),
            'history' => AuditLog::query()->where('entity_type', 'OfficeFile')->where('entity_id', $file->id)->with('user')->latest('id')->limit(30)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $about = $this->about($request);
        $papers = $this->papersOf($request, false);
        if ($code = $request->validate(['code' => ['nullable', 'digits_between:4,8', 'not_regex:/^(\d)\1+$/']], ['code.digits_between' => 'The code is 4 to 8 numbers.', 'code.not_regex' => 'Choose numbers that are harder to guess.'])['code'] ?? null) {
            $about += ['lock_code' => Hash::make($code), 'locked_by' => $request->user()->id];
        }
        $file = $this->office->put(Tenant::require(), $request->user(), $about, $papers['files'], $papers['type']);

        return redirect()->route('files.show', $file)->with('success', $file->number.' is in the cabinet.');
    }

    public function update(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustChange($request, $file);
        $this->office->change($file, $this->about($request, $file));

        return back()->with('success', 'The file is changed.');
    }

    public function papers(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustChange($request, $file);
        $papers = $this->papersOf($request, true);
        $this->office->addPapers($file, $papers['files'], $papers['type']);

        return back()->with('success', count($papers['files']) > 1 ? count($papers['files']).' papers are added.' : 'The paper is added.');
    }

    public function answer(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustChange($request, $file);
        $words = $request->validate(['answer' => ['required', 'string', 'min:3', 'max:255']])['answer'];
        $papers = $this->papersOf($request, false);
        $this->office->answer($file, $words);
        $this->office->addPapers($file, $papers['files'], 'Reply');

        return back()->with('success', 'The letter is answered.');
    }

    public function renew(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustChange($request, $file);
        $data = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999']]);
        $papers = $this->papersOf($request, false);
        $this->office->renew($file, CarbonImmutable::parse($data['starts_on']), CarbonImmutable::parse($data['ends_on']), isset($data['amount']) ? (float) $data['amount'] : null);
        $this->office->addPapers($file, $papers['files'], 'Renewal');

        return back()->with('success', 'Renewed until '.$file->ends_on->format('d M Y').'.');
    }

    public function close(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustChange($request, $file);
        $this->office->close($file, $this->reason($request));

        return back()->with('success', 'It is written that this has ended.');
    }

    public function take(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustOpen($request, $file);
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('institution_id', Tenant::require())->where('is_active', true)],
            'name' => ['nullable', 'required_without:user_id', 'string', 'max:120'], 'back_by' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'reason' => ['nullable', 'string', 'max:255'],
        ], ['name.required_without' => 'Choose a colleague, or write the name of whoever takes it.']);
        $loan = $this->office->take($file, $request->user(), User::find($data['user_id'] ?? null), $data['name'] ?? null, CarbonImmutable::parse($data['back_by']), $data['reason'] ?? null);

        return back()->with('success', $loan->name.' has the paper until '.$loan->back_by->format('d M Y').'.');
    }

    public function giveBack(Request $request, OfficeFileLoan $loan): RedirectResponse
    {
        abort_unless($loan->file !== null, 404);
        $this->mustOpen($request, $loan->file);
        $this->office->giveBack($loan);

        return back()->with('success', 'The paper is back in the cabinet.');
    }

    public function destroy(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->mustChange($request, $file);
        $this->office->remove($file, $request->user(), $this->reason($request));

        return redirect()->route('files.cabinet', $file->office_cabinet_id)->with('success', $file->number.' is in the bin. A director can bring it back.');
    }

    public function restore(int $file): RedirectResponse
    {
        $found = OfficeFile::onlyTrashed()->findOrFail($file);
        $this->office->restore($found);

        return redirect()->route('files.show', $found)->with('success', $found->number.' is back in its cabinet.');
    }

    public function purge(int $file): RedirectResponse
    {
        $this->office->destroy(OfficeFile::onlyTrashed()->findOrFail($file));

        return back()->with('success', 'Deleted for good.');
    }

    /** What stands in the cabinets, on paper: all of it, one cabinet, or one kind. */
    public function register(Request $request): Response
    {
        $user = $request->user();
        $filter = $request->validate(['cabinet' => ['nullable', 'integer'], 'kind' => ['nullable', Rule::in(array_keys(OfficeFile::KINDS))], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $cabinet = isset($filter['cabinet']) ? OfficeCabinet::findOrFail($filter['cabinet']) : null;
        abort_if($cabinet && ! $cabinet->opensFor($user), 404);
        abort_if($cabinet?->isClosedNow() ?? false, 423, 'Write the code number of this cabinet first.');
        $kind = $filter['kind'] ?? null;
        $files = OfficeFile::query()->openTo($user)->with(['cabinet', 'folder', 'owner', 'out'])->withCount('documents')
            ->when($cabinet, fn (Builder $query) => $query->where('office_cabinet_id', $cabinet->id))->when($kind, fn (Builder $query) => $query->where('kind', $kind))
            ->when($filter['from'] ?? null, fn (Builder $query, string $day) => $query->whereDate('created_at', '>=', $day))->when($filter['to'] ?? null, fn (Builder $query, string $day) => $query->whereDate('created_at', '<=', $day))
            ->orderBy('id')->limit(2000)->get();

        return PdfPaper::show('files.register', ['files' => $files, 'cabinet' => $cabinet, 'kind' => $kind, 'institution' => Tenant::institution()], 'Register of files.pdf', 'landscape');
    }

    /** A label to stick on the folder that holds the paper. The code opens the file here. */
    public function label(Request $request, OfficeFile $file): Response
    {
        $this->mustOpen($request, $file);

        return PdfPaper::show('files.label', ['file' => $file->load(['cabinet', 'folder', 'institution']), 'qr' => QrCode::picture(route('files.show', $file))], "Label {$file->number}.pdf", 'landscape', 'A6');
    }

    /** @return array<string, mixed> */
    private function about(Request $request, ?OfficeFile $of = null): array
    {
        $user = $request->user();
        $data = $request->validate([
            'cabinet_id' => ['required', 'integer'], 'folder' => ['nullable', 'string', 'max:80'], 'kind' => ['required', Rule::in(array_keys(OfficeFile::KINDS))], 'title' => ['required', 'string', 'max:200'],
            'party' => ['nullable', 'string', 'max:150'], 'their_ref' => ['nullable', 'string', 'max:80'], 'dated_on' => ['nullable', 'date_format:Y-m-d'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'came_on' => ['nullable', 'required_if:kind,'.OfficeFile::LETTER_IN, 'date_format:Y-m-d', 'before_or_equal:today'], 'answer_by' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:came_on'],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('institution_id', Tenant::require())], 'employee_id' => ['nullable', 'integer', Tenant::exists('payroll_employees')],
            'kept_at' => ['nullable', 'string', 'max:150'], 'is_secret' => ['nullable', 'boolean'], 'department_id' => ['nullable', 'integer', Tenant::exists('departments')], 'keep_until' => ['nullable', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:5000'],
        ], ['came_on.required_if' => 'Write the day the letter came in.']);
        $cabinet = OfficeCabinet::query()->openTo($user)->find($data['cabinet_id']) ?? ($of?->office_cabinet_id === (int) $data['cabinet_id'] ? $of->cabinet : null);
        if (! $cabinet) {
            throw ValidationException::withMessages(['cabinet_id' => 'Choose a cabinet from the list.']);
        }
        $department = isset($data['department_id']) ? (int) $data['department_id'] : null;
        // Nobody hides a file in a department they do not work in, and then cannot see it themselves.
        if ($department && $department !== $of?->department_id && ! $user->can('files.manage') && ! in_array($department, $user->departmentIds(), true)) {
            throw ValidationException::withMessages(['department_id' => 'Choose your own department.']);
        }
        $kind = $data['kind'];
        $isIn = $kind === OfficeFile::LETTER_IN;
        $runs = in_array($kind, OfficeFile::RUNNING, true);
        $folder = trim((string) ($data['folder'] ?? ''));
        // Names of the staff are chosen only by those who see the staff; for others the link stays as it was.
        $employee = $user->can('hr.manage') ? ($kind === 'staff' ? ($data['employee_id'] ?? null) : null) : $of?->employee_id;

        return [
            'office_cabinet_id' => $cabinet->id, 'office_folder_id' => $folder === '' ? null : OfficeFolder::firstOrCreate(['institution_id' => $cabinet->institution_id, 'office_cabinet_id' => $cabinet->id, 'name' => $folder])->id,
            'department_id' => $department, 'kind' => $kind, 'title' => $data['title'], 'party' => $data['party'] ?? null, 'their_ref' => $data['their_ref'] ?? null, 'dated_on' => $data['dated_on'] ?? null,
            'starts_on' => $runs ? ($data['starts_on'] ?? null) : null, 'ends_on' => $runs ? ($data['ends_on'] ?? null) : null, 'amount' => $runs || $kind === 'finance' ? ($data['amount'] ?? null) : null,
            'came_on' => $isIn ? $data['came_on'] : null, 'answer_by' => $isIn ? ($data['answer_by'] ?? null) : null,
            'owner_id' => $data['owner_id'] ?? null, 'employee_id' => $employee, 'kept_at' => $data['kept_at'] ?? null,
            'is_secret' => $request->boolean('is_secret'), 'keep_until' => $data['keep_until'] ?? null, 'notes' => $data['notes'] ?? null,
        ];
    }

    /** @return array{files: list<UploadedFile>, type: string} */
    private function papersOf(Request $request, bool $isNeeded): array
    {
        $data = $request->validate(['files' => [$isNeeded ? 'required' : 'nullable', 'array', 'max:10'], 'files.*' => Document::fileRules(true), 'type' => ['nullable', Rule::in(OfficeFiles::PAPERS)]], ['files.required' => 'Choose the paper first.']);

        return ['files' => $data['files'] ?? [], 'type' => $data['type'] ?? OfficeFiles::PAPERS[0]];
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];
    }

    /** What the form of a file offers to choose from. @return array<string, mixed> */
    private function forForm(User $user): array
    {
        return [
            'choices' => OfficeCabinet::query()->openTo($user)->with('folders')->orderBy('place')->orderBy('name')->get(),
            'people' => User::where('institution_id', Tenant::require())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => Department::query()->when(! $user->can('files.manage'), fn (Builder $query) => $query->whereKey($user->departmentIds()))->orderBy('name')->get(['id', 'name']),
            'employees' => $user->can('hr.manage') ? PayrollEmployee::where('status', 'Active')->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'emp_no']) : collect(),
        ];
    }

    /** @return Collection<string, string> Code => name of the roles a cabinet can be opened to. */
    private function roles(): Collection
    {
        return Role::visibleTo(Tenant::currentId())->where('is_active', true)->whereNotIn('code', ['super_admin', 'director', ...Abilities::hiddenRoles(Tenant::institution())])->orderBy('name')->pluck('name', 'code');
    }

    /** @param  Builder<OfficeFile>  $query */
    private function withAll(Builder $query): Builder
    {
        // A search does not tell what a code still hides.
        return $query->with(['cabinet', 'folder', 'owner', 'documents', 'out', 'employee', 'department'])->when(request()->filled('search'), fn (Builder $found) => $found->notClosed());
    }

    /** @return Builder<OfficeFileLoan> */
    private function loans(User $user): Builder
    {
        return OfficeFileLoan::query()->whereHas('file', fn (Builder $query) => $query->openTo($user)->when(request()->filled('search'), fn (Builder $found) => $found->notClosed()));
    }

    private function mustOpen(Request $request, OfficeFile $file): void
    {
        abort_unless($file->opensFor($request->user()), 404);
        abort_if($file->isClosedNow(), 423, 'Write the code number of this file first.');
    }

    private function mustChange(Request $request, OfficeFile $file): void
    {
        $this->mustOpen($request, $file);
        abort_unless($file->mayChange($request->user()), 403, 'Only whoever put it in, whoever answers for it, or a director changes this file.');
    }
}
