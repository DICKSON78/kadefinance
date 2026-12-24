<?php

namespace Tests\Feature;

use App\Mail\RepaymentReminder;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\RepaymentSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_repayment_reminder_command_sends_sms_and_mail_and_logs_them(): void
    {
        Mail::fake();

        $institution = Institution::create([
            'name' => 'Notify MFI',
            'code' => 'NTC',
            'is_active' => true,
        ]);

        $user = User::create([
            'name' => 'Alice',
            'username' => 'ntc-admin',
            'email' => 'admin@notify.co.tz',
            'password' => bcrypt('password'), 'account_type' => 'Director',
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);

        $client = Client::create([
            'client_no' => 'CUS-NTC-00001',
            'first_name' => 'Bob',
            'last_name' => 'Client',
            'gender' => 'Male',
            'phone' => '+255700000001',
            'email' => 'bob@client.co.tz',
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);

        $product = LoanProduct::create([
            'name' => 'Group Loan',
            'code' => 'GRP',
            'interest_rate' => 10,
            'rate_frequency' => 'monthly',
            'interest_method' => 'flat',
            'repayment_frequency' => 'monthly',
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);

        $loan = Loan::create([
            'loan_no' => 'LN-NTC-00001',
            'product_id' => $product->id,
            'client_id' => $client->id,
            'applied_amount' => 1000000,
            'approved_amount' => 1000000,
            'disbursed_amount' => 1000000,
            'tenor' => 12,
            'interest_rate' => 10,
            'status' => 'Active',
            'institution_id' => $institution->id,
        ]);

        $schedule = RepaymentSchedule::create([
            'loan_id' => $loan->id,
            'installment_no' => 1,
            'principal' => 100000,
            'interest' => 10000,
            'total' => 110000,
            'balance' => 110000,
            'due_date' => '2026-06-15',
            'status' => 'Pending',
            'institution_id' => $institution->id,
        ]);

        $actualUser = $user;

        $this->artisan('notifications:repayment-reminders', ['--as-of' => '2026-06-13'])
            ->expectsOutputToContain('Sent 1 repayment reminder(s)');

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'sms',
            'recipient' => '+255700000001',
            'status' => 'Sent',
            'related_type' => RepaymentSchedule::class,
            'related_id' => $schedule->id,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'email',
            'recipient' => 'bob@client.co.tz',
            'status' => 'Sent',
            'related_type' => RepaymentSchedule::class,
            'related_id' => $schedule->id,
        ]);

        Mail::assertSent(RepaymentReminder::class);
    }
}
