<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ComplianceFiling;
use App\Models\Loan;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * What a credit bureau is told about borrowers, as it stands today: loans that run, loans that were never repaid, and
 * loans paid off since the last file. Somebody who finished paying must be seen as finished there too.
 */
class BureauFile
{
    public const HEADS = [
        'Client_No', 'Full_Name', 'Gender', 'Date_of_Birth', 'ID_Type', 'ID_Number', 'Phone', 'Occupation', 'Address', 'Consent', 'Consent_Date', 'PEP_Flag',
        'Loan_No', 'Product', 'Status', 'Disbursement_Date', 'Disbursed_TZS', 'Tenor', 'Rate', 'Outstanding_TZS', 'Arrears_TZS', 'Arrears_Days', 'Classification', 'Last_Payment_Date', 'Maturity_Date', 'Closed_Date', 'Written_Off_Date', 'Written_Off_TZS',
    ];

    /** Loans paid off longer ago than this are not told again when no file was ever sent. */
    private const FIRST_LOOK_BACK = 31;

    public function last(): ?ComplianceFiling
    {
        return ComplianceFiling::where('kind', ComplianceFiling::BUREAU)->latest('sent_on')->latest('id')->first();
    }

    /** Once a file was sent, the next month waits for one too. Nobody is reminded who never began. */
    public function isWaiting(): bool
    {
        $last = $this->last();

        return $last !== null && $last->sent_on->lt(now()->startOfMonth());
    }

    /** @return Collection<int, array{loan: Loan, client: Client, late: float, days: int, owed: float, missing: list<string>}> */
    public function rows(): Collection
    {
        $since = $this->last()?->sent_on ?? today()->subDays(self::FIRST_LOOK_BACK);

        return Loan::with(['client', 'product', 'schedules'])->withMax(['repayments as last_paid_on' => fn ($query) => $query->whereNull('reversed_at')], 'payment_date')
            ->whereHas('client', fn ($query) => $query->where('consent_shared', true))
            ->where(fn ($any) => $any->whereIn('status', ['Disbursed', 'Active', 'Written_Off'])->orWhere(fn ($paid) => $paid->where('status', 'Paid')->whereDate('closed_date', '>=', $since->toDateString())))
            ->orderBy('client_id')->orderBy('id')->get()->map(function (Loan $loan): array {
                $late = $loan->status === 'Paid' ? collect() : $loan->schedules->filter(fn ($row): bool => $row->due_date?->lt(today()) && ! $row->isFullyPaid());

                return [
                    'loan' => $loan, 'client' => $loan->client, 'late' => (float) $late->sum(fn ($row) => $row->unpaid()), 'days' => (int) $late->min('due_date')?->diffInDays(today()),
                    'owed' => $loan->status === 'Paid' ? 0.0 : (float) $loan->schedules->sum(fn ($row) => $row->unpaid()), 'missing' => $this->missing($loan->client),
                ];
            })->toBase();
    }

    /**
     * @param  Collection<int, array{loan: Loan, client: Client, late: float, days: int, owed: float, missing: list<string>}>  $rows
     * @return list<list<string>>
     */
    public function sheet(Collection $rows): array
    {
        $money = fn ($amount): string => number_format((float) $amount, 2, '.', '');
        $day = fn ($date): string => $date ? Carbon::parse($date)->toDateString() : '';

        return $rows->map(function (array $row) use ($money, $day): array {
            ['loan' => $loan, 'client' => $client] = $row;

            return array_map(fn ($cell): string => (string) $cell, [
                $client->client_no ?? $client->id, $client->full_name, $client->gender, $day($client->date_of_birth), $client->id_type, $client->id_number, $client->phone, $client->occupation, $client->address, 'YES', $day($client->consent_date), $client->is_pep ? 'YES' : 'NO',
                $loan->loan_no, $loan->product?->name, $loan->status, $day($loan->disbursement_date), $money($loan->disbursed_amount ?? $loan->approved_amount), $loan->tenor.' '.$loan->tenor_unit, $loan->interest_rate, $money($row['owed']), $money($row['late']), $row['days'],
                $loan->classification, $day($loan->last_paid_on), $day($loan->maturity_date), $loan->status === 'Paid' ? $day($loan->closed_date) : '', $day($loan->written_off_at), $loan->written_off_at ? $money($loan->written_off_amount) : '',
            ]);
        })->values()->all();
    }

    public function markSent(Carbon $sentOn, ?string $reference): void
    {
        $count = $this->rows()->count();
        if ($count === 0) {
            throw new \DomainException('There is nobody to tell the bureau of.');
        }
        $filing = ComplianceFiling::create(['institution_id' => Tenant::require(), 'kind' => ComplianceFiling::BUREAU, 'about' => $sentOn->format('Y-m').', '.$count.' loans', 'sent_on' => $sentOn, 'reference' => $reference, 'created_by' => Auth::id()]);
        AuditLog::record('SEND', $filing, 'BUREAU', "The file of the credit bureau was sent, {$count} loans");
    }

    /** What a bureau cannot do without, to know who it is. @return list<string> */
    private function missing(Client $client): array
    {
        return array_keys(array_filter(['ID number' => blank($client->id_number), 'Birth date' => ! $client->date_of_birth, 'Gender' => blank($client->gender), 'Phone' => blank($client->phone)]));
    }
}
