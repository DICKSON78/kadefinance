<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Collateral;
use App\Models\CollateralType;
use App\Models\Loan;
use App\Models\Security;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Shares, bonds and fund units behind a loan. Their worth is how many times the price, and it moves with every new price. */
class Securities
{
    public function __construct(private readonly CollateralCover $cover) {}

    public function pledge(Loan $loan, Security $security, float $quantity, ?string $document, int $userId): Collateral
    {
        $price = $security->latestPrice;
        if (! $price) {
            throw new \DomainException("{$security->name} has no price yet.");
        }

        return DB::transaction(function () use ($loan, $security, $quantity, $document, $userId, $price): Collateral {
            $type = CollateralType::firstOrCreate(['code' => 'SECURITIES'], ['name' => 'Shares and bonds', 'is_active' => false]);
            $item = $loan->collaterals()->create([
                'collateral_type_id' => $type->id, 'security_id' => $security->id, 'quantity' => $quantity, 'description' => $security->name, 'value' => round($quantity * $price->price, 2), 'valuation_date' => $price->priced_on,
                'document_ref' => $document, 'status' => 'Active', 'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'created_by' => $userId,
            ]);
            AuditLog::record('COLLATERAL_ADD', $loan, $loan->loan_no, $item->label().' put up, worth TZS '.number_format((float) $item->value));
            $this->cover->look($loan);

            return $item;
        });
    }

    /**
     * Keep the prices of a day and value again everything held at them.
     *
     * @param  array<int, float>  $prices  Security id => price of one unit.
     * @return int Items valued again.
     */
    public function setPrices(array $prices, Carbon $day, int $userId): int
    {
        return DB::transaction(function () use ($prices, $day, $userId): int {
            $valued = 0;
            foreach (Security::whereKey(array_keys($prices))->get() as $security) {
                // A date column compares as text on some databases, so the day is looked up by itself.
                $row = $security->prices()->whereDate('priced_on', $day)->first() ?? $security->prices()->make(['priced_on' => $day->toDateString()]);
                $row->fill(['price' => $prices[$security->id], 'created_by' => $userId])->save();
                if ($security->prices()->whereDate('priced_on', '>', $day)->exists()) {
                    continue;
                }
                $items = Collateral::withoutGlobalScopes()->where('institution_id', $security->institution_id)->where('security_id', $security->id)->where('status', 'Active')
                    ->where(fn ($query) => $query->whereNull('valuation_date')->orWhereDate('valuation_date', '<=', $day))->get();
                foreach ($items as $item) {
                    $this->cover->revalue($item, ['value' => round($item->quantity * $row->price, 2), 'valued_on' => $day->toDateString(), 'note' => 'Price of '.$security->code], $userId);
                    $valued++;
                }
            }

            return $valued;
        });
    }
}
