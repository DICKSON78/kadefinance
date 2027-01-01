<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\FixedAsset;
use App\Support\ChartOfAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Office property in the books: bought, written off month by month, and taken off again. */
class AssetRegister
{
    /** Each category has its own cost account and its own account of what was written off. */
    public const ACCOUNTS = [
        'Furniture' => ['1700', '1800'], 'Computers' => ['1710', '1810'], 'Office equipment' => ['1720', '1820'],
        'Motor vehicles' => ['1730', '1830'], 'Buildings' => ['1740', '1840'], 'Other' => ['1790', '1890'],
    ];

    public function __construct(private readonly JournalPoster $journals) {}

    /** @return array{coa_id: int, accumulated_coa_id: int} */
    public function accountsFor(int $institutionId, string $category): array
    {
        [$cost, $written] = self::ACCOUNTS[$category] ?? self::ACCOUNTS['Other'];
        ChartOfAccounts::ensureFor($institutionId);
        $ids = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->whereIn('code', [$cost, $written])->pluck('id', 'code');

        return ['coa_id' => $ids[$cost], 'accumulated_coa_id' => $ids[$written]];
    }

    /** Posts every month up to the given one that was not charged yet. */
    public function depreciateAll(int $institutionId, CarbonImmutable $until, ?int $userId): float
    {
        return DB::transaction(fn (): float => round(FixedAsset::where('institution_id', $institutionId)->where('status', 'In use')->lockForUpdate()->get()
            ->sum(fn (FixedAsset $asset) => $this->depreciate($asset, $until, $userId)), 2));
    }

    private function depreciate(FixedAsset $asset, CarbonImmutable $until, ?int $userId): float
    {
        $due = $asset->depreciationDue($until);
        foreach ($due as $month => $amount) {
            $row = $asset->depreciations()->create(['institution_id' => $asset->institution_id, 'month' => $month, 'amount' => $amount, 'created_by' => $userId]);
            $end = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth();
            $this->journals->post($this->journals->assetDepreciation($row, AccountingPeriod::openDay($asset->institution_id, min($end, CarbonImmutable::today()))));
        }

        return array_sum($due);
    }

    /** @param  array{disposed_on: string, disposal_proceeds: float|string, disposal_method: string, disposal_note: string}  $data */
    public function dispose(FixedAsset $asset, array $data, int $userId): void
    {
        DB::transaction(function () use ($asset, $data, $userId): void {
            $asset = FixedAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            abort_unless($asset->status === 'In use', 409, 'This asset has already been disposed of.');
            $day = CarbonImmutable::parse($data['disposed_on']);
            $last = $asset->depreciations()->max('month');
            if ($last && $last > $day->format('Y-m')) {
                throw new \DomainException('Depreciation is already posted up to '.CarbonImmutable::parse($last.'-01')->format('F Y').'. Choose a date in that month or later.');
            }

            // The months before it left are charged first, else the loss or gain would carry them.
            $this->depreciate($asset, $day->startOfMonth()->subMonth(), $userId);
            $asset->update([...$data, 'status' => 'Disposed', 'employee_id' => null]);
            $this->journals->post($this->journals->assetDisposal($asset, $userId));
            AuditLog::record('DISPOSE', $asset, $asset->asset_no, "Asset disposed of: {$asset->name}, {$asset->disposal_note}");
        });
    }

    /** It was registered by mistake: the purchase and all its depreciation are taken back. */
    public function cancel(FixedAsset $asset, string $reason, int $userId): void
    {
        DB::transaction(function () use ($asset, $reason, $userId): void {
            $asset = FixedAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            abort_unless($asset->status === 'In use', 409, 'Only an asset in use can be taken back.');
            foreach ($asset->depreciations()->pluck('id') as $id) {
                $this->journals->undo('asset_depreciation', $id, $reason, $userId);
            }
            $this->journals->undo('asset_purchase', $asset->id, $reason, $userId);
            $asset->update(['status' => 'Cancelled', 'employee_id' => null, 'disposed_on' => today(), 'disposal_note' => $reason]);
            AuditLog::record('REVERSE', $asset, $asset->asset_no, "Registered by mistake: {$asset->name}, {$reason}");
        });
    }
}
