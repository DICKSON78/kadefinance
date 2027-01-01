<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Institution;
use App\Models\Letter;
use App\Models\Mailing;
use App\Models\NotificationLog;
use App\Models\RepaymentSchedule;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Invented messages that were never sent, so that the mailbox of the sample institution has something to show. On a live system only as DatabaseSeeder allows. */
class MailSampleSeeder extends Seeder
{
    public function run(): void
    {
        $institution = Institution::where('code', 'KDL')->first();
        if (DatabaseSeeder::password() === null || ! $institution || NotificationLog::where('institution_id', $institution->id)->exists()) {
            return;
        }
        $director = User::where('institution_id', $institution->id)->orderBy('id')->value('id');
        $clients = Client::withoutGlobalScopes()->where('institution_id', $institution->id)->orderBy('id')->limit(8)->get();
        $rows = [
            ['email', 'Your loan was approved', "Dear {name},\n\nYour loan of TZS 1,500,000 was approved. Come to our Head Office with your ID to sign the agreement.\n\nKADE Finance Ltd", Client::class, 0, ['agreement.pdf'], 'Sent'],
            ['email', 'Your statement', "Dear {name},\n\nYour statement of last month is attached.\n\nKADE Finance Ltd", Mailing::class, 0, ['statement.pdf'], 'Sent'],
            ['sms', 'SMS', 'Dear {name}, your installment of TZS 216,667 is due tomorrow. KADE Finance', RepaymentSchedule::class, 0, null, 'Sent'],
            ['email', 'Late payment on your loan', "Dear {name},\n\nA letter from us is attached. Please read it and call our office.\n\nKADE Finance Ltd", Letter::class, 1, ['LTR-000001.pdf'], 'Sent'],
            ['email', 'Papers for your application', "Dear {name},\n\nPlease bring your business licence and two photos this week.\n\nKADE Finance Ltd", Client::class, 1, null, 'Sent'],
            ['email', 'Your statement', "Dear {name},\n\nYour statement of last month is attached.\n\nKADE Finance Ltd", Mailing::class, 2, ['statement.pdf'], 'Failed'],
            ['sms', 'SMS', 'Dear {name}, thank you for your payment. KADE Finance', Client::class, 3, null, 'Sent'],
            ['email', 'Meeting of the Umoja team', "Dear {name},\n\nThe team meets on Thursday at 9 in the morning, at the Mwanza branch.\n\nKADE Finance Ltd", Client::class, 5, null, 'Sent'],
        ];
        foreach ($rows as $number => [$channel, $subject, $text, $about, $daysAgo, $files, $status]) {
            $client = $clients[$number % $clients->count()];
            $client->email || Client::withoutGlobalScopes()->whereKey($client->id)->update(['email' => $client->email = 'client'.$client->id.'@example.com']);
            NotificationLog::create(['institution_id' => $institution->id, 'channel' => $channel, 'recipient' => $channel === 'sms' ? $client->phone : $client->email, 'subject' => $subject, 'content' => str_replace('{name}', $client->first_name, $text), 'status' => $status, 'error' => $status === 'Failed' ? 'The mailbox of this client is full.' : null,
                'related_type' => $about, 'related_id' => $client->id, 'files' => $files, 'created_by' => $about === Client::class ? $director : null, 'sent_at' => now()->subDays($daysAgo)->subMinutes($number * 47)]);
        }
    }
}
