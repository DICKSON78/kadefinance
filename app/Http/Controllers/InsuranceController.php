<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Insurance taken on loans when they are paid out: the fee, and what it covers. */
class InsuranceController extends Controller
{
    private const OPEN = ['Disbursed', 'Active'];

    public function index(): View
    {
        $since = now()->startOfMonth()->subMonths(5);
        $recent = $this->insured()->whereDate('disbursement_date', '>=', $since)->get(['id', 'disbursement_date', 'insurance_fee', 'disbursed_amount']);
        $open = Loan::whereIn('status', self::OPEN);
        $openLoans = (clone $open)->count();
        $covered = (clone $open)->where('insurance_fee', '>', 0);
        $coveredLoans = (clone $covered)->count();

        $fees = (float) $this->insured()->sum('insurance_fee');
        $value = (float) $this->insured()->sum('disbursed_amount');

        return view('insurance.index', [
            'fees' => $fees,
            'averageRate' => $value > 0 ? round($fees / $value * 100, 2) : null,
            'openLoans' => $openLoans,
            'coveredLoans' => $coveredLoans,
            'coveredValue' => (float) $covered->sum('disbursed_amount'),
            'coverage' => $openLoans > 0 ? round($coveredLoans / $openLoans * 100, 1) : null,
            'monthlyFees' => $this->monthly($recent, 'insurance_fee'),
            'monthlyValue' => $this->monthly($recent, 'disbursed_amount'),
            'recentLoans' => $this->insured()->with('client', 'product')->latest('disbursement_date')->latest('id')->limit(6)->get(),
            'byProduct' => $this->insured()->with('product')->selectRaw('product_id, SUM(insurance_fee) as fees')->groupBy('product_id')->orderByDesc('fees')->limit(5)->get(),
            'productsWithout' => LoanProduct::where('is_active', true)->where(fn (Builder $query) => $query->whereNull('insurance_pct')->orWhere('insurance_pct', '<=', 0))->count(),
        ]);
    }

    public function loans(Request $request): View
    {
        $cover = $request->query('cover') === 'none' ? 'none' : 'insured';
        $loans = $cover === 'none'
            ? Loan::whereIn('status', self::OPEN)->where(fn (Builder $query) => $query->whereNull('insurance_fee')->orWhere('insurance_fee', '<=', 0))
            : $this->insured();

        return view('insurance.loans', [
            'cover' => $cover,
            'loans' => $loans->with('client', 'product')->latest('disbursement_date')->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Loans that were paid out with an insurance fee, whatever became of them. */
    private function insured(): Builder
    {
        return Loan::query()->whereNotNull('disbursement_date')->where('insurance_fee', '>', 0)
            ->whereNotIn('status', ['Pending', 'Approved_Level1', 'Approved', 'Rejected']);
    }

    /** @return Collection<string, float> The last six months; one without loans shows as zero. */
    private function monthly(Collection $loans, string $amount): Collection
    {
        $totals = $loans->groupBy(fn (Loan $loan) => $loan->disbursement_date->format('Y-m'))->map(fn ($month) => (float) $month->sum($amount));

        return collect(range(5, 0))->mapWithKeys(function (int $ago) use ($totals): array {
            $month = now()->startOfMonth()->subMonths($ago);

            return [$month->format('M') => $totals->get($month->format('Y-m'), 0.0)];
        });
    }
}
