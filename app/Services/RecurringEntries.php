<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\RecurringEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Writes the bills and journals that come back every month when their day comes. */
class RecurringEntries
{
    public function __construct(private readonly Costs $costs) {}

    /** @return int How many were written. */
    public function run(int $institutionId): int
    {
        return RecurringEntry::where('institution_id', $institutionId)->where('is_active', true)->get()->sum(fn (RecurringEntry $entry) => $this->write($entry));
    }

    /** Days that were missed are written too. When one cannot be written the reason stays on it, and it is tried again the next day. */
    public function write(RecurringEntry $entry): int
    {
        $written = 0;
        while (($day = $entry->nextOn()) && $day <= today() && $written < 24) {
            try {
                DB::transaction(function () use ($entry, $day): void {
                    $fresh = RecurringEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
                    if ($fresh->times_done === $entry->times_done) {
                        $entry->kind === RecurringEntry::BILL ? $this->bill($entry, $day) : $this->journal($entry, $day);
                        $fresh->update(['times_done' => $fresh->times_done + 1, 'problem' => null]);
                    }
                });
            } catch (\DomainException|ValidationException $problem) {
                $entry->update(['problem' => Str::limit($problem->getMessage(), 240)]);

                return $written;
            }
            $entry->refresh();
            $written++;
        }

        return $written;
    }

    private function bill(RecurringEntry $entry, CarbonImmutable $day): void
    {
        $this->costs->bill($entry->institution_id, [
            ...$entry->data, 'description' => $entry->name.', '.$day->format('F Y'), 'bill_no' => "R{$entry->id}-".$day->format('Y-m'), 'branch_id' => $entry->branch_id, 'recurring_entry_id' => $entry->id,
            'bill_date' => $day->toDateString(), 'due_date' => $day->addDays((int) ($entry->data['due_days'] ?? 0))->toDateString(),
        ], $entry->created_by);
    }

    /** It stays a draft, so somebody looks at it before it reaches the books. */
    private function journal(RecurringEntry $entry, CarbonImmutable $day): void
    {
        $journal = JournalEntry::create([
            'entry_date' => $day, 'description' => $entry->name.', '.$day->format('F Y'), 'status' => 'Draft', 'created_by' => $entry->created_by, 'institution_id' => $entry->institution_id, 'branch_id' => $entry->branch_id,
        ]);
        foreach ($entry->data['lines'] as $line) {
            $journal->lines()->create(['coa_id' => $line['coa_id'], 'debit' => $line['debit'] ?? 0, 'credit' => $line['credit'] ?? 0, 'memo' => $line['memo'] ?? null]);
        }
    }
}
