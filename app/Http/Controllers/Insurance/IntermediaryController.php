<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Intermediary;
use App\Models\Insurance\Settlement;
use App\Services\Insurance\Settlements;
use App\Services\ListCards;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IntermediaryController extends Controller
{
    public function index(): View
    {
        $intermediaries = Intermediary::withCount(['policies as in_force_count' => fn ($query) => $query->inForce()])->orderByDesc('is_active')->orderBy('name')->get();

        return view('insurer.intermediaries', ['intermediaries' => $intermediaries, 'cards' => app(ListCards::class)->intermediaries($intermediaries)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $one = Intermediary::create($this->validated($request));
        AuditLog::record('CREATE', $one, $one->licence_no, "{$one->kind} {$one->name} added");

        return back()->with('success', "{$one->name} added.");
    }

    public function update(Request $request, Intermediary $intermediary): RedirectResponse
    {
        $intermediary->update($this->validated($request));
        AuditLog::record('UPDATE', $intermediary, $intermediary->licence_no, "{$intermediary->kind} {$intermediary->name} changed");

        return back()->with('success', 'Changes saved.');
    }

    public function commission(Settlements $settlements): View
    {
        return view('insurer.commission', [
            'accounts' => $settlements->commissions(Tenant::currentId()),
            'payments' => Settlement::where('type', 'Commission paid')->with('intermediary', 'author')->latest('id')->listing(),
        ]);
    }

    public function pay(Request $request, Settlements $settlements): RedirectResponse
    {
        $data = $request->validate([
            'intermediary_id' => ['required', 'integer', Tenant::exists('ins_intermediaries')],
            'amount' => ['required', 'numeric', 'gt:0'], 'settled_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(['Cash', 'Bank', 'Mobile_Money'])], 'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $settlement = $settlements->record(['type' => 'Commission paid'] + $data);
        AuditLog::record('PAY', $settlement, $settlement->settlement_no, 'Commission of TZS '.number_format((float) $settlement->amount)." paid to {$settlement->intermediary->name}");

        return back()->with('success', 'Commission paid.'.($settlement->withholding > 0 ? ' TZS '.number_format((float) $settlement->withholding).' was held back as tax.' : ''));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::in(Intermediary::KINDS)],
            'licence_no' => ['nullable', 'string', 'max:60'], 'licence_expires_on' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'withholding_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
