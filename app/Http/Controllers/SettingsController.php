<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ClientPages;
use App\Models\InstitutionSetting;
use App\Models\MailAccount;
use App\Models\SystemSetting;
use App\Services\Alerts;
use App\Services\Mail\Inbox;
use App\Services\Messenger;
use App\Services\SmsService;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

class SettingsController extends Controller
{
    /** The mail server. We connect it for an institution that asks us; its own staff cannot point the system at a server. */
    private const MAIL = ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name'];

    /** Incoming mail belongs to one institution. */
    private const INCOMING = ['imap_host', 'imap_port', 'imap_security', 'imap_username', 'imap_password'];

    /** Whom institutions call; only the platform sets it. */
    private const SUPPORT = ['support_email', 'support_phone', 'support_whatsapp'];

    /** Keys of the platform at Google and Microsoft; staff of every institution sign in through them. */
    private const SIGN_IN = ['google_client_id', 'google_client_secret', 'microsoft_client_id', 'microsoft_client_secret'];

    private const KEYS = [
        'company_name', 'company_phone', 'company_email', 'company_address',
        'currency_code', 'default_country', 'timezone',
        'fiscal_year_start', 'fiscal_year_end',
        ...self::MAIL,
        'sms_gateway', 'sms_username', 'sms_api_key', 'sms_sender_id', 'sms_phone_whitelist',
    ];

    /** Only an institution has these; the platform's gateway account is in its environment file. */
    private const OWN_KEYS = ['clickpesa_enabled', 'clickpesa_client_id', 'clickpesa_api_key', 'clickpesa_webhook_secret', 'clickpesa_checksum_key', 'clickpesa_payouts', 'clickpesa_largest_payout', 'require_two_factor', 'apply_on', 'portal_on', 'offer_needed', 'portal_colour'];

    private const SECRETS = ['smtp_password', 'imap_password', 'sms_api_key', 'clickpesa_api_key', 'clickpesa_webhook_secret', 'clickpesa_checksum_key', 'google_client_secret', 'microsoft_client_secret'];

    public function index()
    {
        $institution = Tenant::institution();
        $settings = collect($this->keys($institution !== null, true))
            ->mapWithKeys(fn (string $key) => [$key => $institution
                ? InstitutionSetting::getValue($institution->id, $key)
                : SystemSetting::getValue($key)]);

        // Secrets never leave the server; the form only says whether one is stored.
        $storedSecrets = $settings->only(self::SECRETS)->map(fn ($value) => filled($value))->all();
        $settings = $settings->except(self::SECRETS)->all();

        if ($institution) {
            $settings['company_name'] ??= $institution->name;
            $settings['company_phone'] ??= $institution->phone;
            $settings['company_email'] ??= $institution->email;
            $settings['company_address'] ??= $institution->address;
        }

        return view('settings.index', compact('settings', 'institution', 'storedSecrets') + [
            'support' => collect(self::SUPPORT)->mapWithKeys(fn (string $key) => [Str::after($key, 'support_') => SystemSetting::getValue($key)])->filter()->all(),
            'asked' => $institution ? json_decode((string) InstitutionSetting::getValue($institution->id, 'mail_asked'), true) : null,
            'mailAccount' => $institution ? MailAccount::where('institution_id', $institution->id)->first() : null, 'connectsMail' => Gate::allows('platform.manage'),
        ]);
    }

    /** Asks the SMS account whether the keys work, what is left and which names it may send as. Sends nothing. */
    public function sms(SmsService $sms): RedirectResponse
    {
        $id = Tenant::institution()?->id;
        try {
            $account = $sms->account($id);
        } catch (\RuntimeException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }
        if (! $account) {
            return back()->withErrors(['general' => 'Only a MackSMS account can be checked. Choose it, save, and check again.']);
        }
        $name = InstitutionSetting::group($id, 'sms_gateway', ['sms_sender_id'])['sms_sender_id'];
        $problems = array_filter([
            $account['balance'] <= 0 ? 'The keys work, but no SMS are left. Buy some first.' : null,
            $account['senders'] === [] ? 'The account has no sender ID yet. Ask MackSMS for one.' : (in_array($name, $account['senders'], true) ? null : 'The sender ID must be one of these: '.implode(', ', $account['senders']).'.'),
        ]);

        return $problems ? back()->withErrors($problems) : back()->with('success', number_format($account['balance']).' SMS are left. They go out as '.$name.'.');
    }

    /** The office asks us to connect its mail server. */
    public function askMail(Request $request, Alerts $alerts): RedirectResponse
    {
        $institution = Tenant::institution() ?? abort(404);
        $data = $request->validate(['mail_address' => ['required', 'email', 'max:150'], 'mail_provider' => ['nullable', 'string', 'max:120'], 'mail_phone' => ['required', 'string', 'max:30']]);
        InstitutionSetting::setValue($institution->id, 'mail_asked', json_encode(['address' => $data['mail_address'], 'provider' => $data['mail_provider'] ?? null, 'phone' => $data['mail_phone'], 'by' => $request->user()->name, 'at' => now()->toDateTimeString()]));
        $alerts->mailAsked($institution, $data['mail_address']);

        return back()->with('success', 'We got it. Our support calls you to finish the connection.');
    }

