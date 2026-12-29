<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Campaign;
use App\Models\Client;
use App\Models\Group;
use App\Models\LoanProduct;
use App\Models\OutgoingMessage;
use App\Services\Campaigns;
use App\Support\MessageText;
use App\Support\Tenant;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Messages to many clients. */
class CampaignController extends Controller
{
    public function __construct(private readonly Campaigns $campaigns) {}

    public function index(): View
    {
        $counts = OutgoingMessage::toBase()->groupBy('campaign_id', 'status')->selectRaw('campaign_id, status, COUNT(*) as messages')->get()->groupBy('campaign_id');

        return view('campaigns.index', [
            'campaigns' => Campaign::with('author')->latest('id')->paginate(20),
            'counts' => $counts,
            'totals' => ['active' => Campaign::where('status', 'Active')->count(), 'sent' => OutgoingMessage::where('status', 'Sent')->where('sent_at', '>=', now()->startOfMonth())->count(), 'waiting' => OutgoingMessage::where('status', 'Waiting')->count(), 'failed' => OutgoingMessage::where('status', 'Failed')->where('created_at', '>=', now()->startOfMonth())->count()],
        ]);
    }

    public function create(): View
    {
        return $this->form(new Campaign(['channel' => 'sms', 'audience' => 'borrowers', 'repeats' => 'once', 'message' => 'Dear {name}, ']));
    }

    public function edit(Campaign $campaign): View
    {
        abort_if($campaign->status === 'Done', 403, 'This campaign is over. Copy it to send it again.');

        return $this->form($campaign);
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = Campaign::create([...$this->data($request), 'institution_id' => Tenant::currentId(), 'status' => 'Draft', 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $campaign, $campaign->name, 'Campaign written');

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Saved as a draft. Look at it, then start it.');
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_if($campaign->status === 'Done', 403, 'This campaign is over.');
        // What was changed is looked at again before it goes out.
        $campaign->update([...$this->data($request), 'status' => 'Draft']);
        AuditLog::record('UPDATE', $campaign, $campaign->name, 'Campaign changed');

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Saved as a draft. Start it when it is right.');
    }

    public function show(Campaign $campaign): View
    {
        $examples = [];
        foreach ($campaign->event ? [] : $this->campaigns->reaches($campaign) as [$client, $loan]) {
            $examples[] = ['client' => $client, 'text' => MessageText::fill($campaign->message, $client, $loan)];
            if (count($examples) === 3) {
                break;
            }
        }

        return view('campaigns.show', [
            'campaign' => $campaign,
            'reach' => $campaign->event ? null : $this->campaigns->count($campaign),
            'examples' => $examples,
            'messages' => $campaign->messages()->with('client')->latest('id')->paginate(25),
            'counts' => $campaign->messages()->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as messages')->pluck('messages', 'status'),
            'filters' => $this->filterNames($campaign),
        ]);
    }

    /** From now on the campaign works: at its time, or whenever its event happens. */
    public function start(Campaign $campaign): RedirectResponse
    {
        abort_unless(in_array($campaign->status, ['Draft', 'Paused'], true), 403, 'This campaign is already running or over.');
        $next = $campaign->event ? null : ($campaign->next_at && $campaign->next_at->isFuture() ? $campaign->next_at : now());
        $campaign->update(['status' => 'Active', 'next_at' => $next]);
        AuditLog::record('START', $campaign, $campaign->name, 'Campaign started');

        return back()->with('success', $campaign->event ? 'Started. A message goes out each time it happens.' : ($next->isFuture() ? 'Started. It goes out on '.$next->format('d M Y, H:i').'.' : 'Started. The messages leave within a minute.'));
    }

    public function pause(Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->status === 'Active', 403);
        $campaign->update(['status' => 'Paused']);
        // What was not sent yet stays here.
        $stopped = $campaign->messages()->where('status', 'Waiting')->update(['status' => 'Stopped']);
        AuditLog::record('STOP', $campaign, $campaign->name, "Campaign stopped, {$stopped} message(s) held back");

        return back()->with('success', $stopped ? "Stopped. {$stopped} message(s) were held back." : 'Stopped.');
    }

