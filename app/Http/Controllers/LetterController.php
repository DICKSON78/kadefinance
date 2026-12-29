<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Services\Letters;
use App\Services\Messenger;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LetterController extends Controller
{
    public function __construct(private readonly Letters $letters) {}

    public function templates(): View
    {
        return view('letters.templates', ['templates' => LetterTemplate::orderByDesc('is_active')->orderBy('name')->get(), 'examples' => collect(Letters::EXAMPLES)->whereNotIn('name', LetterTemplate::pluck('name'))]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $template = LetterTemplate::create($request->validate($this->rules($request)) + ['institution_id' => Tenant::idForCreate(), 'is_active' => true]);
        AuditLog::record('CREATE', $template, 'LETTER', 'New letter: '.$template->name);

        return back()->with('success', $template->name.' is saved.');
    }

    /** Letters that most lenders need, to change as they like. */
    public function examples(): RedirectResponse
    {
        abort_unless(Tenant::currentId() !== null, 404);
        $new = collect(Letters::EXAMPLES)->whereNotIn('name', LetterTemplate::pluck('name'))->each(fn (array $example) => LetterTemplate::create($example + ['institution_id' => Tenant::currentId(), 'is_active' => true]));

        return back()->with('success', $new->count().' letters are added. Read them and change what does not fit.');
    }

    public function updateTemplate(Request $request, LetterTemplate $template): RedirectResponse
    {
        $template->update($request->validate($this->rules($request, $template)) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $template, 'LETTER', 'Changed the letter: '.$template->name);

        return back()->with('success', 'Saved. Letters already written stay as they were.');
    }

    public function create(Request $request): View
    {
        [$template, $client, $loan] = $this->subject($request);

        return view('letters.write', ['template' => $template, 'client' => $client, 'loan' => $loan, 'subject' => $this->letters->fill($template->subject, $client, $loan), 'body' => $this->letters->fill($template->body, $client, $loan)]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$template, $client, $loan] = $this->subject($request);
        $data = $request->validate(['subject' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:10000']]);
        $letter = $this->letters->write($template, $client, $loan, $data['subject'], $data['body'], $request->user()->id);

        return ($loan ? redirect()->to(route('loans.show', $loan).'#documents') : redirect()->route('clients.show', $client))->with('success', $letter->letter_no.' is written. Open it to print or send it.');
    }

    public function show(Letter $letter): Response
    {
        return response($this->letters->pdf($letter), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$letter->letter_no.'.pdf"']);
    }

    public function email(Letter $letter, Messenger $messenger): RedirectResponse
    {
        if (blank($letter->client->email)) {
            return back()->withErrors(['general' => 'This client has no email address.']);
        }
        $sent = $messenger->email($letter->client->email, $letter->subject, "Dear {$letter->client->full_name},\n\nA letter from us is attached.\n\n{$letter->institution->name}", $letter->institution_id, $letter, [$letter->letter_no.'.pdf' => $this->letters->pdf($letter)]);
        if (! $sent) {
            return back()->withErrors(['general' => 'The email could not be sent. Look at the email account in Settings.']);
        }
        $letter->update(['emailed_at' => now()]);

        return back()->with('success', $letter->letter_no.' was sent to '.$letter->client->email.'.');
    }

    /** @return array{LetterTemplate, Client, Loan|null} */
    private function subject(Request $request): array
    {
        $template = LetterTemplate::where('is_active', true)->findOrFail($request->integer('template'));
        $loan = $template->about === 'loan' ? Loan::with(['client.branch', 'schedules', 'product'])->findOrFail($request->integer('loan')) : null;

        return [$template, $loan->client ?? Client::with('branch')->findOrFail($request->integer('client')), $loan];
    }

    /** @return array<string, list<mixed>> */
    private function rules(Request $request, ?LetterTemplate $template = null): array
    {
        $about = $request->input('about') === 'loan' ? 'loan' : 'client';
        $known = function (string $field, mixed $text, Closure $fail) use ($about): void {
            if ($names = Letters::unknown((string) $text, $about)) {
                $fail('Not known here: {'.implode('}, {', $names).'}.');
            }
        };

        return ['name' => ['required', 'string', 'max:255', Rule::unique('letter_templates')->where('institution_id', Tenant::idForCreate())->ignore($template)], 'about' => ['required', Rule::in(array_keys(LetterTemplate::ABOUT))], 'subject' => ['required', 'string', 'max:255', $known], 'body' => ['required', 'string', 'max:10000', $known]];
    }
}