    /** Signs in to both mail servers. Sends nothing. */
    public function checkMail(Messenger $messenger, Inbox $inbox): RedirectResponse
    {
        $id = Tenant::institution()?->id;
        $found = [];
        $problems = [];
        try {
            $messenger->useMailOf($id);
            $transport = Mail::mailer()->getSymfonyTransport();
            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
                $found[] = 'Emails can leave.';
            } else {
                $problems[] = 'Write the server for sending first.';
            }
        } catch (\Throwable $e) {
            $problems[] = 'Sending: '.Str::limit($e->getMessage(), 250);
        }
        if ($id && filled(InstitutionSetting::getValue($id, 'imap_host'))) {
            try {
                $found[] = 'The inbox opens, with '.number_format($inbox->check($id)).' messages.';
            } catch (\Throwable $e) {
                $problems[] = 'Incoming: '.Str::limit($e->getMessage(), 250);
            }
        }

        return $problems ? back()->withErrors([...$problems, ...$found]) : back()->with('success', implode(' ', $found));
    }

    /** @return list<string> */
    private function keys(bool $isInstitution, bool $canConnectMail): array
    {
        $keys = $isInstitution ? [...self::KEYS, ...self::OWN_KEYS, ...self::INCOMING] : [...self::KEYS, ...self::SUPPORT, ...self::SIGN_IN];

        return $canConnectMail ? $keys : array_values(array_diff($keys, self::MAIL, self::INCOMING));
    }

    public function save(Request $request, Alerts $alerts)
    {
        $institution = Tenant::institution();

        $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_email' => ['nullable', 'email'],
            'company_address' => ['nullable', 'string'],
            'currency_code' => ['nullable', 'string', 'max:5'],
            'default_country' => ['nullable', 'string', 'max:5'],
            'timezone' => ['nullable', 'string'],
            'fiscal_year_start' => ['nullable', 'string', 'max:5'],
            'fiscal_year_end' => ['nullable', 'string', 'max:5'],
            'smtp_host' => ['nullable', 'string', 'max:255'],
            'smtp_port' => ['nullable', 'string', 'max:10'],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_from_address' => ['nullable', 'email'],
            'smtp_from_name' => ['nullable', 'string', 'max:100'],
            'imap_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'imap_port' => ['nullable', 'integer', 'between:1,65535'],
            'imap_security' => ['nullable', 'in:ssl,starttls'],
            'imap_username' => ['nullable', 'string', 'max:255'],
            'imap_password' => ['nullable', 'string', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:150'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'support_whatsapp' => ['nullable', 'string', 'max:30'],
            ...array_fill_keys(self::SIGN_IN, ['nullable', 'string', 'max:255']),
            'sms_gateway' => ['nullable', 'in:log,macksms,africastalking,twilio'],
            'sms_username' => ['nullable', 'string', 'max:100'],
            'sms_api_key' => ['nullable', 'string', 'max:255'],
            'sms_sender_id' => ['nullable', 'string', 'max:50'],
            'sms_phone_whitelist' => ['nullable', 'string', 'max:500'],
            'clickpesa_enabled' => ['nullable', 'boolean'],
            'clickpesa_client_id' => ['nullable', 'string', 'max:255', 'required_if_accepted:clickpesa_enabled'],
            'clickpesa_api_key' => ['nullable', 'string', 'max:255'],
            'clickpesa_webhook_secret' => ['nullable', 'string', 'max:255'],
            'clickpesa_checksum_key' => ['nullable', 'string', 'max:255'],
            'clickpesa_payouts' => ['nullable', 'boolean'],
            'clickpesa_largest_payout' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'require_two_factor' => ['nullable', 'boolean'],
            'apply_on' => ['nullable', 'boolean'],
            'portal_on' => ['nullable', 'boolean'],
            'offer_needed' => ['nullable', 'boolean'],
            'portal_colour' => ['nullable', Rule::in(array_keys(ClientPages::COLOURS))],
        ], ['clickpesa_client_id.required_if_accepted' => 'Enter the client ID from your Clickpesa account.']);

        $canConnectMail = Gate::allows('platform.manage');
        foreach ($request->only($this->keys($institution !== null, $canConnectMail)) as $key => $value) {
            if (in_array($key, self::SECRETS, true) && blank($value)) {
                continue; // left blank: keep the stored secret
            }

            $institution
                ? InstitutionSetting::setValue($institution->id, $key, $value)
                : SystemSetting::setValue($key, $value);
        }

        if ($institution && $canConnectMail && $request->filled('smtp_host') && InstitutionSetting::getValue($institution->id, 'mail_asked')) {
            InstitutionSetting::setValue($institution->id, 'mail_asked', null);
            $alerts->mailConnected($institution->id);
        }
        if ($institution) {
            $institution->update(array_filter([
                'name' => $request->company_name,
                'phone' => $request->company_phone,
                'email' => $request->company_email,
                'address' => $request->company_address,
            ], fn ($v) => $v !== null && $v !== ''));
        }

        return back()->with('success', 'Settings saved successfully.');
    }
}
