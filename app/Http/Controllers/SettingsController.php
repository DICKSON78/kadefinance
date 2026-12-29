<?php

namespace App\Http\Controllers;

use App\Models\InstitutionSetting;
use App\Models\SystemSetting;
use App\Services\SmsService;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    private const KEYS = [
        'company_name', 'company_phone', 'company_email', 'company_address',
        'currency_code', 'default_country', 'timezone',
        'fiscal_year_start', 'fiscal_year_end',
        'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name',
        'sms_gateway', 'sms_username', 'sms_api_key', 'sms_sender_id', 'sms_phone_whitelist',
    ];

    /** Only an institution has these; the platform's gateway account is in its environment file. */
    private const OWN_KEYS = ['clickpesa_enabled', 'clickpesa_client_id', 'clickpesa_api_key', 'clickpesa_webhook_secret', 'require_two_factor', 'apply_on', 'portal_on'];

    private const SECRETS = ['smtp_password', 'sms_api_key', 'clickpesa_api_key', 'clickpesa_webhook_secret'];

    public function index()
    {
        $institution = Tenant::institution();
        $settings = collect($institution ? [...self::KEYS, ...self::OWN_KEYS] : self::KEYS)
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

        return view('settings.index', compact('settings', 'institution', 'storedSecrets'));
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

    public function save(Request $request)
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
            'sms_gateway' => ['nullable', 'in:log,macksms,africastalking,twilio'],
            'sms_username' => ['nullable', 'string', 'max:100'],
            'sms_api_key' => ['nullable', 'string', 'max:255'],
            'sms_sender_id' => ['nullable', 'string', 'max:50'],
            'sms_phone_whitelist' => ['nullable', 'string', 'max:500'],
            'clickpesa_enabled' => ['nullable', 'boolean'],
            'clickpesa_client_id' => ['nullable', 'string', 'max:255', 'required_if_accepted:clickpesa_enabled'],
            'clickpesa_api_key' => ['nullable', 'string', 'max:255'],
            'clickpesa_webhook_secret' => ['nullable', 'string', 'max:255'],
            'require_two_factor' => ['nullable', 'boolean'],
            'apply_on' => ['nullable', 'boolean'],
            'portal_on' => ['nullable', 'boolean'],
        ], ['clickpesa_client_id.required_if_accepted' => 'Enter the client ID from your Clickpesa account.']);

        foreach ($request->only($institution ? [...self::KEYS, ...self::OWN_KEYS] : self::KEYS) as $key => $value) {
            if (in_array($key, self::SECRETS, true) && blank($value)) {
                continue; // left blank: keep the stored secret
            }

            $institution
                ? InstitutionSetting::setValue($institution->id, $key, $value)
                : SystemSetting::setValue($key, $value);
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
