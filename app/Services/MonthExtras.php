<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\PayrollEmployee;
use App\Models\PayrollExtra;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Support\Csv;
use App\Support\PayRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** What is paid or taken in one month only: written one by one, read from a file, or found in the attendance. */
class MonthExtras
{
    /** Where the night of the law begins and ends, in minutes from midnight (Cap. 366, s. 20). */
    private const NIGHT = [20 * 60, 30 * 60];

    /** Somebody who works longer than this without a break has one, which is not paid (s. 23). */
    private const BREAK_AFTER = 5 * 60;

    public const COLUMNS = ['emp_no' => true, 'kind' => true, 'hours' => false, 'amount' => false, 'note' => false];

    private const MAX_ROWS = 500;

    public function __construct(private readonly Payroll $payroll) {}

    /** @param  array{payroll_month: string, kind: string, hours?: float|string|null, amount?: float|string|null, note?: ?string}  $data */
    public function add(PayrollEmployee $employee, array $data, User $user): PayrollExtra
    {
        $byHour = PayrollExtra::byTheHour($data['kind']);
        $hours = (float) ($data['hours'] ?? 0);
        isset(PayrollExtra::KINDS[$data['kind']]['quarter']) && $this->ensureWithinQuarter($employee, $data);
        $this->payroll->ensureOpen($employee, $data['payroll_month']);
        PayrollExtra::ensureHoursAllowed($employee, $data['payroll_month'], $data['kind'], $hours);
        $extra = PayrollExtra::create([
            'payroll_month' => $data['payroll_month'], 'kind' => $data['kind'], 'note' => $data['note'] ?? null, 'hours' => $byHour ? $hours : null,
            'employee_id' => $employee->id, 'institution_id' => $employee->institution_id, 'created_by' => $user->id,
            'amount' => $byHour ? PayrollExtra::price($employee, $data['payroll_month'], $data['kind'], $hours) : $data['amount'],
        ]);
        AuditLog::record('CREATE', $extra, $employee->emp_no, "{$extra->kind} of TZS ".number_format((float) $extra->amount)." for {$employee->full_name}, {$extra->payroll_month}");

        return $extra;
    }

    /** @param  array<string, mixed>  $data */
    private function ensureWithinQuarter(PayrollEmployee $employee, array $data): void
    {
        $most = Payroll::mostForLoss($this->payroll->gross($employee, $data['payroll_month']))
            - (float) PayrollExtra::where('employee_id', $employee->id)->where('payroll_month', $data['payroll_month'])->where('kind', $data['kind'])->sum('amount');
        if ((float) $data['amount'] > $most) {
            throw ValidationException::withMessages(['amount' => 'At most one quarter of the pay may be taken for a loss: TZS '.number_format(max(0, $most))." from {$employee->full_name} in {$data['payroll_month']}. Take the rest in the months after."]);
        }
    }

    /**
     * The lines of a file, each with its employee or what is wrong with it. Nothing is saved.
     *
     * @return Collection<int, array{employee: ?PayrollEmployee, emp_no: ?string, kind: ?string, hours: ?string, amount: ?string, note: ?string, problem: ?string}>
     */
    public function read(string $path, string $month): Collection
    {
        $staff = $this->payroll->employees($month)->keyBy(fn (PayrollEmployee $one) => mb_strtolower($one->emp_no));
        $kinds = collect(PayrollExtra::KINDS)->keys()->keyBy(fn (string $kind) => mb_strtolower($kind));
        $seen = [];

        return collect(Csv::read($path, self::COLUMNS, self::MAX_ROWS))->map(function (array $row) use ($staff, $kinds, $month, &$seen): array {
            $employee = $staff->get(mb_strtolower((string) $row['emp_no']));
            $kind = $kinds->get(mb_strtolower((string) $row['kind']));
            [$hours, $amount] = array_map(fn (?string $value) => $value === null ? null : str_replace([',', ' '], '', $value), [$row['hours'], $row['amount']]);
            $byHour = $kind !== null && PayrollExtra::byTheHour($kind);
            $same = implode('|', [$employee?->id, $kind, $hours, $amount]);
            $problem = match (true) {
                $employee === null => "Nobody with the number {$row['emp_no']} worked in {$month}",
                $kind === null => "\"{$row['kind']}\" is not one of the kinds",
                $byHour && ! (is_numeric($hours) && $hours >= 0.25 && $hours <= 200) => 'Write the hours, from 0.25 to 200',
                ! $byHour && ! (is_numeric($amount) && $amount >= 1) => 'Write the amount in TZS',
                PayrollExtra::takes($kind) && blank($row['note']) => 'Write the cause in the note',
                $this->payroll->isClosed($employee->id, $month) => "The salary of {$month} is already approved",
                isset($seen[$same]) => 'The same line is in the file twice',
                default => null,
            };
            $seen[$same] = true;

            return ['employee' => $employee, 'emp_no' => $row['emp_no'], 'kind' => $kind ?? $row['kind'], 'hours' => $byHour ? $hours : null, 'amount' => $byHour ? null : $amount, 'note' => $row['note'] === null ? null : mb_substr($row['note'], 0, 255), 'problem' => $problem];
        });
    }

