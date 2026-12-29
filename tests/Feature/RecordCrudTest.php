<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Collateral;
use App\Models\CollateralType;
use App\Models\Collection;
use App\Models\Complaint;
use App\Models\FixedDeposit;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Insurer;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanFundAccount;
use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\Plan;
use App\Models\RecurringDeposit;
use App\Models\SavingsProduct;
use App\Models\Sector;
use App\Models\StaffAdvance;
use App\Models\StaffRecord;
use App\Models\StrLog;
use App\Models\SupplierBill;
use App\Models\TillSession;
use App\Models\User;
use App\Models\VicobaMeetingItem;
use App\Support\Records;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class RecordCrudTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
    }

    /** One unused record of each kind that a lender's director can edit or delete. */
    private function unused(string $kind, ?Institution $institution = null): Model
    {
        $institution ??= $this->institution;
        $in = ['institution_id' => $institution->id];
        $employee = fn () => PayrollEmployee::create([...$in, 'emp_no' => uniqid('E'), 'first_name' => 'Asha', 'last_name' => 'Juma', 'gender' => 'Female', 'basic_salary' => 500000, 'joining_date' => today()->subYears(3), 'status' => 'Active']);
        $center = fn () => Center::create([...$in, 'name' => 'Kariakoo', 'code' => uniqid('C'), 'is_active' => true]);
        $savings = fn () => SavingsProduct::create([...$in, 'name' => 'Akiba', 'code' => uniqid('S'), 'type' => 'savings', 'interest_rate' => 5, 'is_active' => true]);

        return match ($kind) {
            'client' => $this->createClient($institution),
            'group' => Group::create([...$in, 'name' => 'Umoja', 'code' => uniqid('G'), 'is_active' => true]),
            'guarantor' => Guarantor::create([...$in, 'first_name' => 'Said', 'last_name' => 'Ally', 'phone' => '0711111111', 'is_active' => true]),
            'center' => $center(),
            'center-meeting' => CenterMeeting::forceCreate([...$in, 'center_id' => $center()->id, 'meeting_date' => today(), 'meeting_time' => '10:30', 'status' => 'Scheduled']),
            'loan' => $this->createLoan($institution, ['status' => 'Pending']),
            'loan-product' => $this->createLoanProduct($institution),
            'collateral' => Collateral::create([...$in, 'loan_id' => $this->createLoan($institution, ['status' => 'Pending'])->id, 'collateral_type_id' => CollateralType::firstOrCreate(['code' => 'VEH'], ['name' => 'Vehicle', 'is_active' => true])->id, 'description' => 'Toyota', 'value' => 5000000, 'status' => 'Active']),
            'follow-up' => Collection::create([...$in, 'loan_id' => ($loan = $this->createLoan($institution, ['status' => 'Disbursed']))->id, 'client_id' => $loan->client_id, 'collection_officer_id' => $this->director->id, 'strategy' => 'Call', 'last_action_note' => 'Called', 'last_action_date' => now(), 'days_overdue' => 3]),
            'insurer' => Insurer::create([...$in, 'name' => 'NIC', 'covers' => 'Life', 'is_active' => true]),
            'savings-product' => $savings(),
            'fixed-deposit' => FixedDeposit::create([...$in, 'deposit_no' => uniqid('FD'), 'client_id' => $this->createClient($institution)->id, 'product_id' => $savings()->id, 'principal_amount' => 100000, 'interest_rate' => 8, 'tenor_days' => 90, 'start_date' => today(), 'maturity_date' => today()->addDays(90), 'expected_interest' => 1000, 'maturity_amount' => 101000, 'auto_renewal' => false, 'status' => 'Active']),
            'recurring-deposit' => RecurringDeposit::create([...$in, 'deposit_no' => uniqid('RD'), 'client_id' => $this->createClient($institution)->id, 'product_id' => $savings()->id, 'installment_amount' => 10000, 'interest_rate' => 8, 'installment_frequency' => 'monthly', 'total_installments' => 6, 'paid_installments' => 0, 'balance' => 0, 'start_date' => today(), 'maturity_date' => today()->addMonths(6), 'status' => 'Active']),
            'journal' => $this->draft($institution),
            'account' => Coa::create([...$in, 'code' => '6999', 'name' => 'Tea', 'type' => 'Expense', 'normal_balance' => 'Debit', 'is_active' => true]),
            'supplier-bill' => SupplierBill::create([...$in, 'supplier' => 'TTCL', 'bill_no' => 'B1', 'bill_date' => today()->subDays(5), 'due_date' => today(), 'amount' => 50000, 'description' => 'Internet', 'coa_id' => Coa::where('institution_id', $institution->id)->where('type', 'Expense')->value('id'), 'created_by' => $this->director->id]),
            'loan-fund-account' => LoanFundAccount::create([...$in, 'account_no' => uniqid('LF'), 'name' => 'Owners', 'balance' => 0, 'source' => 'Equity', 'status' => 'Active']),
            'charge' => Charge::create([...$in, 'name' => 'Stamp', 'code' => uniqid('CH'), 'module' => 'loan', 'type' => 'fixed', 'amount' => 1000, 'is_active' => true]),
            'leave' => PayrollLeave::forceCreate([...$in, 'employee_id' => $employee()->id, 'leave_type' => 'Annual', 'leave_from' => today()->addDays(5), 'leave_to' => today()->addDays(6), 'total_days' => 2, 'status' => 'Pending']),
            'advance' => StaffAdvance::create([...$in, 'employee_id' => $employee()->id, 'amount' => 100000, 'months' => 2, 'first_month' => today()->addMonth()->format('Y-m'), 'status' => 'Pending']),
            'staff-record' => StaffRecord::create([...$in, 'employee_id' => $employee()->id, 'type' => 'Training', 'title' => 'First aid', 'happened_on' => today()]),
            'payhead' => PayrollPayhead::create([...$in, 'code' => 'HOUSE', 'name' => 'House allowance', 'type' => 'Earning', 'default_amount' => 0, 'status' => 'Active']),
            'complaint' => Complaint::create([...$in, 'complainant_name' => 'Rose', 'received_at' => today(), 'channel' => 'Phone', 'category' => 'Loan', 'priority' => 'Normal', 'description' => 'Late receipt', 'status' => 'Open']),
            'str' => StrLog::create([...$in, 'reference_no' => uniqid('STR'), 'transaction_date' => today(), 'amount' => 20000000, 'reason' => 'Large cash', 'status' => 'Logged']),
            'branch' => Branch::create([...$in, 'name' => 'Mbeya', 'code' => uniqid('B'), 'is_active' => true]),
            'user' => $this->createStaff($institution, 'Cashier'),
        };
    }

    private function draft(Institution $institution): JournalEntry
    {
        $accounts = Coa::where('institution_id', $institution->id)->whereIn('code', ['1000', '1100'])->orderBy('code')->pluck('id');
        $journal = JournalEntry::create(['journal_no' => uniqid('JE-'), 'entry_date' => today(), 'description' => 'Banking', 'status' => 'Draft', 'institution_id' => $institution->id]);
        $journal->lines()->create(['coa_id' => $accounts[1], 'debit' => 500, 'credit' => 0]);
        $journal->lines()->create(['coa_id' => $accounts[0], 'debit' => 0, 'credit' => 500]);

        return $journal;
    }

    /** @return array<string, array{string, array<string, mixed>}> A change for each kind with an edit form. */
    public static function edits(): array
    {
        return [
            'center meeting' => ['center-meeting', ['notes' => 'Moved to the school']],
            'collateral' => ['collateral', ['description' => 'Toyota Hilux']],
            'follow-up' => ['follow-up', ['last_action_note' => 'Will pay on Friday']],
            'fixed deposit' => ['fixed-deposit', ['at_maturity' => 'renew']],
            'recurring deposit' => ['recurring-deposit', ['installment_amount' => 25000]],
            'supplier bill' => ['supplier-bill', ['bill_no' => 'B2']],
            'loan fund account' => ['loan-fund-account', ['name' => 'Owners fund']],
            'leave' => ['leave', ['reason' => 'Family']],
            'advance' => ['advance', ['months' => 3]],
            'staff record' => ['staff-record', ['title' => 'Fire safety']],
            'complaint' => ['complaint', ['priority' => 'High']],
            'suspicious transaction' => ['str', ['reason' => 'Many small deposits']],
        ];
    }

    /** @param  array<string, mixed>  $change */
    #[DataProvider('edits')]
    public function test_a_record_is_changed_from_its_form_and_the_change_is_in_the_audit_trail(string $kind, array $change): void
    {
        $record = $this->unused($kind);
        $page = $this->actingAs($this->director)->get(route('records.edit', [$kind, $record->id]))->assertOk();

        // What the form shows is what gets sent back, so every shown value must be valid as it is.
        $this->put(route('records.update', [$kind, $record->id]), [...$this->shown($page->getContent()), 'agreed' => 1, ...$change])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas($record->getTable(), ['id' => $record->id, ...$change]);
        $log = AuditLog::where(['action' => 'UPDATE', 'entity_type' => class_basename($record), 'entity_id' => $record->id])->firstOrFail();
        $this->assertSame(array_keys($change), array_keys($log->new_values));
    }

    /** @return array<string, array{string}> */
    public static function deletable(): array
    {
        $kinds = ['client', 'group', 'guarantor', 'center', 'center-meeting', 'loan', 'loan-product', 'collateral', 'follow-up', 'insurer', 'savings-product', 'recurring-deposit',
            'journal', 'account', 'loan-fund-account', 'charge', 'leave', 'advance', 'staff-record', 'payhead', 'user'];

        return array_combine($kinds, array_map(fn (string $kind) => [$kind], $kinds));
    }

    #[DataProvider('deletable')]
    public function test_a_record_nobody_used_is_deleted_and_leaves_a_trace(string $kind): void
    {
        $record = $this->unused($kind);

        $this->actingAs($this->director)->delete(route('records.destroy', [$kind, $record->id]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNull($record::withoutGlobalScopes()->when(method_exists($record, 'trashed'), fn ($query) => $query->whereNull('deleted_at'))->find($record->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'DELETE', 'entity_type' => class_basename($record), 'entity_id' => $record->id, 'institution_id' => $this->institution->id]);
    }

    #[DataProvider('deletable')]
    public function test_another_institutions_record_is_not_found(string $kind): void
    {
        $record = $this->unused($kind, $this->createInstitution('OTH'));

        $this->actingAs($this->director)->delete(route('records.destroy', [$kind, $record->id]))->assertNotFound();

        $this->assertNotNull($record->newQueryWithoutScopes()->find($record->id));
    }

    /** @return array<string, array{string, \Closure(Model): string, bool, bool}> kind, its page, has an edit form, can be deleted */
    public static function screens(): array
    {
        return [
            'client' => ['client', fn (Model $one) => route('clients.show', $one), false, true],
            'group' => ['group', fn (Model $one) => route('clients.groups.show', $one), false, true],
            'center' => ['center', fn () => route('centers.index'), false, true],
            'center meeting' => ['center-meeting', fn (Model $one) => route('centers.meetings', $one->center_id), true, true],
            'loan' => ['loan', fn (Model $one) => route('loans.show', $one), false, true],
            'collateral' => ['collateral', fn (Model $one) => route('loans.show', $one->loan_id), true, true],
            'follow-up' => ['follow-up', fn (Model $one) => route('loans.show', $one->loan_id), true, true],
            'savings product' => ['savings-product', fn () => route('savings.products'), false, true],
            'fixed deposit' => ['fixed-deposit', fn (Model $one) => route('savings.fixed_deposits.show', $one), true, false],
            'recurring deposit' => ['recurring-deposit', fn (Model $one) => route('savings.recurring_deposits.show', $one), true, true],
            'journal' => ['journal', fn (Model $one) => route('accounting.journals.show', $one), false, true],
            'supplier bill' => ['supplier-bill', fn () => route('accounting.bills'), true, false],
            'loan fund account' => ['loan-fund-account', fn () => route('accounting.loan_fund'), true, true],
            'charge' => ['charge', fn () => route('accounting.charges'), false, true],
            'leave' => ['leave', fn () => route('hr.leaves'), true, true],
            'leave on the staff page' => ['leave', fn (Model $one) => route('hr.staff.show', $one->employee_id), true, true],
            'advance' => ['advance', fn () => route('hr.advances'), true, true],
            'staff record' => ['staff-record', fn (Model $one) => route('hr.staff.show', $one->employee_id), true, true],
            'payhead' => ['payhead', fn () => route('payroll.payheads'), false, true],
            'complaint' => ['complaint', fn () => route('compliance.complaints'), true, false],
            'suspicious transaction' => ['str', fn () => route('compliance.str'), true, false],
            'insurer' => ['insurer', fn () => route('insurance.insurers'), false, true],
        ];
    }

    /** @param  \Closure(Model): string  $page */
    #[DataProvider('screens')]
    public function test_the_buttons_are_on_the_screen_of_the_record(string $kind, \Closure $page, bool $edits, bool $deletes): void
    {
        $record = $this->unused($kind);
        $html = $this->actingAs($this->director)->get($page($record))->assertOk()->getContent();

        $this->assertSame($edits, str_contains($html, route('records.edit', [$kind, $record->id])));
        $this->assertSame($deletes, str_contains($html, 'action="'.route('records.destroy', [$kind, $record->id]).'"'));
    }

    public function test_every_place_listed_as_using_a_record_exists(): void
    {
        foreach (Records::all() as $kind => $rule) {
            foreach (array_keys($rule['used'] ?? []) as $place) {
                [$table, $column] = explode('.', $place);
                $this->assertTrue(DB::getSchemaBuilder()->hasColumn($table, $column), "{$kind}: {$place}");
            }
        }
    }

    public function test_a_client_with_a_loan_is_kept(): void
    {
        $loan = $this->createLoan($this->institution);

        $this->actingAs($this->director)->delete(route('clients.destroy', $loan->client_id))->assertSessionHasErrors('general');

        $this->assertNotSoftDeleted('clients', ['id' => $loan->client_id]);
    }

    public function test_a_user_who_ran_a_till_is_kept_with_the_till(): void
    {
        $cashier = $this->unused('user');
        $till = TillSession::create(['institution_id' => $this->institution->id, 'user_id' => $cashier->id, 'opened_at' => now(), 'opening_amount' => 0]);

        $this->actingAs($this->director)->delete(route('users.destroy', $cashier))->assertSessionHasErrors('general');

        $this->assertModelExists($cashier);
        $this->assertModelExists($till);
    }

    public function test_a_user_who_only_signed_in_is_deleted_but_one_who_worked_is_kept(): void
    {
        [$visitor, $worker] = [$this->unused('user'), $this->unused('user')];
        AuditLog::create(['user_id' => $visitor->id, 'username' => 'v', 'action' => 'LOGIN', 'entity_type' => 'User', 'summary' => 'Signed in', 'institution_id' => $this->institution->id]);
        AuditLog::create(['user_id' => $worker->id, 'username' => 'w', 'action' => 'UPDATE', 'entity_type' => 'Client', 'summary' => 'Changed', 'institution_id' => $this->institution->id]);
        $this->actingAs($this->director);

        $this->delete(route('users.destroy', $visitor))->assertSessionHasNoErrors();
        $this->delete(route('users.destroy', $worker))->assertSessionHasErrors('general');

        $this->assertModelMissing($visitor);
        $this->assertModelExists($worker);
    }

    public function test_a_group_that_holds_money_is_kept(): void
    {
        $group = $this->unused('group');
        $group->members()->attach($this->createClient($this->institution)->id, ['institution_id' => $this->institution->id, 'share_capital' => 5000]);

        $this->actingAs($this->director)->delete(route('clients.groups.destroy', $group))->assertSessionHasErrors('general');

        $this->assertModelExists($group);
        $this->assertDatabaseHas('group_members', ['group_id' => $group->id, 'share_capital' => 5000]);
    }

    public function test_editing_a_group_never_drops_a_member_with_savings(): void
    {
        $group = $this->unused('group');
        [$saver, $switchedOff, $new] = [$this->createClient($this->institution), $this->createClient($this->institution), $this->createClient($this->institution)];
        $switchedOff->update(['is_active' => false]);
        $group->members()->attach([$saver->id => ['institution_id' => $this->institution->id, 'share_capital' => 5000], $switchedOff->id => ['institution_id' => $this->institution->id]]);
        $this->actingAs($this->director);

        $this->put(route('clients.groups.update', $group), ['name' => 'Renamed', 'member_ids' => [$new->id]])->assertSessionHasErrors('general');
        $this->assertSame('Umoja', $group->fresh()->name);
        $this->put(route('clients.groups.update', $group), ['name' => 'Renamed', 'member_ids' => [$saver->id, $new->id]])->assertSessionHasNoErrors();
        $this->delete(route('clients.groups.members.remove', [$group, $saver]))->assertSessionHasErrors('general');
        $this->delete(route('clients.groups.members.remove', [$group, $new]))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$saver->id, $switchedOff->id], $group->members()->pluck('clients.id')->all());
    }

    public function test_a_vicoba_member_with_meetings_is_kept_even_at_zero_savings(): void
    {
        $group = $this->unused('group');
        $group->update(['is_vicoba' => true]);
        $client = $this->createClient($this->institution);
        $group->members()->attach($client->id, ['institution_id' => $this->institution->id]);
        $member = $group->members()->first()->pivot;
        $meeting = $group->meetings()->create(['institution_id' => $this->institution->id, 'meeting_no' => 1, 'meeting_date' => today(), 'week_number' => 1]);
        $item = VicobaMeetingItem::create(['institution_id' => $this->institution->id, 'meeting_id' => $meeting->id, 'member_id' => $member->id, 'client_id' => $client->id]);

        $this->actingAs($this->director)->delete(route('vicoba.member.destroy', [$group, $member->id]))->assertSessionHasErrors('member');

        $this->assertModelExists($item);
    }

    public function test_a_decided_loan_is_neither_deleted_nor_loses_its_collateral(): void
    {
        $collateral = $this->unused('collateral');
        $collateral->loan->update(['status' => 'Approved']);
        $this->actingAs($this->director);

        $this->delete(route('records.destroy', ['loan', $collateral->loan_id]))->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['collateral', $collateral->id]))->assertSessionHasErrors('general');

        $this->assertModelExists($collateral);
        $this->assertSame('Approved', Loan::find($collateral->loan_id)->status);
    }

    public function test_a_draft_journal_is_rewritten_but_a_posted_one_is_not(): void
    {
        $journal = $this->unused('journal');
        [$cash, $bank] = Coa::where('institution_id', $this->institution->id)->whereIn('code', ['1000', '1100'])->orderBy('code')->pluck('id');
        $new = ['entry_date' => today()->toDateString(), 'description' => 'Banked more', 'lines' => [['coa_id' => $bank, 'debit' => 900], ['coa_id' => $cash, 'credit' => 900]]];
        $this->actingAs($this->director);

        $this->get(route('accounting.journals.edit', $journal))->assertOk()->assertSee('Banking');
        $this->put(route('accounting.journals.update', $journal), $new)->assertSessionHasNoErrors();
        $this->assertSame([900.0, 900.0, 2], [(float) $journal->lines()->sum('debit'), (float) $journal->lines()->sum('credit'), $journal->lines()->count()]);
        $this->put(route('accounting.journals.update', $journal), [...$new, 'lines' => [['coa_id' => $bank, 'debit' => 900], ['coa_id' => $cash, 'credit' => 800]]])->assertSessionHasErrors('general');

        $this->post(route('accounting.journals.post', $journal));
        $this->put(route('accounting.journals.update', $journal), $new)->assertForbidden();
        $this->delete(route('records.destroy', ['journal', $journal->id]))->assertSessionHasErrors('general');
        $this->assertSame(2, $journal->lines()->count());
    }

    public function test_an_account_the_system_posts_to_is_kept(): void
    {
        $cash = Coa::where('institution_id', $this->institution->id)->where('code', '1000')->first();

        $this->actingAs($this->director)->delete(route('accounting.coa.destroy', $cash))->assertSessionHasErrors('general');

        $this->assertModelExists($cash);
    }

    public function test_changing_a_recurring_deposit_changes_its_installments_until_money_is_paid(): void
    {
        $deposit = $this->unused('recurring-deposit');
        $installment = $deposit->installments()->create(['installment_no' => 1, 'amount' => 10000, 'due_date' => today(), 'status' => 'Pending']);
        $this->actingAs($this->director);

        $this->put(route('records.update', ['recurring-deposit', $deposit->id]), ['installment_amount' => 15000, 'interest_rate' => 8])->assertSessionHasNoErrors();
        $this->assertEquals(15000, $installment->fresh()->amount);

        $deposit->update(['paid_installments' => 1, 'balance' => 15000]);
        $this->put(route('records.update', ['recurring-deposit', $deposit->id]), ['installment_amount' => 20000, 'interest_rate' => 8])->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['recurring-deposit', $deposit->id]))->assertSessionHasErrors('general');
        $this->assertEquals(15000, $deposit->fresh()->installment_amount);
    }

    public function test_an_employee_handles_only_their_own_waiting_request(): void
    {
        [$mine, $theirs] = [$this->unused('leave'), $this->unused('leave')];
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $mine->employee->update(['user_id' => $cashier->id]);
        $new = ['leave_type' => 'Annual', 'leave_from' => today()->addDays(10)->toDateString(), 'leave_to' => today()->addDays(14)->toDateString()];
        $this->actingAs($cashier);

        $this->put(route('records.update', ['leave', $mine->id]), $new)->assertSessionHasNoErrors()->assertRedirect(route('hr.me'));
        $this->assertSame(5, (int) $mine->fresh()->total_days);
        $this->put(route('records.update', ['leave', $mine->id]), [...$new, 'leave_to' => today()->addDays(90)->toDateString()])->assertSessionHasErrors('leave_type');
        $this->delete(route('records.destroy', ['leave', $theirs->id]))->assertForbidden();

        $mine->fresh()->update(['status' => 'Approved']);
        $this->delete(route('records.destroy', ['leave', $mine->id]))->assertSessionHasErrors('general');
        $this->assertModelExists($mine);
    }

    public function test_a_colleague_cannot_change_a_follow_up_they_did_not_write(): void
    {
        $followUp = $this->unused('follow-up');

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->delete(route('records.destroy', ['follow-up', $followUp->id]))->assertSessionHasErrors('general');

        $this->assertModelExists($followUp);
    }

    public function test_complaints_and_suspicious_transactions_are_never_deleted_and_lock_once_finished(): void
    {
        [$complaint, $str] = [$this->unused('complaint'), $this->unused('str')];
        $this->actingAs($this->director);

        $this->delete(route('records.destroy', ['complaint', $complaint->id]))->assertNotFound();
        $this->delete(route('records.destroy', ['str', $str->id]))->assertNotFound();
        $complaint->update(['status' => 'Resolved']);
        $str->update(['status' => 'Filed']);

        $this->get(route('records.edit', ['complaint', $complaint->id]))->assertRedirect(route('compliance.complaints'));
        $this->get(route('records.edit', ['str', $str->id]))->assertRedirect(route('compliance.str'));
    }

    public function test_an_unused_branch_is_deleted_but_a_used_or_last_one_is_kept(): void
    {
        [$used, $empty] = [$this->unused('branch'), $this->unused('branch')];
        $this->createClient($this->institution)->update(['branch_id' => $used->id]);
        $this->actingAs($this->director);

        $this->delete(route('records.destroy', ['branch', $used->id]))->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['branch', $empty->id]))->assertSessionHasNoErrors();
        Client::query()->update(['branch_id' => null]);
        $this->delete(route('records.destroy', ['branch', $used->id]))->assertSessionHasErrors('general');

        $this->assertSame([$used->id], Branch::withoutGlobalScopes()->where('institution_id', $this->institution->id)->pluck('id')->all());
    }

    public function test_a_loan_fund_with_money_cannot_be_closed(): void
    {
        $account = $this->unused('loan-fund-account');
        $account->update(['balance' => 1000]);

        $this->actingAs($this->director)->put(route('records.update', ['loan-fund-account', $account->id]), ['name' => 'Owners', 'status' => 'Closed'])->assertSessionHasErrors('status');
    }

    public function test_someone_without_the_right_is_refused(): void
    {
        $cashier = $this->createStaff($this->institution, 'Cashier');

        foreach (['client', 'loan-product', 'charge', 'staff-record', 'branch', 'user', 'complaint'] as $kind) {
            $this->actingAs($cashier)->get(route('records.edit', [$kind, $this->unused($kind)->id]))->assertForbidden();
        }
        $this->actingAs($this->director)->get('/records/nothing/1/edit')->assertNotFound();
        $this->get(route('saas.lists'))->assertForbidden();
    }

    public function test_the_platform_owner_chooses_an_institution_before_changing_its_records(): void
    {
        $charge = $this->unused('charge');

        $this->actingAs($this->createStaff(null, 'Super'))->delete(route('records.destroy', ['charge', $charge->id]))->assertForbidden();

        $this->assertModelExists($charge);
    }

    public function test_the_platform_owner_keeps_the_shared_lists(): void
    {
        $this->actingAs($this->createStaff(null, 'Super'));

        $this->post(route('saas.lists.store', 'sector'), ['name' => 'Fishing', 'code' => 'FSH'])->assertSessionHasNoErrors();
        $this->post(route('saas.lists.store', 'sector'), ['name' => 'Fishing'])->assertSessionHasErrors('name');
        $this->post(route('saas.lists.store', 'collateral-type'), ['name' => 'Boat', 'code' => 'BOAT', 'is_active' => 1])->assertSessionHasNoErrors();
        [$sector, $type] = [Sector::where('name', 'Fishing')->first(), CollateralType::where('code', 'BOAT')->first()];
        $this->get(route('saas.lists'))->assertOk()->assertSee('Fishing')->assertSee('Boat');
        $this->put(route('records.update', ['sector', $sector->id]), ['name' => 'Fishing and boats', 'code' => 'FSH'])->assertSessionHasNoErrors();
        $this->assertSame('Fishing and boats', $sector->fresh()->name);

        $this->createClient($this->institution)->update(['sector_id' => $sector->id]);
        $this->delete(route('records.destroy', ['sector', $sector->id]))->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['collateral-type', $type->id]))->assertSessionHasNoErrors();
        $this->assertModelMissing($type);
    }

    public function test_an_institution_or_plan_goes_only_while_nobody_uses_it(): void
    {
        $empty = $this->createInstitution('EMPTY');
        $plan = Plan::create(['name' => 'Odd', 'code' => 'ODD', 'monthly_price' => 1000, 'is_active' => true]);
        $this->actingAs($this->createStaff(null, 'Super'));

        $this->delete(route('records.destroy', ['institution', $this->institution->id]))->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['institution', $empty->id]))->assertSessionHasNoErrors();
        $this->delete(route('records.destroy', ['plan', $plan->id]))->assertSessionHasNoErrors();

        $this->assertModelExists($this->institution);
        $this->assertModelMissing($empty);
        $this->assertSame(0, Coa::withoutGlobalScopes()->whereNull('institution_id')->count());
    }

    public function test_insurer_records_are_deleted_only_while_unused(): void
    {
        $insurer = $this->createInsurer();
        $this->actingAs($this->createInsuranceStaff($insurer));
        $quote = $this->createQuote($insurer);
        $treaty = $this->createTreaty($insurer, 'Quota share');

        $this->delete(route('records.destroy', ['ins-customer', $quote->customer_id]))->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['ins-product', $quote->product_id]))->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['ins-reinsurer', $treaty->shares->first()->reinsurer_id]))->assertSessionHasErrors('general');
        $this->put(route('records.update', ['ins-treaty', $treaty->id]), ['name' => 'Main treaty', 'ends_on' => $treaty->ends_on->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('Main treaty', $treaty->fresh()->name);

        $this->delete(route('records.destroy', ['ins-quotation', $quote->id]))->assertSessionHasNoErrors();
        $this->delete(route('records.destroy', ['ins-customer', $quote->customer_id]))->assertSessionHasNoErrors();
        $this->delete(route('records.destroy', ['ins-product', $quote->product_id]))->assertSessionHasNoErrors();
        $this->assertModelMissing($quote);
    }

    public function test_an_issued_policy_is_not_deleted(): void
    {
        $insurer = $this->createInsurer();
        $this->actingAs($this->createInsuranceStaff($insurer));
        $policy = $this->issuePolicy($insurer);

        $this->delete(route('records.destroy', ['ins-quotation', $policy->id]))->assertSessionHasErrors('general');

        $this->assertModelExists($policy);
    }

    /** @return array<string, string> The values a browser would send from the edit form. */
    private function shown(string $html): array
    {
        $page = new \DOMDocument;
        @$page->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new \DOMXPath($page);
        $form = '//form[contains(@action, "/records/") and contains(@class, "card")]';
        $values = [];
        foreach ($xpath->query("{$form}//input[@name and not(starts-with(@name, '_'))]") as $input) {
            if ($input->getAttribute('type') !== 'checkbox' || $input->hasAttribute('checked')) {
                $values[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }
        foreach ($xpath->query("{$form}//textarea") as $text) {
            $values[$text->getAttribute('name')] = trim($text->textContent);
        }
        foreach ($xpath->query("{$form}//select") as $select) {
            $chosen = $xpath->query('.//option[@selected]', $select)->item(0) ?? $xpath->query('.//option', $select)->item(0);
            $values[$select->getAttribute('name')] = $chosen->getAttribute('value');
        }

        return $values;
    }
}
