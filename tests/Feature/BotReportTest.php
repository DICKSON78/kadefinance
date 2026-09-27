<?php

namespace Tests\Feature;

use App\Models\BotMsp2Entry;
use App\Models\BotMsp2Return;
use App\Models\District;
use App\Models\Institution;
use App\Models\Sector;
use App\Models\User;
use Database\Seeders\BotMsp2Seeder;
use Database\Seeders\RegionsDistrictsSectorsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BotReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RegionsDistrictsSectorsSeeder::class);
        $this->seed(BotMsp2Seeder::class);
    }

    private function makeInstitution(): User
    {
        $institution = Institution::create(['name' => 'BOT MFI', 'code' => 'BOT1', 'is_active' => true]);

        return User::create([
            'name' => 'BOT Admin', 'username' => 'bot-admin', 'email' => 'bot@test.co.tz',
            'password' => bcrypt('password'), 'institution_id' => $institution->id,
            'account_type' => 'Director', 'is_active' => true,
        ]);
    }

    private function returnId(): int
    {
        return BotMsp2Return::first()->id;
    }

    public function test_index_lists_the_ten_returns(): void
    {
        $this->actingAs($this->makeInstitution());

        $this->get(route('compliance.bot.index', ['year' => 2026, 'quarter' => 1]))
            ->assertOk()
            ->assertSee('BOT MSP2 Returns')
            ->assertSee('MSP2_01')
            ->assertSee('MSP2_10');
    }

    public function test_saves_single_report_figures(): void
    {
        $user = $this->makeInstitution();
        $this->actingAs($user);

        $this->post(route('compliance.bot.save', ['report' => 'msp2_01']), [
            'year' => 2026, 'quarter' => 1,
            'data' => [
                'cash_in_hand' => '1500000',
                'non_agent_balances' => '3000000',
                'total_assets' => '145000000',
            ],
        ])->assertRedirect();

        $entry = BotMsp2Entry::where('report', 'msp2_01')->first();
        $this->assertNotNull($entry);
        $this->assertEquals(1500000, $entry->data['cash_in_hand']);
        $this->assertEquals(3000000, $entry->data['non_agent_balances']);
    }

    public function test_saves_sector_line_items(): void
    {
        $this->actingAs($this->makeInstitution());
        $sector = Sector::firstOrFail();

        $this->post(route('compliance.bot.save', ['report' => 'msp2_03']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['sector_'.$sector->id => ['borrowers' => '5', 'total' => '12000000']],
        ])->assertRedirect();

        $entry = BotMsp2Entry::where('report', 'msp2_03')->where('reference_type', 'sector')->first();
        $this->assertNotNull($entry);
        $this->assertSame((string) $sector->id, (string) $entry->reference_id);
        $this->assertEquals(5, $entry->data['borrowers']);
        $this->assertEquals(12000000, $entry->data['total']);
    }

    public function test_msp2_07_stores_bank_deposits_and_borrowings(): void
    {
        $this->actingAs($this->makeInstitution());
        $bank = \App\Models\BotBank::firstOrFail();

        $this->post(route('compliance.bot.save', ['report' => 'msp2_07']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['bank_'.$bank->id => [
                'deposit_tzs' => '500000', 'deposit_fx' => '0', 'borrow_tzs' => '0', 'borrow_fx' => '250000',
            ]],
        ])->assertRedirect();

        $rows = BotMsp2Entry::where('report', 'msp2_07')->where('reference_id', $bank->id)->get();
        $this->assertCount(4, $rows);
        $deposit = $rows->firstWhere(fn ($r) => $r->data['transaction_type'] === 'Deposit' && $r->data['currency'] === 'TZS');
        $borrowingFx = $rows->firstWhere(fn ($r) => $r->data['transaction_type'] === 'Borrowing' && $r->data['currency'] === 'OTHERS');
        $this->assertSame('TZS', $deposit->data['currency']);
        $this->assertEquals(500000, $deposit->data['amount']);
        $this->assertSame('OTHERS', $borrowingFx->data['currency']);
        $this->assertEquals(250000, $borrowingFx->data['amount']);
    }

    public function test_msp2_10_adds_new_district_row(): void
    {
        $this->actingAs($this->makeInstitution());
        $district = District::firstOrFail();

        $this->post(route('compliance.bot.save', ['report' => 'msp2_10']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['new' => [
                'district_id' => (string) $district->id,
                'branches' => '3',
                'compulsory_savings' => '500000',
            ]],
        ])->assertRedirect();

        $entry = BotMsp2Entry::where('report', 'msp2_10')->where('reference_id', $district->id)->first();
        $this->assertNotNull($entry);
        $this->assertEquals(3, $entry->data['branches']);
        $this->assertEquals(500000, $entry->data['compulsory_savings']);
    }

    public function test_submit_locks_editing_and_reopen_unlocks(): void
    {
        $this->actingAs($this->makeInstitution());

        $this->post(route('compliance.bot.save', ['report' => 'msp2_01']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['cash_in_hand' => '10000'],
        ])->assertRedirect();

        $return = BotMsp2Return::firstOrFail();
        $this->assertSame('draft', $return->status);

        $this->post(route('compliance.bot.submit', ['botReturn' => $return->id]))
            ->assertRedirect();

        $this->assertSame('submitted', $return->fresh()->status);
        $this->assertNotNull($return->fresh()->submitted_by);

        $this->post(route('compliance.bot.save', ['report' => 'msp2_01']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['cash_in_hand' => '99999'],
        ])->assertForbidden();

        $this->post(route('compliance.bot.reopen', ['botReturn' => $return->id]))
            ->assertRedirect();
        $this->assertSame('draft', $return->fresh()->status);
    }

    public function test_editor_renders_single_and_row_reports(): void
    {
        $this->actingAs($this->makeInstitution());

        $this->get(route('compliance.bot.editor', ['report' => 'msp2_01', 'year' => 2026, 'quarter' => 1]))
            ->assertOk()
            ->assertSee('MSP2_01 — Balance Sheet')
            ->assertSee('cash_in_hand');

        $district = District::firstOrFail();
        $this->get(route('compliance.bot.editor', ['report' => 'msp2_10', 'year' => 2026, 'quarter' => 1]))
            ->assertOk()
            ->assertSee($district->name)
            ->assertSee('Add Another District');
    }

    public function test_pdf_export_returns_pdf(): void
    {
        $this->actingAs($this->makeInstitution());

        $this->post(route('compliance.bot.save', ['report' => 'msp2_05']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['cash_in_hand' => '25000'],
        ])->assertRedirect();

        $this->get(route('compliance.bot.print', ['report' => 'msp2_05', 'year' => 2026, 'quarter' => 1, 'view' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_print_renders_bot_letterhead(): void
    {
        $this->actingAs($this->makeInstitution());

        $this->post(route('compliance.bot.save', ['report' => 'msp2_01']), [
            'year' => 2026, 'quarter' => 1,
            'data' => ['cash_in_hand' => '10000'],
        ])->assertRedirect();

        $this->get(route('compliance.bot.print', ['report' => 'msp2_01', 'year' => 2026, 'quarter' => 1]))
            ->assertOk()
            ->assertSee('BANK OF TANZANIA')
            ->assertSee('QUARTER ENDED')
            ->assertSee('10,000.00');
    }
}