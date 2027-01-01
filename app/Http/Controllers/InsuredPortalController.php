<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Insurance\PolicyController;
use App\Models\AuditLog;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Customer;
use App\Models\Insurance\LossReport;
use App\Models\Insurance\Policy;
use App\Services\Alerts;
use App\Services\PdfPaper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The page where the customer of an insurance company sees their own cover, payments and claims, and reports a loss. */
class InsuredPortalController extends Controller
{
    /** How many reports may wait for an answer at once. */
    private const MOST_WAITING = 5;

    public function home(Request $request): View
    {
        $customer = $this->customer($request);
        $policies = $customer->policies()->whereNotNull('policy_no')->with('product', 'transactions', 'receipts', 'instalmentPlan')->orderByDesc('ends_on')->get();

        return view('insured.home', [
            'policies' => $policies, 'claims' => $this->claims($customer)->with('policy.product', 'movements')->latest('id')->get(),
            'reports' => LossReport::whereIn('policy_id', $policies->modelKeys())->whereNot('status', LossReport::REGISTERED)->with('policy')->latest('id')->limit(10)->get(),
        ]);
    }

    public function policy(Request $request, string $code, int $policy): View
    {
        return view('insured.policy', ['policy' => $this->mine($request)->with('product', 'items', 'beneficiaries', 'transactions', 'instalmentPlan', 'receipts')->findOrFail($policy)]);
    }

    public function certificate(Request $request, string $code, int $policy, int $item): Response
    {
        $policy = $this->mine($request)->findOrFail($policy);

        return PolicyController::certificatePaper($policy, $policy->items()->findOrFail($item));
    }

    public function claim(Request $request, string $code, int $claim): View
    {
        return view('insured.claim', ['claim' => $this->claims($this->customer($request))->with('policy.product', 'item', 'movements')->findOrFail($claim)]);
    }

    public function letter(Request $request, string $code, int $claim): Response
    {
        $claim = $this->claims($this->customer($request))->where('status', 'Rejected')->with('policy.customer', 'policy.product', 'item')->findOrFail($claim);

        return PdfPaper::show('insurer.claims.refusal_pdf', ['claim' => $claim, 'institution' => $request->attributes->get('institution'), 'sw' => app()->getLocale() === 'sw'], 'Refusal_'.$claim->claim_no.'.pdf');
    }

    public function reportForm(Request $request): View
    {
        return view('insured.report', ['policies' => $this->reportable($request), 'chosen' => $request->integer('policy')]);
    }

    /** Written down for the claims office. Nothing is set aside or promised until they register a claim. */
    public function report(Request $request, Alerts $alerts): RedirectResponse
    {
        $data = $request->validate([
            'policy_id' => ['required', 'integer', Rule::in($this->reportable($request)->modelKeys())], 'item_id' => ['nullable', 'integer'],
            'loss_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'cause' => ['required', 'string', 'max:255'], 'place' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:3000'], 'estimate' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ]);
        $policy = $this->mine($request)->with('items')->findOrFail($data['policy_id']);
        if (! $policy->coversDate($data['loss_on'])) {
            throw ValidationException::withMessages(['loss_on' => __('This policy did not run on that day. Call us.')]);
        }
        if (($data['item_id'] ?? null) && ! $policy->items->contains('id', (int) $data['item_id'])) {
            throw ValidationException::withMessages(['item_id' => __('Choose what was lost or damaged.')]);
        }
        if (LossReport::where('status', LossReport::NEW)->whereHas('policy', fn (Builder $query) => $query->where('customer_id', $policy->customer_id))->count() >= self::MOST_WAITING) {
            throw ValidationException::withMessages(['policy_id' => __('We still have your other reports to answer. Call us if it is urgent.')]);
        }
        $report = LossReport::create($data + ['institution_id' => $policy->institution_id]);
        AuditLog::record('CREATE', $report, $policy->policy_no, 'The customer reported a loss on their own page');
        $alerts->lossReported($report);

        return redirect()->route('insured.home', $request->route('code'))->with('success', __('We got your report. We will call you about the next step.'));
    }

    /** @return Collection<int, Policy> Cover that runs, or ended not long ago. */
    private function reportable(Request $request): Collection
    {
        return $this->mine($request)->whereIn('status', ['Active', 'Cancelled'])->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today()->subDays(90))->with('product', 'items')->orderByDesc('ends_on')->get();
    }

    /** @return Builder<Policy> */
    private function mine(Request $request): Builder
    {
        return Policy::where('customer_id', $this->customer($request)->id)->whereNotNull('policy_no');
    }

    /** @return Builder<Claim> */
    private function claims(Customer $customer): Builder
    {
        return Claim::whereHas('policy', fn (Builder $query) => $query->where('customer_id', $customer->id));
    }

    private function customer(Request $request): Customer
    {
        return $request->attributes->get('client');
    }
}
