<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Models\OfficePaper;
use App\Models\User;
use App\Services\Letters;
use App\Services\Messenger;
use App\Services\Stamp;
use App\Support\Pictures;
use App\Support\SafeHtml;
use App\Support\Tenant;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LetterController extends Controller
{
    /** Folder => name and icon. */
    public const FOLDERS = ['all' => ['All letters', 'ph-files'], 'drafts' => ['Drafts', 'ph-note-pencil'], 'waiting' => ['To be signed', 'ph-signature'], 'signed' => ['Signed', 'ph-seal-check'], 'sent' => ['Sent by email', 'ph-paper-plane-tilt'], 'cancelled' => ['Cancelled', 'ph-prohibit']];

    public function __construct(private readonly Letters $letters) {}

    public function index(Request $request): View
    {
        Tenant::require();
        $user = $request->user();
        $folder = (string) $request->query('folder', 'all');
        abort_unless(isset(self::FOLDERS[$folder]), 404);
        $filter = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'template' => ['nullable', 'integer'], 'since' => ['nullable', 'date'], 'until' => ['nullable', 'date']]);
        $search = $filter['q'] ?? null;

        return view('letters.index', $this->side($user) + [
            'folder' => $folder, 'filter' => $filter,
            'letters' => $this->folder($folder, $user)->with('client', 'author', 'signer', 'template')
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('letter_no', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")->orWhere('to_name', 'like', "%{$search}%")))
                ->when($filter['template'] ?? null, fn (Builder $query, $id) => $query->where('letter_template_id', $id))
                ->when($filter['since'] ?? null, fn (Builder $query, $day) => $query->whereDate('written_on', '>=', $day))
                ->when($filter['until'] ?? null, fn (Builder $query, $day) => $query->whereDate('written_on', '<=', $day))
                ->latest('id')->listing(search: false),
        ]);
    }

    public function templates(Request $request): View
    {
        return view('letters.templates', $this->side($request->user()) + ['folder' => 'templates', 'all' => LetterTemplate::with('signer')->orderByDesc('is_active')->orderBy('name')->get(), 'examples' => collect(Letters::EXAMPLES)->whereNotIn('name', LetterTemplate::pluck('name'))]);
    }

    public function newTemplate(Request $request): View
    {
        Tenant::require();

        return view('letters.template', $this->side($request->user()) + ['folder' => 'templates', 'template' => new LetterTemplate(['about' => 'client', 'is_active' => true, 'is_html' => true])]);
    }

    public function editTemplate(Request $request, LetterTemplate $template): View
    {
        return view('letters.template', $this->side($request->user()) + ['folder' => 'templates', 'template' => $template]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $template = LetterTemplate::create($this->templateValues($request) + ['institution_id' => Tenant::idForCreate(), 'is_active' => true]);
        AuditLog::record('CREATE', $template, 'LETTER', 'New letter: '.$template->name);

        return redirect()->route('letters.templates')->with('success', $template->name.' is saved.');
    }

    /** Letters that most lenders need, to change as they like. */
    public function examples(): RedirectResponse
    {
        Tenant::require();
        $new = collect(Letters::EXAMPLES)->whereNotIn('name', LetterTemplate::pluck('name'))->each(fn (array $example) => LetterTemplate::create($example + ['institution_id' => Tenant::currentId(), 'is_active' => true]));

        return back()->with('success', $new->count().' letters are added. Read them and change what does not fit.');
    }

    public function updateTemplate(Request $request, LetterTemplate $template): RedirectResponse
    {
        $template->update($this->templateValues($request, $template) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $template, 'LETTER', 'Changed the letter: '.$template->name.($template->signs_itself ? ', signed at once by '.$template->signer?->name : ''));

        return redirect()->route('letters.templates')->with('success', 'Saved. Letters already written stay as they were.');
    }

    /** Clients and their loans, for whoever chooses to whom a letter goes. */
    public function people(Request $request): JsonResponse
    {
        Tenant::require();
        $text = trim((string) $request->query('q'));
        if (mb_strlen($text) < 2) {
            return response()->json([]);
        }
        $clients = Client::with(['loans' => fn ($query) => $query->latest('id')->limit(5)])->where(function (Builder $any) use ($text): void {
            foreach (['first_name', 'last_name', 'client_no', 'phone'] as $column) {
                $any->orWhere($column, 'like', "%{$text}%");
            }
            $any->orWhereRaw("concat(first_name, ' ', last_name) like ?", ["%{$text}%"])->orWhereHas('loans', fn (Builder $loan) => $loan->where('loan_no', 'like', "%{$text}%"));
        })->orderBy('first_name')->limit(8)->get();

        return response()->json($clients->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->full_name, 'no' => $client->client_no, 'loans' => $client->loans->map(fn (Loan $loan) => ['id' => $loan->id, 'no' => $loan->loan_no, 'status' => str_replace('_', ' ', $loan->status)])->all()]));
    }

    public function create(Request $request): View
    {
        [$template, $client, $loan] = $this->subject($request);
        $letter = new Letter([
            'letter_template_id' => $template?->id, 'client_id' => $client?->id, 'loan_id' => $loan?->id, 'to_name' => $client?->full_name, 'to_address' => $client?->address, 'to_email' => $client?->email, 'signer_id' => $template?->signer_id,
            'is_html' => true, 'written_on' => today(), 'subject' => $template ? $this->letters->fill($template->subject, $client, $loan) : '', 'body' => $template ? ($template->is_html ? $this->letters->fill($template->words(), $client, $loan, true) : nl2br(e($this->letters->fill($template->body, $client, $loan)))) : '',
        ]);

        return $this->editor($request, $letter, $template, $client, $loan);
    }

    public function store(Request $request): RedirectResponse
    {
        [$template, $client, $loan] = $this->subject($request);
        $letter = $this->letters->write($request->user(), $template, $client, $loan, $this->letterValues($request, $client));

        return $this->goOn($request, $letter);
    }

    public function edit(Request $request, Letter $letter): View|RedirectResponse
    {
        $this->ensureMine($request, $letter);
        if (! $letter->isOpen()) {
            return redirect()->route('letters.open', $letter);
        }

        return $this->editor($request, $letter, $letter->template, $letter->client, $letter->loan);
    }

    public function update(Request $request, Letter $letter): RedirectResponse
    {
        $this->ensureMine($request, $letter);
        if (! $letter->isOpen()) {
            return back()->withErrors(['general' => 'This letter is '.mb_strtolower($letter->status).' already. It does not change any more.']);
        }
        $letter->update($this->letterValues($request, $letter->client) + ['status' => Letter::DRAFT]);

        return $this->goOn($request, $letter);
    }

    public function destroy(Request $request, Letter $letter): RedirectResponse
    {
        $this->ensureMine($request, $letter);
        if (! $letter->isOpen()) {
            return back()->withErrors(['general' => 'A signed letter stays in the register. Cancel it instead.']);
        }
        AuditLog::record('DELETE', $letter, $letter->letter_no, 'Deleted a letter that was never signed: '.$letter->subject);
        $letter->delete();

        return redirect()->route('letters.index', ['folder' => 'drafts'])->with('success', 'The draft is deleted.');
    }

    /** The page of one letter: how it looks, and what can be done with it. */
    public function open(Request $request, Letter $letter): View
    {
        $this->ensureSeen($request, $letter);

        return view('letters.open', $this->side($request->user()) + ['folder' => null, 'letter' => $letter->load('client', 'loan', 'author', 'signer', 'template', 'institution'), 'history' => AuditLog::where(fn (Builder $any) => $any->where(fn (Builder $own) => $own->where('entity_type', class_basename($letter))->where('entity_id', $letter->id))->orWhere('summary', 'like', $letter->letter_no.':%'))->latest('id')->limit(12)->get()]);
    }

    public function show(Request $request, Letter $letter): Response
    {
        $this->ensureSeen($request, $letter);

        return response($this->letters->pdf($letter), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$letter->letter_no.'.pdf"']);
    }

    public function sign(Request $request, Letter $letter): RedirectResponse
    {
        $this->ensureSeen($request, $letter);
        $seen = $request->validate(['seen' => ['required', 'string', 'max:64']])['seen'];

        return $this->tried(fn () => $this->letters->sign($letter, $request->user(), false, $seen))
            ?? redirect()->route('letters.open', $letter)->with('success', $letter->letter_no.' is signed and stamped. It can be printed and sent.');
    }

    public function giveBack(Request $request, Letter $letter): RedirectResponse
    {
        $this->ensureSeen($request, $letter);
        $note = $request->validate(['note' => ['required', 'string', 'max:500']])['note'];

        return $this->tried(fn () => $this->letters->giveBack($letter, $request->user(), $note)) ?? redirect()->route('letters.index', ['folder' => 'waiting'])->with('success', $letter->letter_no.' went back to its writer.');
    }

    public function cancel(Request $request, Letter $letter): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:500']])['note'];

        return $this->tried(fn () => $this->letters->cancel($letter, $note)) ?? back()->with('success', $letter->letter_no.' is cancelled. Whoever checks its code sees that.');
    }

    public function email(Request $request, Letter $letter, Messenger $messenger): RedirectResponse
    {
        $this->ensureSeen($request, $letter);
        $problem = match (true) {
            ! $letter->isSigned() => 'Only a signed letter is sent.', blank($letter->email()) => 'There is no email address for '.$letter->receiver().'.', default => null
        };
        if ($problem) {
            return back()->withErrors(['general' => $problem]);
        }
        $sent = $messenger->email($letter->email(), $letter->subject, "Dear {$letter->receiver()},\n\nA letter from us is attached.\n\n{$letter->institution->name}", $letter->institution_id, $letter, [$letter->letter_no.'.pdf' => $this->letters->pdf($letter)]);
        if (! $sent) {
            return back()->withErrors(['general' => 'The email could not be sent. Look at the email account in Settings.']);
        }
        $letter->update(['emailed_at' => now()]);

        return back()->with('success', $letter->letter_no.' was sent to '.$letter->email().'.');
    }

    /** Anybody who holds the paper can see here whether we wrote it. Says no more than the paper itself does. */
    public function check(Request $request): View
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->query('code')));
        $letter = strlen($code) === 12 ? Letter::withoutGlobalScopes()->with('institution')->where('check_code', $code)->first() : null;

        $paper = ! $letter && strlen($code) === 12 ? OfficePaper::withoutGlobalScopes()->with(['institution', 'toDepartment' => fn ($one) => $one->withoutGlobalScopes(), 'steps' => fn ($one) => $one->withoutGlobalScopes()])->where('check_code', $code)->first() : null;

        return view('letters.check', ['code' => $code, 'letter' => $letter, 'paper' => $paper, 'isTrue' => $letter?->isUntouched() ?? ($paper !== null && $paper->isAgreed() && $paper->isUntouched())]);
    }

    public function letterhead(Request $request, Stamp $stamp): View
    {
        $institution = Tenant::institution() ?? Tenant::require();

        return view('letters.letterhead', $this->side($request->user()) + ['folder' => 'letterhead', 'institution' => $institution, 'head' => Stamp::letterhead($institution->id), 'sample' => $this->sample($institution, $request->user(), $stamp)]);
    }

    /** A letter that nobody gets, to see how the paper looks. */
    private function sample(Institution $institution, User $user, Stamp $stamp): Letter
    {
        return (new Letter([
            'institution_id' => $institution->id, 'letter_no' => 'LTR-000000', 'status' => Letter::SIGNED, 'written_on' => today(), 'to_name' => 'Name of who gets it', 'to_address' => 'Their address', 'subject' => 'How your letters look', 'body' => "Dear Sir or Madam,\n\nYour words stand here. The signature and the stamp come by themselves when the letter is signed.",
            'signer_name' => $user->name, 'signer_title' => $user->signature_title, 'signature_path' => $user->signature_path, 'stamp_path' => $stamp->path($institution, now()), 'signed_at' => now(),
        ]))->setRelation('institution', $institution);
    }

    public function saveLetterhead(Request $request): RedirectResponse
    {
        $id = Tenant::require();
        $data = $request->validate([
            'motto' => ['nullable', 'string', 'max:160'], 'address' => ['nullable', 'string', 'max:300'], 'contacts' => ['nullable', 'string', 'max:300'], 'footer' => ['nullable', 'string', 'max:300'],
            'ink' => ['required', Rule::in(array_keys(Stamp::INKS))], 'logo' => ['nullable', ...Pictures::rules()], 'stamp' => ['nullable', ...Pictures::rules()], 'kind' => ['required', 'in:drawn,own,none'],
        ]);
        $old = Stamp::letterhead($id);
        $folder = 'letters/'.$id;
        $stamp = $request->hasFile('stamp') ? Pictures::ink($request->file('stamp'), $folder, 'stamp') : $old['stamp'];
        if ($data['kind'] === 'own' && ! $stamp) {
            return back()->withInput()->withErrors(['stamp' => 'Choose the picture of your stamp.']);
        }
        InstitutionSetting::setValue($id, Stamp::SETTING, json_encode([
            'logo' => $request->hasFile('logo') ? Pictures::logo($request->file('logo'), $folder, 'logo') : ($request->boolean('no_logo') ? null : $old['logo']),
            'stamp' => $data['kind'] === 'own' ? $stamp : null, 'uses_stamp' => $data['kind'] !== 'none',
        ] + array_intersect_key($data, array_flip(['motto', 'address', 'contacts', 'footer', 'ink']))));
        AuditLog::record('UPDATE', Tenant::institution(), 'LETTER', 'Changed the letterhead and stamp');

        return back()->with('success', 'Saved. Letters, agreements, receipts and statements carry it from now on.');
    }

    /** One's own signature; nobody can put in that of another. */
    public function signature(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['title' => ['nullable', 'string', 'max:120'], 'drawn' => ['nullable', 'string', 'max:700000', 'starts_with:data:image/png;base64,'], 'signature' => ['nullable', ...Pictures::rules()]]);
        $given = $request->file('signature') ?? $data['drawn'] ?? null;
        $user->forceFill(['signature_title' => $data['title'] ?? null] + ($given ? ['signature_path' => Pictures::ink($given, 'signatures/'.$user->id, 'signature')] : []))->save();
        if ($given) {
            AuditLog::record('UPDATE', $user, 'SIGNATURE', 'Changed their signature');
        }

        return back()->with('success', 'Your signature is kept.');
    }

    /** What the rules of letters refuse is told on the same page. */
    private function tried(Closure $do): ?RedirectResponse
    {
        try {
            $do();
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return null;
    }

    /** After it is written: stay a draft, ask for a signature, or sign at once. */
    private function goOn(Request $request, Letter $letter): RedirectResponse
    {
        $do = $request->validate(['do' => ['nullable', 'in:draft,ask,sign'], 'signer_id' => ['nullable', 'integer', 'required_if:do,ask']], ['signer_id.required_if' => 'Choose who signs it.'])['do'] ?? 'draft';
        try {
            if ($do === 'sign') {
                abort_unless($request->user()->can('letters.sign'), 403);
                $this->letters->sign($letter, $request->user());
            } elseif ($do === 'ask') {
                $this->letters->ask($letter, User::where('institution_id', $letter->institution_id)->findOrFail($request->integer('signer_id')));
            }
        } catch (\DomainException $e) {
            // The words are kept; only the signature did not work.
            return redirect()->route('letters.edit', $letter)->withErrors(['general' => $e->getMessage()]);
        }

        return redirect()->route('letters.open', $letter)->with('success', match ($letter->status) {
            Letter::SIGNED => $letter->letter_no.' is signed and stamped. It can be printed and sent.', Letter::WAITING => $letter->letter_no.' waits for the signature of '.$letter->signer?->name.'.', default => $letter->letter_no.' is kept as a draft.',
        });
    }

    private function editor(Request $request, Letter $letter, ?LetterTemplate $template, ?Client $client, ?Loan $loan): View
    {
        return view('letters.write', $this->side($request->user()) + ['folder' => null, 'letter' => $letter, 'template' => $template, 'client' => $client, 'loan' => $loan, 'institution' => Tenant::institution()]);
    }

    /** @return array<string, mixed> What stands beside every page of letters. */
    private function side(User $user): array
    {
        return [
            'counts' => ['drafts' => $this->folder('drafts', $user)->count(), 'waiting' => $this->folder('waiting', $user)->count()],
            'signers' => $this->signers(), 'templates' => LetterTemplate::where('is_active', true)->orderBy('name')->get(['id', 'name', 'about']),
        ];
    }

    /** @return Builder<Letter> */
    private function folder(string $folder, User $user): Builder
    {
        return Letter::query()->visibleTo($user)
            ->when($folder === 'drafts', fn (Builder $query) => $query->where('status', Letter::DRAFT))
            ->when($folder === 'waiting', fn (Builder $query) => $query->where('status', Letter::WAITING))
            ->when($folder === 'signed', fn (Builder $query) => $query->where('status', Letter::SIGNED))
            ->when($folder === 'sent', fn (Builder $query) => $query->whereNotNull('emailed_at'))
            ->when($folder === 'cancelled', fn (Builder $query) => $query->where('status', Letter::CANCELLED));
    }

    /** @return Collection<int, User> */
    private function signers(): Collection
    {
        return User::where('institution_id', Tenant::currentId())->where('is_active', true)->with('roles')->orderBy('name')->get()->filter(fn (User $user) => $user->can('letters.sign'))->values()->toBase();
    }

    private function ensureSeen(Request $request, Letter $letter): void
    {
        abort_unless(Letter::visibleTo($request->user())->whereKey($letter->id)->exists(), 404);
    }

    /** A draft belongs to its writer; those who sign letters may correct it. */
    private function ensureMine(Request $request, Letter $letter): void
    {
        $this->ensureSeen($request, $letter);
        abort_unless($letter->created_by === $request->user()->id || $request->user()->can('letters.sign'), 403);
    }

    /** @return array{LetterTemplate|null, Client|null, Loan|null} */
    private function subject(Request $request): array
    {
        Tenant::require();
        $template = $request->filled('template') ? LetterTemplate::where('is_active', true)->findOrFail($request->integer('template')) : null;
        if ($template?->about === 'anyone' && ! $request->filled('client')) {
            return [$template, null, null];
        }
        $loan = $request->filled('loan') || $template?->about === 'loan' ? Loan::with(['client.branch', 'schedules', 'product'])->findOrFail($request->integer('loan')) : null;
        $client = $loan->client ?? ($request->filled('client') || $template ? Client::with('branch')->findOrFail($request->integer('client')) : null);

        return [$template, $client, $loan];
    }

    /** @return array<string, mixed> */
    private function letterValues(Request $request, ?Client $client): array
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'], 'body' => ['required_without:html', 'nullable', 'string', 'max:20000'], 'html' => ['nullable', 'string', 'max:200000'], 'copies_to' => ['nullable', 'string', 'max:500'],
            'to_name' => [$client ? 'nullable' : 'required', 'string', 'max:255'], 'to_address' => ['nullable', 'string', 'max:500'], 'to_email' => ['nullable', 'email', 'max:255'],
        ], ['to_name.required' => 'Write who gets the letter.', 'body.required_without' => 'Write the letter first.']);

        return ['is_html' => filled($data['html'] ?? null), 'body' => $this->words($data)] + array_filter(['to_name' => $data['to_name'] ?? null]) + array_intersect_key($data, array_flip(['subject', 'copies_to', 'to_address', 'to_email']));
    }

    /** @param  array<string, mixed>  $data */
    private function words(array $data): string
    {
        $words = filled($data['html'] ?? null) ? SafeHtml::clean($data['html']) : (string) ($data['body'] ?? '');
        validator(['body' => SafeHtml::text($words)], ['body' => ['required']], ['body.required' => 'Write the letter first.'])->validate();

        return $words;
    }

    /** @return array<string, mixed> */
    private function templateValues(Request $request, ?LetterTemplate $template = null): array
    {
        $about = array_key_exists((string) $request->input('about'), LetterTemplate::ABOUT) ? (string) $request->input('about') : 'client';
        $known = function (string $field, mixed $text, Closure $fail) use ($about): void {
            if ($names = Letters::unknown((string) $text, $about)) {
                $fail('Not known here: {'.implode('}, {', $names).'}.');
            }
        };
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('letter_templates')->where('institution_id', Tenant::idForCreate())->ignore($template)], 'about' => ['required', Rule::in(array_keys(LetterTemplate::ABOUT))],
            'subject' => ['required', 'string', 'max:255', $known], 'body' => ['required_without:html', 'nullable', 'string', 'max:20000', $known], 'html' => ['nullable', 'string', 'max:200000', $known],
            'signer_id' => ['nullable', 'integer', Rule::in($this->signers()->pluck('id')->all())],
        ]);
        $user = $request->user();
        $signer = (int) ($data['signer_id'] ?? 0) ?: null;

        // Only the signer can agree that letters carry their signature at once, and only for words they saw themselves.
        return ['is_html' => filled($data['html'] ?? null), 'body' => $this->words($data), 'signer_id' => $signer, 'signs_itself' => $request->boolean('signs_itself') && $signer === $user->id && filled($user->signature_path)] + array_intersect_key($data, array_flip(['name', 'about', 'subject']));
    }
}
