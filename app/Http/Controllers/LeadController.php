<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\LoanProduct;
use App\Models\Originator;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** People who may borrow, from the first call to the application. */
class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');
        $leads = Lead::with(['product', 'officer', 'originator'])
            ->when($status === 'open', fn ($query) => $query->open())->when(isset(Lead::STATUSES[$status]), fn ($query) => $query->where('status', $status))
            ->when($request->integer('stage'), fn ($query, $stage) => $query->open()->where(fn ($either) => $either->where('lead_stage_id', $stage)->when(LeadStage::orderBy('place')->value('id') === $stage, fn ($either) => $either->orWhereNull('lead_stage_id'))))
            ->when($request->boolean('mine'), fn ($query) => $query->where('assigned_to', $request->user()->id))
            ->when($request->query('search'), fn ($query, $text) => $query->where(fn ($either) => $either->where('first_name', 'like', "%{$text}%")->orWhere('last_name', 'like', "%{$text}%")->orWhere('phone', 'like', "%{$text}%")))
            // What waits longest comes first; those without a day come after.
            ->orderByRaw('follow_up_on is null')->orderBy('follow_up_on')->latest('id')->paginate(25)->withQueryString();
        $year = Lead::where('created_at', '>=', today()->subYear())->get(['status']);

        return view('loans.leads', ['leads' => $leads, 'status' => $status, 'open' => Lead::open()->count(), 'due' => Lead::open()->whereDate('follow_up_on', '<=', today())->count(),
            'won' => $year->whereIn('status', ['Applied', 'Lost'])->isEmpty() ? null : round($year->where('status', 'Applied')->count() / $year->whereIn('status', ['Applied', 'Lost'])->count() * 100)] + $this->choices());
    }

    public function show(Lead $lead): View
    {
        return view('loans.lead', ['lead' => $lead->load(['stage', 'tasks' => fn ($tasks) => $tasks->open()->orderBy('due_on'), 'product', 'officer', 'originator', 'branch', 'client', 'loan', 'notes.author']), 'stages' => LeadStage::of((int) $lead->institution_id), 'known' => $lead->client_id || ! $lead->isOpen() ? collect() : $lead->known()] + $this->choices());
    }

    public function store(Request $request): RedirectResponse
    {
        $lead = Lead::create(['assigned_to' => $request->input('assigned_to') ?? $request->user()->id] + $request->validate($this->rules()) + ['institution_id' => Tenant::idForCreate(), 'status' => 'New', 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $lead, $lead->phone, 'New lead '.$lead->full_name);

        return redirect()->route('leads.show', $lead)->with('success', $lead->full_name.' is on the list.');
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update($request->validate($this->rules()));

        return back()->with('success', 'Saved.');
    }

    /** What was said, and when to talk again. */
    public function note(Request $request, Lead $lead): RedirectResponse
    {
        abort_unless($lead->isOpen(), 403, 'This lead is closed.');
        $data = $request->validate(['note' => ['required', 'string', 'max:2000'], 'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']]);
        $lead->notes()->create(['note' => $data['note'], 'created_by' => $request->user()->id]);
        $stages = LeadStage::of((int) $lead->institution_id);
        // The first talk takes a new lead out of the first stage.
        $isNew = $lead->lead_stage_id === null || $lead->lead_stage_id === $stages->first()->id;
        $lead->update(['status' => 'Talking', 'follow_up_on' => $data['follow_up_on'] ?? null] + ($isNew ? ['lead_stage_id' => $stages->get(1, $stages->first())->id, 'stage_since' => now()] : []));

        return back()->with('success', 'Saved.');
    }

    /** The person is already a client. */
    public function link(Request $request, Lead $lead): RedirectResponse
    {
        abort_unless($lead->isOpen(), 403, 'This lead is closed.');
        $lead->update($request->validate(['client_id' => ['required', Tenant::exists('clients')]]));

        return back()->with('success', 'Linked to '.Client::find($lead->client_id)?->full_name.'.');
    }

    public function lose(Request $request, Lead $lead): RedirectResponse
    {
        abort_unless($lead->isOpen(), 403, 'This lead is closed.');
        $lead->update($request->validate(['lost_reason' => ['required', 'string', 'max:255']]) + ['status' => 'Lost', 'follow_up_on' => null]);
        AuditLog::record('UPDATE', $lead, $lead->phone, 'Lost '.$lead->full_name.': '.$lead->lost_reason);

        return back()->with('success', 'Closed.');
    }

    public function reopen(Lead $lead): RedirectResponse
    {
        abort_unless($lead->status === 'Lost', 403);
        $lead->update(['status' => 'Talking', 'lost_reason' => null]);

        return back()->with('success', 'Open again.');
    }

    /** @return array<string, mixed> */
    private function choices(): array
    {
        return ['products' => LoanProduct::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'originators' => Originator::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'officers' => User::where('institution_id', Tenant::currentId())->where('is_active', true)->orderBy('name')->get(['id', 'name'])];
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'], 'last_name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:255'],
            'product_id' => ['nullable', Tenant::exists('loan_products')], 'amount' => ['nullable', 'numeric', 'min:1000', 'max:100000000000'], 'tenor' => ['nullable', 'integer', 'min:1', 'max:600'], 'purpose' => ['nullable', 'string', 'max:255'],
            'source' => ['required', Rule::in(array_keys(Lead::SOURCES))], 'originator_id' => ['nullable', Tenant::exists('originators')], 'assigned_to' => ['nullable', Tenant::exists('users')], 'branch_id' => ['nullable', Tenant::exists('branches')], 'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
