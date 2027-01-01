<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\BotMsp2Return;
use App\Models\Coa;
use App\Models\CreditLine;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\PayrollEmployee;
use App\Models\PayrollSalary;
use App\Models\Signature;
use App\Models\Signing;
use App\Models\User;
use App\Services\LoanPayouts;
use App\Services\Payroll;
use App\Services\Signings;
use App\Support\Pictures;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SigningTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    /** @var array<string, User> */
    private array $staff = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo('2026-10-01 09:00');
        $this->institution = $this->createInstitution();
        $this->institution->update(['installed_apps' => null]);
        foreach (['officer' => 'Loan Officer', 'accountant' => 'Accountant', 'director' => 'Director', 'cashier' => 'Cashier'] as $name => $type) {
            $this->staff[$name] = $this->withSignature($this->createStaff($this->institution, $type), ucfirst($name).' Person');
        }
    }

    private function withSignature(User $user, string $name): User
    {
        $picture = Pictures::bytes(function (): void {
            $image = imagecreatetruecolor(60, 20);
            imagepng($image);
        });
        $user->forceFill(['name' => $name, 'signature_path' => Pictures::store($picture, 'signatures/'.$user->id, 'png')])->save();

        return $user;
    }

    private function as(string $who): static
    {
        return $this->actingAs($this->staff[$who]->fresh());
    }

    /** @param  list<string>  $kinds */
    private function switchOn(array $kinds = ['loan']): TestResponse
    {
        return $this->as('director')->post(route('approvals.signatures.rules'), ['on' => $kinds]);
    }

    private function sign(string $who, string $kind, mixed $subject, string $ref = '', array $more = []): TestResponse
    {
        $this->as($who);
        $state = app(Signings::class)->state($kind, $subject->fresh(), $this->staff[$who], $ref);

        return $this->post(route('approvals.sign', [$kind, $subject->id]), ['seen' => $state['seen'] ?? str_repeat('0', 64), 'ref' => $ref, ...$more]);
    }

    private function signedLoan(): Loan
    {
        $loan = $this->createLoan($this->institution);
        foreach (['officer', 'accountant', 'director'] as $who) {
            $this->sign($who, 'loan', $loan)->assertSessionHasNoErrors();
        }

        return $loan->refresh();
    }

    private function payOut(string $who, Loan $loan): TestResponse
    {
        return $this->as($who)->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-10-01', ...$this->toBank()]);
    }

    public function test_a_loan_is_approved_by_the_third_signature_only(): void
    {
        $this->switchOn()->assertSessionHasNoErrors();
        $loan = $this->createLoan($this->institution);

        $this->sign('officer', 'loan', $loan)->assertSessionHasNoErrors();
        $this->sign('accountant', 'loan', $loan)->assertSessionHasNoErrors();
        $this->assertSame('Pending', $loan->refresh()->status);
        $this->sign('director', 'loan', $loan)->assertSessionHasNoErrors();

        $this->assertSame('Approved', $loan->refresh()->status);
        $this->assertSame($this->staff['director']->id, $loan->approved_by);
        $signing = Signing::where('signable_id', $loan->id)->sole();
        $this->assertTrue($signing->isComplete() && $signing->isUntouched());
        $this->assertSame(['Officer Person', 'Accountant Person', 'Director Person'], $signing->signatures->pluck('name')->all());
    }

    public function test_the_steps_are_signed_in_their_order_by_their_role(): void
    {
        $this->switchOn();
        $loan = $this->createLoan($this->institution);

        $this->sign('director', 'loan', $loan)->assertSessionHasErrors('general');
        $this->sign('cashier', 'loan', $loan)->assertSessionHasErrors('general');
        $this->assertSame(0, Signature::count());
        $this->sign('officer', 'loan', $loan)->assertSessionHasNoErrors();
        $this->sign('officer', 'loan', $loan)->assertSessionHasErrors('general');
        $this->assertSame(1, Signature::count());
    }

    public function test_one_person_with_two_roles_signs_once(): void
    {
        $this->staff['second'] = $this->withSignature($this->createStaff($this->institution, 'Director'), 'Second Director');
        $this->staff['third'] = $this->withSignature($this->createStaff($this->institution, 'Director'), 'Third Director');
        $this->as('director')->post(route('approvals.signatures.rules'), ['on' => ['loan'], 'role' => ['loan' => ['director', 'director', 'director']]])->assertSessionHasNoErrors();
        $loan = $this->createLoan($this->institution);

        $this->sign('director', 'loan', $loan)->assertSessionHasNoErrors();
        $this->sign('director', 'loan', $loan)->assertSessionHasErrors('general');
        $this->sign('second', 'loan', $loan)->assertSessionHasNoErrors();
        $this->assertSame('Pending', $loan->refresh()->status);
    }

    public function test_nobody_approves_past_the_signatures(): void
    {
        $this->switchOn();
        $loan = $this->createLoan($this->institution);

        $this->as('director')->post(route('loans.approve', $loan))->assertSessionHasErrors('general');
        $this->assertSame('Pending', $loan->refresh()->status);
        $this->expectException(\DomainException::class);
        $loan->update(['status' => 'Approved']);
    }

    public function test_a_changed_loan_is_signed_from_the_beginning(): void
    {
        $this->switchOn();
        $loan = $this->createLoan($this->institution);
        $this->sign('officer', 'loan', $loan);
        $this->sign('accountant', 'loan', $loan);
        $seen = app(Signings::class)->state('loan', $loan->fresh(), $this->staff['director'])['seen'];

        $loan->update(['approved_amount' => 250000]);
        $this->as('director')->post(route('approvals.sign', ['loan', $loan->id]), ['seen' => $seen])->assertSessionHasErrors('general');
        $this->sign('director', 'loan', $loan)->assertSessionHasErrors('general');
        $this->sign('officer', 'loan', $loan)->assertSessionHasNoErrors();

        $this->assertSame([Signing::VOID, Signing::OPEN], Signing::orderBy('id')->pluck('status')->all());
        $this->assertSame('Pending', $loan->refresh()->status);
    }

    public function test_a_signer_sends_a_loan_back_even_after_it_was_approved(): void
    {
        $this->switchOn();
        $loan = $this->signedLoan();

        $this->as('cashier')->post(route('approvals.send_back', ['loan', $loan->id]), ['reason' => 'No'])->assertSessionHasErrors('general');
        $this->as('director')->post(route('approvals.send_back', ['loan', $loan->id]), ['reason' => 'Lend less'])->assertSessionHasNoErrors();

        $this->assertSame('Pending', $loan->refresh()->status);
        $this->assertNull($loan->approved_by);
        $this->assertSame('Lend less', Signing::sole()->void_reason);
        $this->as('officer')->get(route('loans.show', $loan))->assertOk()->assertSee('Lend less');
    }

    public function test_who_signed_a_loan_does_not_pay_it_out(): void
    {
        $this->switchOn();
        $loan = $this->signedLoan();

        $this->payOut('director', $loan)->assertSessionHasErrors('general');
        $this->assertSame('Approved', $loan->refresh()->status);
        app(LoanPayouts::class)->payOut($loan, now(), 'Bank', $this->staff['cashier']->id);
        $this->assertSame('Disbursed', $loan->refresh()->status);
    }

    public function test_a_loan_changed_after_the_signatures_is_not_paid_out(): void
    {
        $this->switchOn();
        $loan = $this->signedLoan();
        DB::table('loans')->where('id', $loan->id)->update(['approved_amount' => 900000]);

        $this->expectExceptionMessage('no longer what was signed');
        app(LoanPayouts::class)->payOut($loan->fresh(), now(), 'Bank', $this->staff['cashier']->id);
    }

    public function test_a_signature_changed_in_the_database_is_noticed(): void
    {
        $this->switchOn();
        $loan = $this->signedLoan();
        $code = Signing::sole()->check_code;
        $this->get(route('signings.check', $code))->assertOk()->assertSee('These signatures are true');

        DB::table('signatures')->where('step', 3)->update(['name' => 'Somebody Else']);

        $this->get(route('signings.check', $code))->assertOk()->assertSee('We do not know this paper')->assertDontSee('Somebody Else');
        $this->assertNull(app(Signings::class)->finished('loan', $loan));
    }

    public function test_the_check_page_keeps_the_borrower_and_the_amount_to_itself(): void
    {
        $this->switchOn();
        $loan = $this->signedLoan();
        auth()->logout();
        Tenant::clear();

        $page = $this->get(route('signings.check', Signing::withoutGlobalScopes()->sole()->check_code))->assertOk()->assertSee($loan->loan_no)->assertSee('Director Person');
        $page->assertDontSee($loan->client->last_name)->assertDontSee('300,000')->assertDontSee('300000');
        $this->get(route('signings.check', str_repeat('A', 16)))->assertOk()->assertSee('We do not know this paper');
    }

    public function test_loans_approved_before_are_paid_out_as_before(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Approved']);
        $this->switchOn();

        app(LoanPayouts::class)->payOut($loan, now(), 'Bank', $this->staff['cashier']->id);

        $this->assertSame('Disbursed', $loan->refresh()->status);
    }

    public function test_nothing_changes_while_it_is_off(): void
    {
        $loan = $this->createLoan($this->institution);
        $this->as('director')->get(route('loans.show', $loan))->assertOk()->assertSee('approveModal')->assertDontSee('sign-steps');

        $this->as('director')->post(route('loans.approve', $loan))->assertSessionHasNoErrors();

        $this->assertSame('Approved', $loan->refresh()->status);
        $this->assertSame(0, Signing::count());
    }

    /** @return array<string, array{string}> */
    public static function neededPeople(): array
    {
        return ['no accountant' => ['accountant'], 'nobody left to pay' => ['cashier']];
    }

    #[DataProvider('neededPeople')]
    public function test_it_is_not_switched_on_without_enough_people(string $who): void
    {
        $this->staff[$who]->update(['is_active' => false]);

        $this->switchOn()->assertSessionHasErrors('general');

        $this->assertFalse(app(Signings::class)->isOn('loan', $this->institution->id));
    }

    public function test_a_signature_picture_is_needed_and_only_ones_own(): void
    {
        $this->switchOn();
        $this->staff['officer']->forceFill(['signature_path' => null])->save();
        $loan = $this->createLoan($this->institution);

        $this->sign('officer', 'loan', $loan)->assertSessionHasErrors('general');
        $this->as('officer')->get(route('loans.show', $loan))->assertOk()->assertSee('Put in my signature');
        $super = $this->withSignature($this->createStaff(null, 'Super'), 'Owner');
        // The platform has no part in the papers of an institution.
        $this->actingAs($super)->post(route('approvals.sign', ['loan', $loan->id]), ['seen' => app(Signings::class)->state('loan', $loan->fresh(), $super)['seen']])->assertForbidden();

        $this->assertSame(0, Signature::count());
    }

    public function test_the_loan_of_another_institution_cannot_be_signed(): void
    {
        $this->switchOn();
        Tenant::set(null);
        $other = $this->createLoan($this->createInstitution('OTH'));

        $this->as('officer')->post(route('approvals.sign', ['loan', $other->id]), ['seen' => str_repeat('0', 64)])->assertNotFound();
    }

    public function test_each_person_sees_only_what_waits_for_them(): void
    {
        $this->switchOn();
        $loan = $this->createLoan($this->institution);

        $this->as('officer')->get(route('approvals.index'))->assertOk()->assertSee('Waiting for your signature')->assertSee($loan->loan_no);
        $this->as('director')->get(route('approvals.index'))->assertOk()->assertDontSee('Waiting for your signature');
        $this->sign('officer', 'loan', $loan);
        $this->sign('accountant', 'loan', $loan);
        $this->as('director')->get(route('approvals.index'))->assertSee('Waiting for your signature');
        $this->as('director')->get(route('loans.applications'))->assertOk()->assertDontSee('title="Approve"', false);
    }

    public function test_the_agreement_carries_the_signatures_when_all_signed(): void
    {
        $this->switchOn();
        $loan = $this->signedLoan();
        $signing = app(Signings::class)->finished('loan', $loan);

        $this->assertNotNull($signing);
        $this->assertStringStartsWith('%PDF', $this->as('officer')->get(route('loans.agreement', $loan))->assertOk()->getContent());
        $this->assertStringContainsString($signing->code(), view('components.pdf.signed', ['signing' => $signing, 'isSmall' => false])->render());
    }

    public function test_the_salaries_of_a_month_are_posted_by_the_second_signature(): void
    {
        $this->switchOn(['payroll'])->assertSessionHasNoErrors();
        $employee = PayrollEmployee::create(['institution_id' => $this->institution->id, 'emp_no' => 'E1', 'first_name' => 'Asha', 'last_name' => 'Juma', 'joining_date' => '2024-01-01', 'basic_salary' => 500000, 'status' => 'Active']);
        $this->as('accountant');
        app(Payroll::class)->run('2026-09');
        $salary = PayrollSalary::where('employee_id', $employee->id)->sole();

        $this->post(route('payroll.approve_all'), ['month' => '2026-09'])->assertSessionHasErrors('general');
        $this->post(route('payroll.salary.approve', $salary))->assertSessionHasErrors('general');
        $this->sign('accountant', 'payroll', $this->institution, '2026-09')->assertSessionHasNoErrors();
        $this->assertSame('Draft', $salary->refresh()->status);
        $this->sign('director', 'payroll', $this->institution, '2026-09')->assertSessionHasNoErrors();

        $this->assertSame('Approved', $salary->refresh()->status);
        $this->assertTrue(JournalEntry::whereKey($salary->journal_id)->exists());
        $this->assertNotNull(app(Signings::class)->ofSalary($salary));
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('Signed PDF');
        $paper = $this->get(route('payroll.payslip', [$salary, 'view' => 'pdf']))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $paper);
        $this->assertSame(1, preg_match_all('~/Type /Page\b(?!s)~', $paper), 'A signed payslip stays on one page');
        $this->assertStringStartsWith('%PDF', $this->get(route('approvals.paper', Signing::sole()))->assertOk()->getContent());
        $this->as('officer')->get(route('approvals.paper', Signing::sole()))->assertForbidden();
    }

    public function test_a_return_is_submitted_by_the_second_signature_and_opened_again_without_them(): void
    {
        $this->switchOn(['bot'])->assertSessionHasNoErrors();
        $return = BotMsp2Return::create(['institution_id' => $this->institution->id, 'year' => 2026, 'quarter' => 3, 'status' => 'draft']);
        $return->entries()->create(['report' => 'msp2_01', 'data' => ['cash' => 100, 'bank' => 20.5]]);

        $this->as('director')->post(route('compliance.bot.submit', $return))->assertSessionHasErrors('general');
        $this->sign('accountant', 'bot', $return)->assertSessionHasNoErrors();
        $this->sign('director', 'bot', $return)->assertSessionHasNoErrors();
        $this->assertTrue($return->refresh()->isSubmitted());
        $this->get(route('compliance.bot.index', ['year' => 2026, 'quarter' => 3]))->assertOk()->assertSee('Signed by all');
        $this->assertStringStartsWith('%PDF', $this->get(route('compliance.bot.print', ['report' => 'msp2_01', 'year' => 2026, 'quarter' => 3, 'view' => 'pdf']))->assertOk()->getContent());

        $code = Signing::sole()->check_code;
        $this->post(route('compliance.bot.reopen', $return))->assertSessionHasNoErrors();
        $this->get(route('signings.check', $code))->assertSee('These signatures were taken back');
    }

    public function test_work_of_a_second_person_is_signed_by_both_and_can_be_printed(): void
    {
        $this->switchOn(['approval'])->assertSessionHasNoErrors();
        $this->post(route('approvals.rules'), ['on' => ['accounting.expenses.store'], 'from' => ['accounting.expenses.store' => 100]]);
        $expense = ['coa_id' => Coa::where('code', '5300')->value('id'), 'amount' => 5000, 'description' => 'Office rent', 'expense_date' => '2026-10-01', 'payment_method' => 'Bank'];
        $this->as('accountant')->post(route('accounting.expenses.store'), $expense)->assertSessionHasNoErrors();
        $held = ApprovalRequest::sole();

        $this->as('director')->post(route('approvals.agree', $held))->assertSessionHasNoErrors();

        $signing = Signing::sole();
        $this->assertSame(['Accountant Person', 'Director Person'], $signing->signatures->pluck('name')->all());
        $this->assertTrue($signing->isComplete());
        $this->get(route('approvals.index'))->assertOk()->assertSee(route('approvals.paper', $signing), false);
        $this->assertStringStartsWith('%PDF', $this->get(route('approvals.paper', $signing))->assertOk()->getContent());
        $this->as('cashier')->get(route('approvals.paper', $signing))->assertForbidden();
    }

    public function test_refused_work_keeps_no_valid_signature(): void
    {
        $this->switchOn(['approval']);
        $this->post(route('approvals.rules'), ['on' => ['accounting.expenses.store'], 'from' => []]);
        $this->as('accountant')->post(route('accounting.expenses.store'), ['coa_id' => Coa::where('code', '5300')->value('id'), 'amount' => 5000, 'description' => 'Rent', 'expense_date' => '2026-10-01', 'payment_method' => 'Bank']);

        $this->as('director')->post(route('approvals.refuse', ApprovalRequest::sole()), ['note' => 'Too much'])->assertSessionHasNoErrors();

        $this->assertSame(Signing::VOID, Signing::sole()->status);
    }

    public function test_an_amount_under_a_credit_line_is_signed_too(): void
    {
        $this->switchOn();
        $product = $this->createLoanProduct($this->institution, ['min_amount' => 1000, 'max_amount' => 5000000, 'min_tenor' => 1, 'max_tenor' => 24]);
        $line = CreditLine::create(['line_no' => 'CL-1', 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id, 'limit_amount' => 1000000, 'status' => CreditLine::OPEN,
            'starts_on' => '2026-09-01', 'ends_on' => '2027-09-01', 'institution_id' => $this->institution->id, 'decided_by' => $this->staff['director']->id]);

        $this->as('officer')->post(route('loans.credit_lines.draw', $line), ['amount' => 200000, 'tenor' => 3])->assertSessionHasNoErrors();

        $this->assertSame('Pending', Loan::sole()->status);
    }

    public function test_switching_off_or_changing_the_steps_ends_the_rounds_going_on(): void
    {
        $this->switchOn();
        $loan = $this->createLoan($this->institution);
        $this->sign('officer', 'loan', $loan);

        $this->switchOn([])->assertSessionHasNoErrors();

        $this->assertSame(Signing::VOID, Signing::sole()->status);
        $this->as('director')->post(route('loans.approve', $loan))->assertSessionHasNoErrors();
        $this->assertSame('Approved', $loan->refresh()->status);
    }

    public function test_only_who_manages_settings_chooses_what_is_signed(): void
    {
        $this->as('accountant')->post(route('approvals.signatures.rules'), ['on' => ['loan']])->assertForbidden();
    }
}
