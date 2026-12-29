<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanCheque;
use App\Services\LoanCheques;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class LoanChequeController extends Controller
{
    public function __construct(private readonly LoanCheques $cheques) {}

    public function index(Request $request): View
    {
        $status = $request->input('status', 'open');

        return view('loans.cheques', [
            'status' => $status,
            'cheques' => LoanCheque::with('loan.client')
                ->when($status === 'open', fn ($query) => $query->whereIn('status', [LoanCheque::HELD, LoanCheque::BANKED, LoanCheque::BOUNCED]), fn ($query) => $query->where('status', $status))
                ->orderBy('dated')->paginate(25)->withQueryString(),
            'held' => LoanCheque::where('status', LoanCheque::HELD)->sum('amount'),
            'ready' => LoanCheque::where('status', LoanCheque::HELD)->whereDate('dated', '<=', today())->count(),
            'banked' => LoanCheque::where('status', LoanCheque::BANKED)->sum('amount'),
            'bounced' => LoanCheque::where('status', LoanCheque::BOUNCED)->count(),
        ]);
    }

    public function store(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'cheque_no' => ['required', 'string', 'max:50', 'regex:/\d$/'], 'bank' => ['required', 'string', 'max:100'], 'amount' => ['required', 'numeric', 'min:1'],
            'dated' => ['required', 'date_format:Y-m-d'], 'count' => ['required', 'integer', 'min:1', 'max:60'],
        ]);
        try {
            $count = $this->cheques->receive($loan, $data, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', $count === 1 ? 'The cheque is recorded.' : $count.' cheques are recorded.');
    }

    public function update(Request $request, LoanCheque $cheque): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:Banked,Cleared,Bounced,Returned'], 'on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']]);
        try {
            $this->cheques->move($cheque, $data['status'], Carbon::parse($data['on']), $data['note'] ?? null, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Cheque '.$cheque->cheque_no.': '.strtolower($data['status']).'.');
    }
}
