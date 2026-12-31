<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\SavingsAccount;
use App\Models\StandingOrder;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StandingOrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('savings.standing_orders', [
            'orders' => StandingOrder::with(['account.client', 'toAccount.client', 'loan'])
                ->when($request->input('show') === 'failed', fn ($query) => $query->running()->where('last_failed', true))
                ->when($request->input('show') === 'stopped', fn ($query) => $query->whereNotNull('stopped_at'), fn ($query) => $query->running())
                ->latest('id')->listing(),
            'running' => StandingOrder::running()->count(), 'failed' => StandingOrder::running()->where('last_failed', true)->count(),
            'soon' => StandingOrder::running()->whereDate('next_on', '<=', today()->addDays(7))->count(), 'stopped' => StandingOrder::whereNotNull('stopped_at')->count(),
            'accounts' => SavingsAccount::with('client')->where('status', 'Active')->orderBy('account_no')->get(),
            'loans' => Loan::with('client')->whereIn('status', ['Disbursed', 'Active'])->get(['id', 'loan_no', 'client_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'savings_account_id' => ['required', Tenant::exists('savings_accounts')], 'pays' => ['required', 'in:loan,account'],
            'loan_id' => ['nullable', 'required_if:pays,loan', Tenant::exists('loans')], 'to_account_id' => ['nullable', 'required_if:pays,account', 'different:savings_account_id', Tenant::exists('savings_accounts')],
            'every' => ['required', 'in:due,week,month'], 'amount' => ['nullable', 'required_unless:every,due', 'numeric', 'min:1'],
            'next_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:next_on'], 'all_signed' => ['nullable', 'boolean'],
        ]);
        $account = SavingsAccount::findOrFail($data['savings_account_id']);
        $forLoan = $data['pays'] === 'loan';
        $loan = $forLoan ? Loan::findOrFail($data['loan_id']) : null;
        $problem = match (true) {
            (int) $account->signs_needed > 1 && ! $request->boolean('all_signed') => ['all_signed' => 'This account needs '.$account->signs_needed.' signatures. Have the order signed and tick that they signed it.'],
            $forLoan && $loan->client_id !== $account->client_id => ['loan_id' => 'Choose a loan of the owner of the account.'],
            $forLoan && ! in_array($loan->status, ['Disbursed', 'Active'], true) => ['loan_id' => 'This loan is not running.'],
            ! $forLoan && $data['every'] === StandingOrder::WHEN_DUE => ['every' => 'Choose every week or every month for a transfer.'],
            $forLoan && StandingOrder::running()->where('loan_id', $loan->id)->exists() => ['loan_id' => 'This loan already has a standing order.'],
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages($problem);
        }
        $order = StandingOrder::create([
            'savings_account_id' => $account->id, 'loan_id' => $loan?->id, 'to_account_id' => $forLoan ? null : $data['to_account_id'], 'every' => $data['every'], 'amount' => $data['every'] === 'due' ? null : $data['amount'],
            'next_on' => $data['next_on'], 'ends_on' => $data['ends_on'] ?? null, 'institution_id' => $account->institution_id, 'created_by' => $request->user()->id,
        ]);
        AuditLog::record('CREATE', $order, $account->account_no, 'Standing order to '.($loan?->loan_no ?? $order->toAccount->account_no));

        return back()->with('success', 'The standing order is saved.');
    }

    public function stop(StandingOrder $order): RedirectResponse
    {
        if (! $order->stopped_at) {
            $order->update(['stopped_at' => now(), 'last_result' => $order->last_result ?? 'Stopped']);
            AuditLog::record('STOP', $order, $order->account?->account_no, 'Standing order stopped');
        }

        return back()->with('success', 'The standing order is stopped.');
    }
}
