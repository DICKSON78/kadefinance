<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Cession;
use App\Models\Insurance\ClaimCession;
use App\Models\Insurance\Product;
use App\Models\Insurance\Reinsurer;
use App\Models\Insurance\Settlement;
use App\Models\Insurance\Treaty;
use App\Services\Insurance\Books;
use App\Services\Insurance\Reinsurance;
use App\Services\Insurance\Settlements;
use App\Support\Csv;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReinsuranceController extends Controller
{
    public function index(Request $request, Reinsurance $reinsurance): View
    {
        return view('insurer.reinsurance', [
            'tab' => in_array($request->query('tab'), ['treaties', 'payments'], true) ? $request->query('tab') : 'accounts',
            'accounts' => $reinsurance->accounts((int) Tenant::currentId()),
            'treaties' => Treaty::with('shares.reinsurer')->withSum('cessions', 'premium')->withCount('cessions')->orderByDesc('starts_on')->orderBy('kind')->get(),
            'payments' => Settlement::whereNotNull('reinsurer_id')->with('reinsurer', 'author')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function storeReinsurer(Request $request): RedirectResponse
    {
        $reinsurer = Reinsurer::create($this->reinsurer($request));
        AuditLog::record('CREATE', $reinsurer, null, "Reinsurer {$reinsurer->name} added");

        return back()->with('success', "{$reinsurer->name} added.");
    }

    public function updateReinsurer(Request $request, Reinsurer $reinsurer): RedirectResponse
    {
        $reinsurer->update($this->reinsurer($request));
        AuditLog::record('UPDATE', $reinsurer, null, "Reinsurer {$reinsurer->name} changed");

        return back()->with('success', 'Changes saved.');
    }

    public function storeTreaty(Request $request, Books $books): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::in(Treaty::KINDS)], 'class' => ['nullable', Rule::in(array_keys(Product::CLASSES))],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on'],
            'ceded_rate' => ['nullable', 'required_if:kind,Quota share', 'numeric', 'gt:0', 'max:100'],
            'retention' => ['nullable', 'required_unless:kind,Quota share', 'numeric', 'gt:0'], 'capacity' => ['nullable', 'required_unless:kind,Quota share', 'numeric', 'gt:0'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'premium' => ['nullable', 'required_if:kind,Excess of loss', 'numeric', 'min:0'],
            'members' => ['required', 'array', 'min:1', 'max:20'],
            'members.*.reinsurer_id' => ['required', 'integer', 'distinct', Tenant::exists('ins_reinsurers')], 'members.*.share' => ['required', 'numeric', 'gt:0', 'max:100'],
        ], [], ['members.*.reinsurer_id' => 'reinsurer', 'members.*.share' => 'share']);
        if (abs(collect($data['members'])->sum('share') - 100) > 0.01) {
            throw ValidationException::withMessages(['members' => 'The shares of the reinsurers must add up to 100%.']);
        }

        $treaty = DB::transaction(function () use ($data, $books) {
            $excess = $data['kind'] === 'Excess of loss';
            $treaty = Treaty::create([
                ...collect($data)->only(['name', 'kind', 'class', 'starts_on', 'ends_on']),
                'ceded_rate' => $data['kind'] === 'Quota share' ? $data['ceded_rate'] : 0, 'retention' => $data['kind'] === 'Quota share' ? 0 : $data['retention'],
                'capacity' => $data['kind'] === 'Quota share' ? 0 : $data['capacity'], 'commission_rate' => $excess ? 0 : $data['commission_rate'] ?? 0, 'premium' => $excess ? $data['premium'] : 0, 'created_by' => Auth::id(),
            ]);
            $left = (float) $treaty->premium;
            foreach ($data['members'] as $index => $member) {
                $treaty->shares()->create(['institution_id' => $treaty->institution_id] + $member);
                if ($excess && $treaty->premium > 0) {
                    $part = $index === array_key_last($data['members']) ? $left : round((float) $treaty->premium * $member['share'] / 100, 2);
                    $left = round($left - $part, 2);
                    $treaty->cessions()->create([
                        'institution_id' => $treaty->institution_id, 'reinsurer_id' => $member['reinsurer_id'], 'kind' => $treaty->kind, 'booked_on' => today(),
                        'effective_from' => $treaty->starts_on, 'effective_to' => $treaty->ends_on, 'premium' => $part,
                    ]);
                }
            }
            $books->treatyPremium($treaty);

            return $treaty;
        });
        AuditLog::record('CREATE', $treaty, null, "{$treaty->kind} treaty {$treaty->name} added");

        return redirect()->route('ins.reinsurance', ['tab' => 'treaties'])->with('success', "{$treaty->name} added. It takes part in policies issued from now on.");
    }

    /** A treaty nothing was ceded to yet can be taken away. */
    public function destroyTreaty(Treaty $treaty): RedirectResponse
    {
        if ($treaty->cessions()->exists() || DB::table('ins_claim_shares')->where('treaty_id', $treaty->id)->exists()) {
            return back()->with('error', 'Premium or claims were already shared under this treaty, so it is kept.');
        }
        $treaty->delete();
        AuditLog::record('DELETE', $treaty, null, "Treaty {$treaty->name} deleted");

        return back()->with('success', 'Treaty deleted.');
    }

    public function settle(Request $request, Settlements $settlements): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Settlements::REINSURER_TYPES)], 'reinsurer_id' => ['required', 'integer', Tenant::exists('ins_reinsurers')],
            'amount' => ['required', 'numeric', 'gt:0'], 'settled_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['nullable', 'required_unless:type,Set off', Rule::in(['Cash', 'Bank', 'Mobile_Money'])], 'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $settlement = $settlements->record($data);
        AuditLog::record('PAY', $settlement, $settlement->settlement_no, "{$settlement->type}: {$settlement->reinsurer->name}, TZS ".number_format((float) $settlement->amount));

        return back()->with('success', 'Saved.');
    }

    /** The list a reinsurer asks for: every premium and every claim shared with it in a period. */
    public function bordereau(Request $request, Reinsurer $reinsurer): StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        [$from, $to] = [$period->start, $period->end];
        $premium = Cession::where('reinsurer_id', $reinsurer->id)->whereDate('booked_on', '>=', $from)->whereDate('booked_on', '<=', $to)->with('transaction.policy.customer', 'transaction.policy.product', 'treaty')->orderBy('id')->get();
        $claims = ClaimCession::where('reinsurer_id', $reinsurer->id)->whereHas('movement', fn ($query) => $query->whereDate('moved_on', '>=', $from)->whereDate('moved_on', '<=', $to))->with('claim.policy.customer', 'movement')->orderBy('id')->get();

        return Csv::download("bordereau-{$reinsurer->id}-{$from->format('Ymd')}-{$to->format('Ymd')}.csv", [
            [$reinsurer->name, $period->label()], [],
            ['PREMIUM'], ['Date', 'Policy', 'Insured', 'Class', 'Cover from', 'Cover to', 'Sum insured', 'Treaty', 'Share %', 'Premium', 'Commission', 'Net'],
            ...$premium->map(function (Cession $row) {
                $policy = $row->transaction?->policy;

                return [$row->booked_on->toDateString(), $policy?->policy_no, $policy?->customer->name, $policy?->product->getAttribute('class'), $row->effective_from->toDateString(), $row->effective_to->toDateString(), $policy?->sum_insured, $row->treaty?->name ?? 'Facultative', round($row->share * 100, 4), $row->premium, $row->commission, round((float) $row->premium - (float) $row->commission, 2)];
            }), [],
            ['CLAIMS'], ['Date', 'Claim', 'Policy', 'Insured', 'Date of loss', 'Change', 'Share of expected loss', 'Share of money paid'],
            ...$claims->map(fn (ClaimCession $row) => [$row->movement->moved_on->toDateString(), $row->claim->claim_no, $row->claim->policy->policy_no, $row->claim->policy->customer->name, $row->claim->loss_on->toDateString(), $row->movement->type, $row->incurred, $row->paid]),
        ]);
    }

    /** @return array<string, mixed> */
    private function reinsurer(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'country' => ['nullable', 'string', 'max:80'], 'rating' => ['nullable', 'string', 'max:30'],
            'contact_person' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
