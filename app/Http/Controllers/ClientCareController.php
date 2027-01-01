<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ReferralReward;
use App\Models\User;
use App\Services\ClientCare;
use App\Support\Lists;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Clients to lend to again, clients who bring clients, and clients who left. */
class ClientCareController extends Controller
{
    public function __construct(private readonly ClientCare $care) {}

    public function next(Request $request): View
    {
        $all = $this->care->nextLoans($request->user()->can('crm.manage') ? null : $request->user()->id);

        return view('crm.next', [
            'rows' => Lists::rowsOf($all, ['Offer' => '#offer', 'Client' => 'client.first_name', 'Repaid' => '#part']), 'total' => $all->count(), 'amount' => (float) $all->sum('offer'), 'free' => $all->filter(fn (array $row): bool => $row['loan']->status === 'Paid')->count(),
            'agreed' => $all->filter(fn (array $row): bool => $row['client']->wants_offers)->count(), 'rules' => ClientCare::rules(Tenant::require()),
            'officers' => User::where('institution_id', Tenant::require())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function referrals(): View
    {
        $due = $this->care->rewardsDue();
        $given = ReferralReward::whereNull('reversed_at');

        return view('crm.referrals', [
            'due' => $due, 'brought' => $this->care->brought()->latest('id')->listing(), 'rules' => ClientCare::rules(Tenant::require()), 'rewards' => ReferralReward::whereNull('reversed_at')->get()->keyBy('brought_id'),
            'total' => $this->care->brought()->count(), 'borrowed' => $this->care->brought()->whereHas('loans', fn ($loan) => $loan->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off']))->count(),
            'paid' => (float) (clone $given)->sum('amount'), 'best' => Client::withCount('brought')->whereHas('brought')->orderByDesc('brought_count')->limit(5)->get(),
        ]);
    }

    public function pay(Request $request, Client $client): RedirectResponse
    {
        // The amount is what a second person looks at, so it has to be the one of the rules.
        $data = $request->validate(['amount' => ['required', 'numeric', Rule::in([ClientCare::rules(Tenant::require())['reward']])], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'], 'reference' => ['nullable', 'string', 'max:100']]);
        $reward = $this->care->reward($client, $data, $request->user()->id);

        return back()->with('success', 'TZS '.number_format((float) $reward->amount).' paid to '.$reward->client->full_name.'.');
    }

    public function reverse(Request $request, ReferralReward $reward): RedirectResponse
    {
        $this->care->takeBack($reward, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return back()->with('success', 'Reversed.');
    }

    public function leavers(): View
    {
        $year = Client::whereNotNull('left_on')->whereDate('left_on', '>=', today()->subYear()->toDateString())->toBase()->selectRaw('left_reason, COUNT(*) as clients')->groupBy('left_reason')->pluck('clients', 'left_reason')->sortDesc();
        $months = $this->care->stayed();

        return view('crm.leavers', ['clients' => Client::whereNotNull('left_on')->latest('left_on')->latest('id')->listing(), 'why' => $year, 'months' => $months, 'finished' => $months->sum('finished'), 'stayed' => $months->sum('stayed')]);
    }

    public function rules(Request $request): RedirectResponse
    {
        $data = $request->validate(['growth' => ['required', 'integer', 'between:0,100'], 'reward' => ['nullable', 'numeric', 'min:0', 'max:10000000'], 'when' => ['required', Rule::in(array_keys(ClientCare::WHEN))]]);
        $this->care->saveRules(Tenant::require(), ['growth' => (int) $data['growth'], 'reward' => (float) ($data['reward'] ?? 0), 'when' => $data['when']]);

        return back()->with('success', 'The rules are saved.');
    }

    public function left(Request $request, Client $client): RedirectResponse
    {
        $this->care->leave($client, $request->validate(['left_reason' => ['required', Rule::in(array_keys(Client::LEFT_FOR))], 'left_on' => ['required', 'date', 'before_or_equal:today'], 'left_note' => ['nullable', 'string', 'max:255']]));

        return back()->with('success', 'Written down. '.$client->full_name.' is not active any more.');
    }

    public function back(Client $client): RedirectResponse
    {
        abort_if($client->left_on === null, 404);
        $this->care->comeBack($client);

        return back()->with('success', $client->full_name.' is active again.');
    }
}