    /**
     * Hours beyond the ordinary ones, from the times of arrival and departure, less what was already written down for the month.
     *
     * @return Collection<int, array{employee: PayrollEmployee, kind: string, hours: float, days: int, amount: float, note: string}>
     */
    public function fromAttendance(string $month): Collection
    {
        $first = CarbonImmutable::parse($month.'-01');
        $last = $first->endOfMonth()->startOfDay();
        $staff = $this->payroll->employees($month)->reject(fn (PayrollEmployee $one) => $this->payroll->isClosed($one->id, $month))->sortBy('first_name')->keyBy('id');
        $entries = StaffAttendance::whereIn('employee_id', $staff->keys())->whereDate('day', '>=', $first)->whereDate('day', '<=', $last)->whereNotNull('time_in')->whereNotNull('time_out')->where('status', '!=', 'Absent')->get()->groupBy('employee_id');
        $holidays = Holiday::whereDate('starts_on', '<=', $last)->whereDate('ends_on', '>=', $first)->get();
        $written = PayrollExtra::where('payroll_month', $month)->whereNotNull('hours')->get()->groupBy('employee_id');

        return $staff->only($entries->keys()->all())->flatMap(function (PayrollEmployee $employee) use ($entries, $holidays, $written, $month): array {
            $rules = PayRules::settings($employee->institution_id);
            $week = $employee->work_days ?? $rules['week'];
            $ordinary = min(PayRules::DAY_HOURS, ($employee->weekly_hours ?: 45) / $week) * 60;
            $sums = [];
            foreach ($entries->get($employee->id) as $entry) {
                $date = $entry->day->toDateString();
                $isRest = $entry->day->dayOfWeekIso > $week || $holidays->contains(fn (Holiday $one) => ($one->branch_id === null || $one->branch_id === $employee->branch_id) && $one->starts_on->toDateString() <= $date && $one->ends_on->toDateString() >= $date);
                foreach ($this->beyond((string) $entry->time_in, (string) $entry->time_out, $isRest ? 0 : $ordinary, $rules['rest_minutes'], $isRest) as $kind => $minutes) {
                    $sums[$kind] = ['minutes' => ($sums[$kind]['minutes'] ?? 0) + $minutes, 'days' => ($sums[$kind]['days'] ?? 0) + 1];
                }
            }
            $known = $written->get($employee->id, collect());
            $room = PayrollExtra::OVERTIME_LIMIT - (float) $known->whereIn('kind', ['Overtime', 'Overtime at night'])->sum('hours');
            $rows = [];
            foreach ($sums as $kind => $sum) {
                // Whole quarters of an hour, as they are written by hand.
                $found = floor($sum['minutes'] / 15) / 4;
                $hours = max(0, $found - (float) $known->where('kind', $kind)->sum('hours'));
                if ($kind !== 'Work on a rest day or holiday') {
                    $hours = min($hours, max(0, $room));
                    $room -= $hours;
                }
                if ($hours >= 0.25) {
                    $rows[] = ['employee' => $employee, 'kind' => $kind, 'hours' => $hours, 'days' => $sum['days'], 'amount' => PayrollExtra::price($employee, $month, $kind, $hours), 'note' => "From the attendance of {$sum['days']} ".str('day')->plural($sum['days'])];
                }
            }

            return $rows;
        })->values();
    }

    /** @return array<string, float> Minutes by kind of one day. */
    private function beyond(string $in, string $out, float $ordinary, int $break, bool $isRest): array
    {
        $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
        [$from, $to] = [$minutes($in), $minutes($out)];
        if ($to <= $from) {
            // Left after midnight.
            $to += 24 * 60;
        }
        $worked = $to - $from;
        $worked -= $worked > self::BREAK_AFTER ? min($break, $worked - self::BREAK_AFTER) : 0;
        if ($isRest) {
            return ['Work on a rest day or holiday' => (float) $worked];
        }
        $extra = max(0, $worked - $ordinary);
        // The last hours of the day are the extra ones; those between eight in the evening and six are paid as night work.
        $atNight = max(0, min($to, self::NIGHT[1]) - max($to - $extra, self::NIGHT[0]));

        return array_filter(['Overtime' => $extra - $atNight, 'Overtime at night' => $atNight], fn (float|int $one) => $one > 0);
    }
}
