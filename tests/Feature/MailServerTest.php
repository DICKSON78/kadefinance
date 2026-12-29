<?php

namespace Tests\Feature;

use App\Mail\PlainMessage;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\MailDraft;
use App\Models\MailFile;
use App\Models\MailLabel;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Mail\ImapClient;
use App\Services\Mail\Inbox;
use App\Services\Mail\MimeReader;
use App\Services\Mailbox;
use App\Support\SafeHtml;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class MailServerTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->travelTo('2027-03-10 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->client = $this->createClient($this->institution);
        $this->client->update(['email' => 'bob@test.example']);
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $values */
    private function send(array $values = []): TestResponse
    {
        return $this->post(route('campaigns.mailings.compose'), $values + ['channel' => 'email', 'to' => ['client:'.$this->client->id], 'subject' => 'Hello', 'html' => '<p>Dear <b>{name}</b></p>']);
    }

    private function upload(string $name, string $contents): TestResponse
    {
        return $this->postJson(route('campaigns.mailings.upload'), ['file' => UploadedFile::fake()->createWithContent($name, $contents)]);
    }

    private function email(string $subject = 'Question'): Email
    {
        return (new Email)->from(new Address('bob@test.example', 'Bób, Client'))->to('office@test.example', 'other@test.example')->cc('third@test.example')->date(now()->subHour())->subject($subject)->text('Plain words')->html('<p>Rich words</p>');
    }

    /** @param  array<int, string>  $messages  By number. */
    private function server(array $messages, int $validity = 7): void
    {
        InstitutionSetting::setValue($this->institution->id, 'imap_host', 'imap.test.example');
        $this->app->instance(ImapClient::class, new class($messages, $validity) extends ImapClient
        {
            /** @param  array<int, string>  $messages */
            public function __construct(private readonly array $messages, private readonly int $validity) {}

            public function open(string $host, int $port, string $user, string $password, bool $isTlsFromTheStart = true): void
            {
                if ($password === 'wrong') {
                    throw new \RuntimeException('The mail server did not accept the username and password.');
                }
            }

            public function inbox(): array
            {
                return ['validity' => $this->validity, 'count' => count($this->messages)];
            }

            public function after(int $uid): array
            {
                return array_values(array_filter(array_keys($this->messages), fn (int $one) => $one > $uid));
            }

            public function since(\DateTimeInterface $day): array
            {
                return array_keys($this->messages);
            }

            public function message(int $uid, int $largest): array
            {
                return ['raw' => $this->messages[$uid], 'isSeen' => false, 'size' => strlen($this->messages[$uid])];
            }

            public function markSeen(array $uids): void {}

            public function close(): void {}
        });
    }

    private function fetch(): int
    {
        return app(Inbox::class)->fetch($this->institution->id);
    }

    public function test_nothing_that_can_run_stays_in_written_html(): void
    {
        $html = SafeHtml::clean('<p onclick="x()" style="color:#111;position:fixed;background-color:url(x)">A</p><script>bad()</script><a href="javascript:bad()">B</a><a href="https://ok.example">C</a><svg><script>bad()</script></svg><img src="https://far.example/x.png" onerror="bad()"><section>D</section>');

        $this->assertStringNotContainsString('bad()', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('position', $html);
        $this->assertStringNotContainsString('url(', $html);
        $this->assertStringNotContainsString('far.example', $html);
        $this->assertStringContainsString('color:#111', $html);
        $this->assertStringContainsString('href="https://ok.example"', $html);
        $this->assertSame("A\nBCD", SafeHtml::text($html));
    }

    public function test_a_message_from_a_server_is_taken_apart(): void
    {
        $mail = $this->email('Swali kuhusu mkopo — ñ')->attach('one', 'barua ndefu sana ya maombi ya mkopo wa kilimo na mifugo ñ.txt', 'text/plain')->embed('picture', 'logo', 'image/png');
        $mail->html('<p>Rich words <img src="cid:logo"></p>');
        $found = (new MimeReader)->read($mail->toString());

        $this->assertSame(['name' => 'Bób, Client', 'email' => 'bob@test.example'], $found['from']);
        $this->assertSame([['office@test.example', 'other@test.example'], ['third@test.example']], [$found['to'], $found['cc']]);
        $this->assertSame('Swali kuhusu mkopo — ñ', $found['subject']);
        $this->assertSame('Plain words', trim($found['text']));
        $this->assertEqualsCanonicalizing(['one', 'picture'], array_column($found['files'], 'contents'));
        $this->assertContains('barua ndefu sana ya maombi ya mkopo wa kilimo na mifugo ñ.txt', array_column($found['files'], 'name'));

        // An old sender with letters of another set, and no parts at all.
        $old = (new MimeReader)->read("From: a@b.example\r\nSubject: =?iso-8859-1?Q?Caf=E9?=\r\nContent-Type: text/plain; charset=iso-8859-1\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nCaf=E9 =\r\nleo");
        $this->assertSame(['Café', 'Café leo'], [$old['subject'], $old['text']]);
    }

    public function test_mail_comes_in_once_belongs_to_its_client_and_is_read(): void
    {
        $colleague = $this->createStaff($this->institution, 'Director');
        $this->server([4 => $this->email()->attach('a,b', 'list.csv', 'text/csv')->toString()]);
        $this->assertSame([1, 0], [$this->fetch(), $this->fetch()]);

        $message = NotificationLog::sole();
        $this->assertSame(['in', 'Received', 'bob@test.example', $this->client->id, ['list.csv']], [$message->direction, $message->status, $message->from_email, $message->related_id, $message->files]);
        $this->assertSame('New email', $colleague->notifications()->sole()->data['title']);

        $this->get(route('campaigns.mailings'))->assertOk()->assertSee('is-new')->assertSee('Question');
        $this->get(route('campaigns.mailings.message', $message))->assertOk()->assertSee('list.csv');
        $this->assertNotNull($message->refresh()->read_at);
        $body = $this->get(route('campaigns.mailings.body', $message))->assertOk()->assertSee('Rich words');
        $this->assertStringContainsString('sandbox', (string) $body->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('allow-scripts', (string) $body->headers->get('Content-Security-Policy'));
    }

    public function test_a_server_that_counts_anew_brings_nothing_twice(): void
    {
        $raw = $this->email()->toString();
        $this->server([4 => $raw]);
        $this->fetch();
        $this->server([1 => $raw, 2 => $this->email('Second')->toString()], 8);

        $this->assertSame(1, $this->fetch());
        $this->assertSame(2, NotificationLog::count());
    }

    public function test_what_goes_wrong_is_told_and_the_platform_account_is_never_read(): void
    {
        $this->server([4 => $this->email()->toString()]);
        InstitutionSetting::setValue($this->institution->id, 'imap_password', 'wrong');
        $this->assertSame(0, $this->fetch());
        $this->assertDatabaseHas('mail_accounts', ['institution_id' => $this->institution->id, 'problem' => 'The mail server did not accept the username and password.']);

        Tenant::clear();
        $this->assertNull(Inbox::account($this->createInstitution('OTH')->id));
    }

    public function test_an_answer_goes_to_the_writer_and_stays_with_the_question(): void
    {
        $this->server([4 => $this->email()->toString()]);
        InstitutionSetting::setValue($this->institution->id, 'smtp_from_address', 'office@test.example');
        $this->fetch();
        $question = NotificationLog::sole();

        $answer = $this->getJson(route('campaigns.mailings.answer', [$question, 'kind' => 'all']))->assertOk()->json();
        $this->assertSame(['Re: Question', $question->id], [$answer['subject'], $answer['answer']]);
        $this->assertSame(['other@test.example', 'third@test.example'], array_column($answer['cc'], 'value'));
        $this->assertSame([], $this->getJson(route('campaigns.mailings.answer', [$question, 'kind' => 'forward']))->json('to'));

        $this->send(['subject' => 'Re: Question', 'answer' => $question->id])->assertSessionHasNoErrors();
        $this->assertSame($question->id, NotificationLog::where('direction', 'out')->sole()->thread_id);
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->headers()->references === [$question->message_id]);
    }

    public function test_copies_go_in_one_message_and_without_them_each_gets_their_own(): void
    {
        $this->send(['html' => '<p>Hello</p>', 'cc' => ['cc@test.example'], 'bcc' => ['bcc@test.example']])->assertSessionHasNoErrors();
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('bob@test.example') && $mail->hasCc('cc@test.example') && $mail->hasBcc('bcc@test.example'));
        $this->assertSame(['bcc@test.example'], NotificationLog::sole()->people['bcc']);

        $this->send(['html' => '<p>Hello</p>', 'to' => ['one@test.example', 'two@test.example']])->assertSessionHasNoErrors();
        Mail::assertSentCount(3);
        $this->send(['html' => '<p>Hello</p>', 'to' => ['one@test.example', 'two@test.example'], 'together' => 1])->assertSessionHasNoErrors();
        Mail::assertSentCount(4);

        // One message cannot carry two names.
        $other = $this->createClient($this->institution);
        $other->update(['email' => 'sue@test.example']);
        $this->send(['to' => ['client:'.$this->client->id, 'client:'.$other->id], 'together' => 1])->assertSessionHasErrors('to');
        $this->send(['to' => ['not an address']])->assertSessionHasErrors('to');
        $this->send(['html' => '<p> </p>'])->assertSessionHasErrors('body');
        Mail::assertSentCount(4);
    }

    public function test_the_name_of_a_client_cannot_bring_html_into_a_message(): void
    {
        $this->client->update(['first_name' => '<img src=x>']);
        $this->send()->assertSessionHasNoErrors();

        $this->assertStringContainsString('<b>&lt;img src=x&gt;</b>', NotificationLog::sole()->html);
    }

    public function test_a_message_waits_for_its_time_and_can_be_held(): void
    {
        $this->send(['send_at' => '2027-03-10 15:00'])->assertSessionHasNoErrors();
        app(Mailbox::class)->sendDue();
        Mail::assertNothingSent();
        $draft = MailDraft::sole();
        $this->postJson(route('campaigns.mailings.hold', $draft))->assertOk()->assertJsonPath('id', $draft->id);
        $this->travelTo('2027-03-10 15:01:00');
        Tenant::clear();
        app(Mailbox::class)->sendDue();
        Mail::assertNothingSent();

        $this->travelTo('2027-03-10 09:00:00');
        $this->send(['send_at' => '2027-03-10 15:00', 'draft' => $draft->id]);
        $this->travelTo('2027-03-10 15:01:00');
        Tenant::clear();
        app(Mailbox::class)->sendDue();
        app(Mailbox::class)->sendDue();
        Mail::assertSentCount(1);
        $this->assertSame(0, MailDraft::count());
        $this->travelTo('2027-03-10 16:00:00');
        $this->send(['send_at' => '2027-03-10 15:00'])->assertSessionHasErrors('send_at');
    }

    public function test_a_file_is_uploaded_looked_at_and_goes_along(): void
    {
        $file = $this->upload('list.csv', "Name,Amount\n<b>Asha</b>,5000\n")->assertOk()->assertJsonPath('look', 'page')->json();
        $this->get($file['url'])->assertOk()->assertSee('&lt;b&gt;Asha&lt;/b&gt;', false)->assertDontSee('<b>Asha</b>', false)->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'; style-src 'unsafe-inline'");
        $this->assertStringContainsString('attachment', (string) $this->get($file['url'].'?download=1')->assertOk()->headers->get('Content-Disposition'));
        $this->upload('run.html', '<script>bad()</script>')->assertUnprocessable();

        $this->send(['attached' => ['', $file['id']]])->assertSessionHasNoErrors();
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => count($mail->attachments()) === 1);
        $this->assertSame(['list.csv'], NotificationLog::sole()->attached->pluck('name')->all());
    }

    public function test_word_and_excel_files_show_as_a_page(): void
    {
        $pack = function (array $parts): string {
            $at = tempnam(sys_get_temp_dir(), 'test');
            $zip = new \ZipArchive;
            $zip->open($at, \ZipArchive::OVERWRITE);
            foreach ($parts as $name => $xml) {
                $zip->addFromString($name, '<?xml version="1.0"?>'.$xml);
            }
            $zip->close();
            $contents = file_get_contents($at);
            unlink($at);

            return $contents;
        };
        $word = $pack(['word/document.xml' => '<w:document xmlns:w="w"><w:body><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Ombi &lt;i&gt;</w:t></w:r></w:p></w:body></w:document>']);
        $sheet = $pack(['xl/sharedStrings.xml' => '<sst><si><t>Asha</t></si></sst>', 'xl/worksheets/sheet1.xml' => '<worksheet><sheetData><row><c r="A1" t="s"><v>0</v></c><c r="C1"><v>5000</v></c></row></sheetData></worksheet>']);
        $page = fn (string $name, string $contents) => $this->get(MailFile::keep($this->institution->id, $name, $contents, ['user_id' => $this->director->id])->url())->assertOk();

        $page('ombi.docx', $word)->assertSee('<strong>Ombi &lt;i&gt;</strong>', false);
        $page('orodha.xlsx', $sheet)->assertSee('<tr><td>Asha</td><td></td><td>5000</td></tr>', false);
        $page('broken.docx', $sheet)->assertSee('cannot be shown here');
    }

    public function test_files_and_messages_of_others_stay_closed(): void
    {
        $file = $this->upload('list.csv', 'a,b')->json();
        $message = NotificationLog::create(['institution_id' => $this->institution->id, 'channel' => 'email', 'direction' => 'in', 'recipient' => '', 'from_email' => 'x@test.example', 'subject' => 'S', 'content' => 'W', 'status' => 'Received', 'sent_at' => now()]);
        $label = MailLabel::create(['institution_id' => $this->institution->id, 'name' => 'Loans', 'colour' => MailLabel::COLOURS[0]]);
        // A file in a draft is its writer's alone.
        $this->actingAs($this->createStaff($this->institution, 'Director'))->get($file['url'])->assertNotFound();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get($file['url'])->assertNotFound();
        $this->get(route('campaigns.mailings.body', $message))->assertNotFound();
        $this->getJson(route('campaigns.mailings.answer', [$message, 'kind' => 'reply']))->assertNotFound();
        $this->postJson(route('campaigns.mailings.mark'), ['ids' => [$message->id], 'do' => 'archive'])->assertOk();
        $this->postJson(route('campaigns.mailings.mark'), ['ids' => [$message->id], 'do' => 'label', 'label' => $label->id])->assertUnprocessable();
        $this->postJson(route('campaigns.mailings.papers.take'), ['take' => 'statement:'.$this->client->id])->assertNotFound();
        $this->delete(route('campaigns.mailings.labels.drop', $label))->assertNotFound();
        $this->assertNull(DB::table('notification_logs')->where('id', $message->id)->value('archived_at'));
    }

    public function test_messages_are_put_away_and_labelled(): void
    {
        $this->server([4 => $this->email()->toString()]);
        $this->fetch();
        $id = NotificationLog::value('id');
        $this->post(route('campaigns.mailings.labels'), ['name' => 'Loans', 'colour' => MailLabel::COLOURS[0]])->assertSessionHasNoErrors();
        $label = MailLabel::value('id');
        $mark = fn (string $do, ?int $label = null) => $this->postJson(route('campaigns.mailings.mark'), ['ids' => [$id], 'do' => $do, 'label' => $label])->assertOk();

        $mark('label', $label);
        $this->get(route('campaigns.mailings', ['folder' => "label-{$label}"]))->assertSee('Question');
        $mark('archive')->assertJsonPath('inbox', 0);
        $this->get(route('campaigns.mailings', ['folder' => 'inbox']))->assertDontSee('Question');
        $this->get(route('campaigns.mailings', ['folder' => 'archive']))->assertSee('Question');
        $mark('back');
        $mark('unread')->assertJsonPath('inbox', 1);
        $this->delete(route('campaigns.mailings.labels.drop', $label));
        $this->assertNull(NotificationLog::sole()->mail_label_id);
    }

    public function test_signature_meeting_and_statement_come_into_the_window(): void
    {
        $this->postJson(route('campaigns.mailings.signature'), ['signature' => '<b>Asha</b><script>bad()</script>'])->assertOk()->assertJsonPath('signature', '<b>Asha</b>');
        $file = $this->postJson(route('campaigns.mailings.meeting'), ['title' => 'Visit, farm', 'starts_at' => '2027-03-12 10:00', 'minutes' => 30, 'place' => 'Office'])->assertOk()->json();
        $contents = MailFile::find($file['id'])->contents();
        $this->assertStringContainsString('SUMMARY:Visit\, farm', $contents);
        $this->assertStringContainsString('DTSTART:'.now()->parse('2027-03-12 10:00')->utc()->format('Ymd\THis\Z'), $contents);
        $this->getJson(route('campaigns.mailings.papers', ['clients' => [$this->client->id]]))->assertOk()->assertJsonPath('0.papers.0.take', 'statement:'.$this->client->id);
        $this->postJson(route('campaigns.mailings.papers.take'), ['take' => 'statement:'.$this->client->id])->assertOk()->assertJsonPath('look', 'pdf');
    }

    public function test_only_support_connects_the_mail_and_the_office_asks_for_it(): void
    {
        $this->post(route('settings.save'), ['smtp_host' => 'evil.example', 'imap_host' => 'evil.example', 'company_name' => 'Tujenge'])->assertSessionHasNoErrors();
        $this->assertNull(InstitutionSetting::where('setting_key', 'smtp_host')->value('setting_value'));
        $this->assertNull(InstitutionSetting::where('setting_key', 'imap_host')->value('setting_value'));
        $this->post(route('settings.mail.check'))->assertForbidden();
        $support = $this->createStaff(null, 'Super');
        $this->post(route('settings.mail.ask'), ['mail_address' => 'office@test.example', 'mail_phone' => '0712 345 678'])->assertSessionHasNoErrors();
        $this->assertSame('Connect a mail server', $support->notifications()->sole()->data['title']);

        Tenant::clear();
        $this->actingAs($support)->get(route('saas.institution.show', $this->institution))->assertOk()->assertSee('office@test.example');
        $this->withSession(['hq_tenant_id' => $this->institution->id])->post(route('settings.save'), ['smtp_host' => 'smtp.test.example', 'smtp_username' => 'office@test.example', 'smtp_password' => 'hush-hush', 'imap_host' => 'imap.test.example'])->assertSessionHasNoErrors();
        $this->assertSame('smtp.test.example', InstitutionSetting::getValue($this->institution->id, 'smtp_host'));
        $this->assertStringStartsWith('sealed:', (string) DB::table('institution_settings')->where('setting_key', 'smtp_password')->value('setting_value'));
        $this->assertSame('hush-hush', InstitutionSetting::getValue($this->institution->id, 'smtp_password'));
        $this->assertSame('hush-hush', Inbox::account($this->institution->id)['password']);
    }
}
