<?php

namespace Tests\Feature;

use App\Http\Middleware\ClientPages;
use App\Models\ClickpesaTransaction;
use App\Models\FamilyMember;
use App\Models\InstitutionSetting;
use App\Models\OutgoingMessage;
use App\Models\VicobaControlReport;
use App\Models\VicobaLoan;
use App\Models\VicobaMeeting;
use App\Services\GatewayPayments;
use App\Services\VicobaNotices;
use App\Services\VicobaPapers;
use App\Support\Tenant;
use App\Support\VicobaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RunsVicobaGroup;
use Tests\TestCase;

/** What a member of a group sees and is told, and what the law asks of the group. */
class VicobaMemberTest extends TestCase
{
    use RefreshDatabase, RunsVicobaGroup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startGroup();
    }

    /** Open the page of the client as the first member. */
    private function asMember(int $at = 0): void
    {
        InstitutionSetting::setValue($this->institution->id, 'portal_on', '1');
        auth()->logout();
        Tenant::clear();
        $this->withSession([ClientPages::SESSION => ['institution' => $this->institution->id, 'client' => $this->members[$at]->client_id, 'at' => now()->timestamp]]);
    }

    private function withLoan(): VicobaLoan
    {
        $this->meet([['shares' => 10, 'social_fund' => 1000], ['shares' => 10]], 20);
        $this->meet([['loan_disbursed' => 5000]], 19);

        return VicobaLoan::sole();
    }

    public function test_a_member_sees_their_place_in_the_group_and_nobody_elses(): void
    {
        $this->withLoan();
        $this->asMember();

        $this->get(route('portal.home', 'TST'))->assertOk()->assertSee('Umoja')->assertSee('Unadaiwa TZS 5,500');
        $this->get(route('portal.group', ['TST', $this->members[0]->id]))->assertOk()->assertSee('Mkopo uliopokea')->assertSee('TZS 10,000')->assertDontSee('Lipa kwa simu');
        $this->get(route('portal.group', ['TST', $this->members[1]->id]))->assertNotFound();
        $this->post(route('portal.group.pay', ['TST', $this->members[1]->id, VicobaLoan::sole()->id]), ['amount' => 1000])->assertNotFound();
    }

    public function test_a_loan_of_the_group_is_paid_by_phone_and_the_money_waits_with_the_institution(): void
    {
        $loan = $this->withLoan();
        foreach (['enabled' => '1', 'client_id' => 'id', 'api_key' => 'key'] as $name => $value) {
            InstitutionSetting::setValue($this->institution->id, 'clickpesa_'.$name, $value);
        }
        Http::fake(['*/generate-token' => Http::response(['success' => true, 'token' => 'Bearer t']), '*/initiate-ussd-push-request' => Http::response(['id' => 'X', 'status' => 'PROCESSING']), '*' => Http::response(['status' => 'SUCCESS', 'id' => 'X', 'collectedAmount' => '2000'])]);
        $director = auth()->user();
        $this->asMember();
        $this->post(route('portal.group.pay', ['TST', $this->members[0]->id, $loan->id]), ['amount' => 9000])->assertSessionHasErrors('amount');
        $this->post(route('portal.group.pay', ['TST', $this->members[0]->id, $loan->id]), ['amount' => 2000])->assertSessionHasNoErrors();

        $asked = ClickpesaTransaction::withoutGlobalScopes()->sole();
        $this->assertSame([$loan->id, null], [(int) $asked->vicoba_loan_id, $asked->loan_id]);
        app(GatewayPayments::class)->confirm($asked);
        app(GatewayPayments::class)->confirm($asked);
        $this->assertSame([3500.0, 2000.0], [(float) $loan->refresh()->balance, (float) $this->group->refresh()->office_money]);
        $this->assertBooksAgree(withUs: 2000);

        $this->actingAs($director)->post(route('vicoba.box.move'), ['group_id' => $this->group->id, 'from_place' => 'office', 'to_place' => 'bank', 'amount' => 2000, 'day' => today()->toDateString(), 'reference' => 'T1'])->assertSessionHasNoErrors();
        $this->assertBooksAgree();
    }

    public function test_the_passbook_keeps_each_cycle_apart_and_shows_what_happened_between_meetings(): void
    {
        $loan = $this->withLoan();
        $this->post(route('vicoba.loans.pay', $loan), ['amount' => 5500, 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('vicoba.shares.give'), ['member_id' => $this->members[1]->id, 'to_member_id' => $this->members[0]->id, 'shares' => 2, 'reason' => 'Zawadi'])->assertSessionHasNoErrors();
        $page = $this->get(route('vicoba.passbook', $this->members[0]))->assertOk();
        $book = $page->viewData('book');
        $this->assertSame([12000.0, 16500.0, 5000.0], [$book['rows'][0]['shares'], $book['totals']['in'], $book['totals']['out']]);
        $page->assertSee('Shares received from '.$this->members[1]->name);

        $this->post(route('vicoba.shareout.execute', $this->group), ['early' => 1])->assertSessionHasNoErrors();
        $this->post(route('vicoba.cycle.start', $this->group));
        $this->assertSame(0, $this->get(route('vicoba.passbook', $this->members[0]))->viewData('book')['rows']->count());
        $this->get(route('vicoba.passbook', [$this->members[0], 'cycle' => 1]))->assertOk()->assertSee('Share-out')->assertSee('The cycle ended on');
    }

    public function test_members_are_told_by_sms_only_when_it_is_switched_on(): void
    {
        $this->meet([['shares' => 1]], 3);
        $this->assertSame(0, OutgoingMessage::count());

        $this->put(route('vicoba.notices'), ['vicoba_receipts' => '1', 'vicoba_reminders' => '1'])->assertSessionHasNoErrors();
        $this->meet([['shares' => 2]], 2);
        $this->assertStringContainsString('hisa TZS 2,000', OutgoingMessage::sole()->text);

        $this->group->update(['vicoba_config' => ['meeting_day' => today()->addDay()->englishDayOfWeek, 'meeting_place' => 'Shuleni'] + $this->group->config]);
        $this->assertSame(3, app(VicobaNotices::class)->remindAll());
        $this->assertSame(0, app(VicobaNotices::class)->remindAll());
        $this->assertStringContainsString('Shuleni', OutgoingMessage::latest('id')->first()->text);
    }

    public function test_the_family_of_a_member_who_died_is_paid_by_their_shares(): void
    {
        $this->meet([['shares' => 10]], 5);
        foreach (['Asha' => 60, 'Juma' => 40] as $name => $share) {
            FamilyMember::create(['institution_id' => $this->institution->id, 'client_id' => $this->members[0]->client_id, 'full_name' => $name, 'relationship' => 'Child', 'is_heir' => true, 'heir_share' => $share]);
        }
        $this->post(route('vicoba.members.leave', $this->members[0]), ['reason' => 'Amefariki', 'died' => '1'])->assertSessionHasErrors(['died_on', 'certificate']);
        $this->post(route('vicoba.members.leave', $this->members[0]), ['reason' => 'Amefariki', 'died' => '1', 'died_on' => today()->subDay()->toDateString(), 'certificate' => 'D-77'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vicoba_fund_ledger', ['type' => 'Share_Withdrawn', 'amount' => 6000]);
        $this->assertDatabaseHas('vicoba_fund_ledger', ['type' => 'Share_Withdrawn', 'amount' => 4000]);
        $this->assertNotNull($this->members[0]->client->refresh()->died_on);
        $this->assertBooksAgree();
    }

    public function test_a_debt_to_the_group_is_seen_by_the_lender_only_with_consent(): void
    {
        $this->withLoan();
        $client = $this->members[0]->client;
        $client->update(['consent_shared' => false]);
        $this->assertSame([0.0, true], [$client->vicobaDebts()['owed'], $client->vicobaDebts()['isHidden']]);

        $this->put(route('vicoba.consent', $this->group), ['clients' => [$client->id], 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([5500.0, ['Umoja']], [$client->refresh()->vicobaDebts()['owed'], $client->vicobaDebts()['groups']]);
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Owes TZS 5,500 to Umoja');
    }

    public function test_members_are_grown_up_and_never_more_than_fifty(): void
    {
        $person = ['first_name' => 'Neema', 'last_name' => 'Moshi', 'gender' => 'Female', 'phone' => '0711000111'];
        $this->post(route('vicoba.members.store', $this->group), ['people' => [$person + ['date_of_birth' => today()->subYears(17)->toDateString()]]])->assertSessionHasErrors('people.0.date_of_birth');

        foreach (range(4, 50) as $number) {
            VicobaRules::join($this->group, $this->createClient($this->institution));
        }
        $this->post(route('vicoba.members.store', $this->group), ['people' => [$person]])->assertSessionHasErrors('general');
        $this->assertSame(50, $this->group->vicobaMembers()->count());
        $this->assertDatabaseMissing('clients', ['first_name' => 'Neema']);
    }

    public function test_the_person_for_internal_control_writes_a_report_from_the_facts(): void
    {
        $this->meet([['shares' => 10], ['shares' => 5]], 5, ['cash_counted' => 14000]);
        $checks = array_fill_keys(['records', 'register', 'loan_forms', 'minutes', 'money', 'duties', 'reports'], 'good');
        $report = ['from_day' => today()->subDays(10)->toDateString(), 'to_day' => today()->toDateString()];
        $this->post(route('vicoba.control.store', $this->group), $report + ['checks' => $checks])->assertSessionHasErrors('general');

        $this->put(route('vicoba.control.person', $this->group), ['name' => 'Mwalimu Kessy', 'education' => 'Form four certificate'])->assertSessionHasNoErrors();
        $this->post(route('vicoba.control.store', $this->group), $report + ['checks' => ['money' => 'bad'] + $checks])->assertSessionHasErrors('findings');
        $this->post(route('vicoba.control.store', $this->group), $report + ['checks' => ['money' => 'bad'] + $checks, 'findings' => 'Shilingi 1,000 hazipo'])->assertSessionHasNoErrors();

        $saved = VicobaControlReport::sole();
        $this->assertSame(['1, TZS 1,000', true], [$saved->figures['different']['value'], $saved->figures['different']['isBad']]);
        $this->put(route('vicoba.control.mark', $saved), ['what' => 'settled_on', 'day' => today()->toDateString()])->assertSessionHasErrors('general');
        $this->put(route('vicoba.control.mark', $saved), ['what' => 'presented_on', 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->get(route('vicoba.control'))->assertOk()->assertSee('Mwalimu Kessy')->assertSee($saved->report_no);
        $this->get(route('vicoba.control.paper', $saved))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('vicoba.meetings.paper', VicobaMeeting::sole()))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('vicoba.control.paper', $saved->id))->assertNotFound();
    }

    public function test_the_report_of_a_quarter_is_marked_only_after_it_ended(): void
    {
        $now = today()->toImmutable();
        $last = $now->subQuarterNoOverflow();
        $this->put(route('vicoba.quarter.sent', $this->group), ['quarter' => $now->year.'-'.$now->quarter])->assertSessionHasErrors('general');
        $this->put(route('vicoba.quarter.sent', $this->group), ['quarter' => $last->year.'-'.$last->quarter])->assertSessionHasNoErrors();
        $this->assertSame($last->year.'-'.$last->quarter, $this->group->refresh()->quarter_sent);
    }

    public function test_staff_are_told_of_quarterly_reports_not_yet_sent(): void
    {
        $this->group->forceFill(['created_at' => today()->subYear()])->save();
        $other = $this->createStaff($this->institution, 'Director');
        app(VicobaNotices::class)->quarterWaits();
        $this->assertSame(1, $other->notifications()->count());
    }

    public function test_the_register_says_what_the_law_still_asks(): void
    {
        $checks = collect(app(VicobaPapers::class)->registration($this->group))->keyBy('label');
        $this->assertFalse($checks['Between 10 and 50 members']['ok']);
        $this->assertFalse($checks['Every member signed the consent to share credit information (regulation 27)']['ok']);
    }
}
