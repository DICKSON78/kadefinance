<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\PayrollEmployee;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The register of office property, written off month by month in equal parts. */
class FixedAssetController extends Controller
{
    public function __construct(private readonly JournalPoster $journals) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'In use');
        $inUse = FixedAsset::where('status', 'In use')->withSum('depreciations', 'amount')->get();
        $thisMonth = CarbonImmutable::today()->startOfMonth();

        return view('accounting.assets', [
            'status' => $status,
            'assets' => FixedAsset::with('branch', 'employee')->withSum('depreciations', 'amount')
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->when($request->query('search'), fn ($query, $search) => $query->whereAny(['name', 'asset_no', 'serial_no'], 'like', "%{$search}%"))
                ->orderBy('asset_no')->paginate(25)->withQueryString(),
            'totals' => [
                'count' => $inUse->count(),
                'cost' => (float) $inUse->sum('cost'),
                'written_off' => $inUse->sum(fn (FixedAsset $asset) => $asset->accumulated()),
                'value' => $inUse->sum(fn (FixedAsset $asset) => $asset->bookValue()),
            ],
            'due' => $inUse->sum(fn (FixedAsset $asset) => array_sum($asset->depreciationDue($thisMonth))),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'staff' => PayrollEmployee::where('status', 'Active')->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->detailRules(),
            'cost' => ['required', 'numeric', 'min:1'],
            'residual_value' => ['nullable', 'numeric', 'min:0', 'lt:cost'],
            'life_months' => ['required', 'integer', 'between:1,600'],
            'purchased_on' => ['required', 'date', 'before_or_equal:today'],
            // "Books" means the cost is already in the ledger, so registering it moves no money.
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money,Books'],
            'opening_depreciation' => ['nullable', 'numeric', 'min:0'],
        ]);
        $inBooks = $data['payment_method'] === 'Books';
        $written = $inBooks ? (float) ($data['opening_depreciation'] ?? 0) : 0.0;

        if ($written > (float) $data['cost'] - (float) ($data['residual_value'] ?? 0)) {
            return back()->withInput()->withErrors(['opening_depreciation' => 'More was written off than the asset can lose.']);
        }

        DB::transaction(function () use ($request, $data, $inBooks, $written): void {
            $asset = FixedAsset::create([
                ...$data,
                'asset_no' => $data['asset_no'] ?? $this->nextNumber(),
                'residual_value' => $data['residual_value'] ?? 0,
                'opening_depreciation' => $written,
                'payment_method' => $inBooks ? null : $data['payment_method'],
                // What was written off before covers the months up to now.
                'depreciates_from' => $written > 0 ? today()->startOfMonth() : $data['purchased_on'],
                'institution_id' => Tenant::idForCreate(),
                'created_by' => $request->user()->id,
            ]);
            $this->journals->post($this->journals->assetPurchase($asset));
            AuditLog::record('CREATE', $asset, $asset->asset_no, "Asset registered: {$asset->name}, TZS ".number_format((float) $asset->cost));
        });

        return back()->with('success', 'Asset registered.');
    }

    /** The cost and life stay as they were posted; who holds the asset and where can change. */
    public function update(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $request->validate($this->detailRules($asset));
        $asset->update([...$data, 'asset_no' => $data['asset_no'] ?? $asset->asset_no]);
        AuditLog::record('UPDATE', $asset, $asset->asset_no, "Asset updated: {$asset->name}");

        return back()->with('success', 'Asset updated.');
    }

    public function depreciate(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.today()->format('Y-m')]]);
        $until = CarbonImmutable::createFromFormat('!Y-m', $data['month']);

        $total = DB::transaction(function () use ($request, $until): float {
            $total = 0.0;

            foreach (FixedAsset::where('status', 'In use')->lockForUpdate()->get() as $asset) {
                foreach ($asset->depreciationDue($until) as $month => $amount) {
                    $row = $asset->depreciations()->create(['institution_id' => $asset->institution_id, 'month' => $month, 'amount' => $amount, 'created_by' => $request->user()->id]);
                    $end = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth();
                    $this->journals->post($this->journals->assetDepreciation($row, min($end, CarbonImmutable::today())->toDateString()));
                    $total += $amount;
                }
            }

            return $total;
        });

        return back()->with($total > 0 ? 'success' : 'error', $total > 0
            ? 'Depreciation of TZS '.number_format($total).' posted up to '.$until->format('F Y').'.'
            : 'Depreciation is already posted up to '.$until->format('F Y').'.');
    }

    public function dispose(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'disposed_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$asset->purchased_on->toDateString()],
            'disposal_proceeds' => ['required', 'numeric', 'min:0'],
            'disposal_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'disposal_note' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $asset, $data): void {
            $asset = FixedAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            abort_unless($asset->status === 'In use', 409, 'This asset has already been disposed of.');

            $asset->update([...$data, 'status' => 'Disposed', 'employee_id' => null]);
            $this->journals->post($this->journals->assetDisposal($asset, $request->user()->id));
            AuditLog::record('DISPOSE', $asset, $asset->asset_no, "Asset disposed of: {$asset->name}, {$asset->disposal_note}");
        });

        return back()->with('success', 'Asset taken off the books.');
    }

    private function nextNumber(): string
    {
        $number = FixedAsset::count();

        do {
            $code = 'AST-'.str_pad((string) ++$number, 4, '0', STR_PAD_LEFT);
        } while (FixedAsset::where('asset_no', $code)->exists());

        return $code;
    }

    /** @return array<string, list<mixed>> */
    private function detailRules(?FixedAsset $asset = null): array
    {
        return [
            'asset_no' => ['nullable', 'string', 'max:60', Rule::unique('fixed_assets')->where('institution_id', $asset?->institution_id ?? Tenant::idForCreate())->ignore($asset)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(FixedAsset::CATEGORIES)],
            'serial_no' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'employee_id' => ['nullable', Tenant::exists('payroll_employees')],
            'location' => ['nullable', 'string', 'max:255'],
        ];
    }
}