    public function copy(Request $request, Campaign $campaign): RedirectResponse
    {
        $copy = $campaign->replicate(['last_ran_at']);
        $copy->fill(['name' => $campaign->name.' (copy)', 'status' => 'Draft', 'next_at' => null, 'created_by' => $request->user()->id])->save();

        return redirect()->route('campaigns.edit', $copy)->with('success', 'Copied. Change what you need.');
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        if ($campaign->messages()->where('status', 'Sent')->exists()) {
            return back()->withErrors(['general' => 'Messages of this campaign were sent, so it is kept. Stop it instead.']);
        }
        $campaign->delete();
        AuditLog::record('DELETE', $campaign, $campaign->name, 'Campaign removed');

        return redirect()->route('campaigns.index')->with('success', 'Removed.');
    }

    /** How many clients a choice reaches, while the form is being filled in. */
    public function reach(Request $request): JsonResponse
    {
        $data = $request->validate(['audience' => ['required', Rule::in(array_keys(Campaign::AUDIENCES))], ...$this->filterRules()]);
        $campaign = new Campaign(['audience' => $data['audience'], 'filters' => array_filter($data['filters'] ?? [])]);
        $campaign->institution_id = Tenant::currentId();

        return response()->json(['clients' => $this->campaigns->count($campaign)]);
    }

    /** A client who does not want these messages. Reminders about their own loan still come. */
    public function optOut(Request $request, Client $client): RedirectResponse
    {
        $client->update(['no_campaigns' => $request->boolean('no_campaigns')]);
        AuditLog::record('UPDATE', $client, $client->client_no, $client->no_campaigns ? 'Wants no campaign messages' : 'Gets campaign messages again');

        return back()->with('success', $client->no_campaigns ? $client->full_name.' gets no campaign messages any more.' : $client->full_name.' gets campaign messages again.');
    }

    private function form(Campaign $campaign): View
    {
        return view('campaigns.form', [
            'campaign' => $campaign, 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'products' => LoanProduct::orderBy('name')->get(['id', 'name']), 'groups' => Group::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'channel' => ['required', Rule::in(array_keys(Campaign::CHANNELS))],
            'subject' => ['nullable', 'required_unless:channel,sms', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:1000', function (string $field, mixed $value, Closure $fail): void {
                if ($unknown = MessageText::unknown((string) $value)) {
                    $fail('We do not know {'.implode('}, {', $unknown).'}. Choose from the list.');
                }
            }],
            'when' => ['required', 'in:time,event'],
            'event' => ['nullable', 'required_if:when,event', Rule::in(array_keys(Campaign::EVENTS))],
            'audience' => ['required', Rule::in(array_keys(Campaign::AUDIENCES))],
            'repeats' => ['required', Rule::in(array_keys(Campaign::REPEATS))],
            'next_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            ...$this->filterRules(),
        ], ['subject.required_unless' => 'An email needs a subject.', 'event.required_if' => 'Choose what sets the message off.']);
        $event = $data['when'] === 'event';

        return [
            'name' => $data['name'], 'channel' => $data['channel'], 'subject' => $data['subject'] ?? null, 'message' => $data['message'], 'audience' => $data['audience'], 'filters' => array_filter($data['filters'] ?? []),
            'event' => $event ? $data['event'] : null, 'repeats' => $event ? 'once' : $data['repeats'], 'next_at' => $event || blank($data['next_at'] ?? null) ? null : Carbon::createFromFormat('Y-m-d\TH:i', $data['next_at']),
        ];
    }

    /** @return array<string, mixed> */
    private function filterRules(): array
    {
        return [
            'filters' => ['nullable', 'array'], 'filters.branch_id' => ['nullable', Tenant::exists('branches')], 'filters.loan_product_id' => ['nullable', Tenant::exists('loan_products')], 'filters.group_id' => ['nullable', Tenant::exists('groups')],
            'filters.gender' => ['nullable', 'in:Male,Female'], 'filters.days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ];
    }

    /** @return array<string, string> */
    private function filterNames(Campaign $campaign): array
    {
        $filters = $campaign->filters ?? [];

        return array_filter([
            'Branch' => isset($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null, 'Loan product' => isset($filters['loan_product_id']) ? LoanProduct::find($filters['loan_product_id'])?->name : null,
            'Group' => isset($filters['group_id']) ? Group::find($filters['group_id'])?->name : null, 'Gender' => $filters['gender'] ?? null, 'Days' => $filters['days'] ?? null,
        ]);
    }
}
