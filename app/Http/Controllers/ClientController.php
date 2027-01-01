<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Document;
use App\Models\Lead;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Models\Survey;
use App\Services\Campaigns;
use App\Services\ClientProfile;
use App\Services\ClientStatement;
use App\Services\CreditBureau;
use App\Services\IdentityRegister;
use App\Services\LoanLadder;
use App\Services\Mailings;
use App\Services\PdfPaper;
use App\Services\RecordKeeper;
use App\Services\SubscriptionService;
use App\Services\Webhooks;
use App\Support\ApiShape;
use App\Support\ClientFields;
use App\Support\Identity;
use App\Support\Locations;
use App\Support\Pictures;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $query = Client::with(['institution', 'branch']);

        $query->searched($request->query('search'));

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $stats = [
            'total' => Client::count(),
            'new' => Client::where('created_at', '>=', today()->startOfMonth())->count(),
            'active' => Client::where('is_active', true)->count(),
            'male' => Client::where('gender', 'Male')->count(),
            'female' => Client::where('gender', 'Female')->count(),
        ];

        $clients = $query->orderByDesc('id')->listing(search: false);

        return view('clients.index', compact('clients', 'stats'));
    }

    public function create(Request $request)
    {
        $lead = Lead::open()->whereNull('client_id')->find($request->integer('lead'));

        return view('clients.create', ['client' => new Client($lead?->only(['first_name', 'last_name', 'phone', 'email', 'branch_id']) ?? []), 'lead' => $lead, 'parts' => app(ClientProfile::class)->parts(new Client, collect()), 'needed' => ClientProfile::needed((int) Tenant::currentId())]);
    }

    public function store(Request $request)
    {
        app(SubscriptionService::class)->ensureCapacity(Tenant::institution(), 'clients_limit');
        $papers = $request->validate(Document::registrationRules())['papers'] ?? [];
        $data = $this->validated($request);
        $data = $this->applyConsent($data);
        $samePhone = Identity::clientWithPhone($data['phone']);

        // Generate client number
        $institution = Tenant::institution();
        $data['client_no'] = Client::nextNumber($institution);
        $data['institution_id'] = $institution?->id;
        $data['registered_by'] = Auth::id();

        $client = Client::create($data);
        Document::attachAll($client, $papers);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Client',
            'entity_id' => $client->id,
            'entity_code' => $client->client_no,
            'summary' => 'Created client '.$client->full_name,
            'institution_id' => $institution?->id,
        ]);
        app(Campaigns::class)->happened('client.created', $client);
        app(Webhooks::class)->tell((int) $institution?->id, 'client.created', fn (): array => ['client' => ApiShape::client($client)]);

        if ($lead = Lead::open()->whereNull('client_id')->find($request->integer('lead_id'))) {
            $lead->update(['client_id' => $client->id]);

            return redirect()->route('leads.show', $lead)->with('success', $client->full_name.' is a client now.');
        }

        return redirect()->route('clients.show', $client)
            ->with('success', 'Client '.$client->full_name.' registered successfully.'.($samePhone ? " Note: {$samePhone->full_name} ({$samePhone->client_no}) has the same phone number." : ''));
    }

    public function photo(Client $client): StreamedResponse
    {
        abort_unless($client->photoUrl() && Storage::disk('local')->exists($client->profile_photo), 404);

        return Storage::disk('local')->response($client->profile_photo, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function show(Client $client)
    {
        $client->load([
            'sharedLoans.client', 'family.asClient', 'checks.author', 'identityLookups.author', 'bureauReports', 'letters.author', 'fees.charge',
            'loans' => fn ($q) => $q->with('nextInstallment')->orderByDesc('id'),
            'savingsAccounts',
            'groups',
            'centers',
            'fixedDeposits',
            'recurringDeposits',
            'documents',
            'surveyReplies.survey',
        ]);

        $totalLoans = $client->loans->sum('applied_amount');
        $outstanding = $client->loans
            ->whereIn('status', ['Disbursed', 'Active'])
            ->sum(fn ($l) => $l->outstanding_balance);

        $daysLate = (int) $client->loans->max(fn (Loan $loan) => $loan->daysOverdue());
        $surveys = Survey::where('is_active', true)->orderBy('name')->get()->filter(fn (Survey $survey) => $survey->isOpen());

        return view('clients.show', compact('client', 'totalLoans', 'outstanding', 'daysLate', 'surveys') + ['profile' => app(ClientProfile::class)->of($client), 'nextLoan' => $this->nextLoan($client), 'groupDebts' => $client->vicobaDebts(), 'letterTemplates' => LetterTemplate::where('is_active', true)->where('about', 'client')->orderBy('name')->get(['id', 'name']), 'clientCharges' => Charge::where('is_active', true)->where('module', 'client')->orderBy('name')->get(), 'registerConnected' => IdentityRegister::isConnected((int) $client->institution_id), 'bureauConnected' => CreditBureau::isConnected((int) $client->institution_id)]);
    }

    /** The most this client may get now, in words for the banner. */
    private function nextLoan(Client $client): ?string
    {
        $step = app(LoanLadder::class)->of($client);
        $isComplete = app(ClientProfile::class)->of($client)['percent'] >= LoanLadder::settings((int) $client->institution_id)['complete'];
        $most = $isComplete ? $step['raised'] : $step['steady'];

        return $most === null || $client->died_on ? null : ($step['new'] ? 'First loan' : 'Next loan').' up to TZS '.number_format($most);
    }

    /** Every movement between two dates, on the screen or as a PDF. */
    public function statement(Request $request, Client $client, ClientStatement $statements): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        if ($request->boolean('pdf')) {
            return PdfPaper::answer($statements->pdf($client, $period->start, $period->end), 'statement-'.$client->client_no.'.pdf');
        }

        return view('clients.statement', ['period' => $period, ...$statements->of($client, $period->start, $period->end)]);
    }

    public function emailStatement(Request $request, Client $client, Mailings $mailings): RedirectResponse
    {
        if (blank($client->email)) {
            return back()->withErrors(['general' => 'This client has no email address.']);
        }
        $period = ReportPeriod::fromRequest($request, 'year');
        $sent = $mailings->statement($client, $period->start, $period->end, 'Your statement', "Dear {name},\n\nYour statement from ".$period->label()." is attached.\n\n{institution}");
        AuditLog::record('SEND', $client, $client->client_no, 'Statement sent by email');

        return $sent ? back()->with('success', 'Sent to '.$client->email.'.') : back()->withErrors(['general' => 'The email could not be sent. Look at the email account in Settings.']);
    }

    public function edit(Client $client)
    {
        return view('clients.edit', ['client' => $client->load('documents'), 'parts' => app(ClientProfile::class)->parts($client), 'needed' => ClientProfile::needed((int) $client->institution_id)]);
    }

    public function update(Request $request, Client $client)
    {
        $papers = $request->validate(Document::registrationRules())['papers'] ?? [];
        $data = $this->validated($request, $client);
        $data = $this->applyConsent($data);
        if ($request->user()->can('settings.manage')) {
            $data += $request->validate(['loan_limit' => ['nullable', 'numeric', 'min:0']]) + ['is_tax_exempt' => $request->boolean('is_tax_exempt')];
        }
        $client->update($data);
        Document::attachAll($client, $papers);

        AuditLog::record('UPDATE', $client, $client->client_no, 'Updated client '.$client->full_name.AuditLog::changes($client));

        return redirect()->route('clients.show', $client)
            ->with('success', 'Client information updated successfully.');
    }

    public function destroy(Client $client, RecordKeeper $keeper): RedirectResponse
    {
        $keeper->delete('client', $client);

        return redirect()->route('clients.index')->with('success', 'Client deleted.');
    }

    private function validated(Request $request, ?Client $client = null)
    {
        $data = $request->validate(ClientFields::apply([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'in:Male,Female'],
            'phone' => ['required', ...Identity::phoneRules()],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'phone2' => ['nullable', ...Identity::phoneRules()],
            'photo' => ['nullable', ...Pictures::rules()],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'id_type' => ['nullable', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:255', Identity::oneClient($client?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            ...Locations::rules($request),
            'occupation' => ['nullable', 'string', 'max:255'],
            'employer' => ['nullable', 'string', 'max:255'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'is_active' => ['nullable', 'boolean'],
            'marital_status' => ['nullable', 'in:Single,Married,Divorced,Widowed,Separated'],
            'dependents' => ['nullable', 'integer', 'min:0', 'max:50'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'monthly_expenses' => ['nullable', 'numeric', 'min:0'],
            'estimated_assets' => ['nullable', 'numeric', 'min:0'],
            'other_loan_details' => ['nullable', 'string', 'max:500'],
            'next_of_kin_name' => ['nullable', 'string', 'max:255'],
            'next_of_kin_relationship' => ['nullable', 'string', 'max:255'],
            'next_of_kin_phone' => ['nullable', 'string', 'max:20'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'check_no' => ['nullable', 'string', 'max:60'],
            'vote_code' => ['nullable', 'string', 'max:60'],
            'department_code' => ['nullable', 'string', 'max:60'],
            'work_station' => ['nullable', 'string', 'max:255'],
            'is_pep' => ['nullable', 'boolean'],
            'consent_shared' => ['nullable', 'boolean'],
            'consent_date' => ['nullable', 'date'],
            'wants_offers' => ['nullable', 'boolean'],
            'brought_by' => ['nullable', 'string', 'max:40'],
        ]), ['phone.regex' => 'Write a phone number, such as 0712 345 678.', 'phone2.regex' => 'Write a phone number, such as 0712 345 678.']);
        if ($request->hasFile('photo')) {
            $data['profile_photo'] = Pictures::face($request->file('photo'), 'photos/'.(Tenant::currentId() ?? 'platform'), 'photo');
        }
        unset($data['photo']);
        if (array_key_exists('brought_by', $data)) {
            $data['brought_by'] = $this->whoBrought($data['brought_by'], $client);
        }
        if (array_key_exists('wants_offers', $data)) {
            $wants = (bool) $data['wants_offers'];
            $data = ['wants_offers' => $wants] + ($wants === (bool) $client?->wants_offers ? [] : ['offers_agreed_at' => $wants ? now() : null, 'offers_agreed_how' => $wants ? 'On the form' : null]) + $data;
        }
        // An amount left empty is nothing, and the table keeps it as 0.
        foreach (['dependents', 'monthly_income', 'monthly_expenses', 'estimated_assets', 'is_pep', 'consent_shared'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] ??= 0;
            }
        }

        return $data;
    }

    private function whoBrought(?string $text, ?Client $client): ?int
    {
        if (blank($text)) {
            return null;
        }
        $found = Client::where('client_no', trim($text))->first() ?? Identity::clientWithPhone($text);
        if (! $found || $found->is($client)) {
            throw ValidationException::withMessages(['brought_by' => $found ? 'Nobody brings themselves.' : 'No client has this number.']);
        }

        return $found->id;
    }

    private function applyConsent(array $data): array
    {
        $consented = (bool) ($data['consent_shared'] ?? false);
        if ($consented && empty($data['consent_date'])) {
            $data['consent_date'] = now()->toDateString();
        }
        if (! $consented) {
            $data['consent_date'] = null;
        }

        return $data;
    }
}
