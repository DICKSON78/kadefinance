<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SettingsController extends Controller
{
    public function index()
    {
        $keys = [
            'company_name', 'company_phone', 'company_email', 'company_address',
            'currency_code', 'default_country', 'timezone',
            'fiscal_year_start', 'fiscal_year_end',
            'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name',
            'sms_gateway', 'sms_api_key', 'sms_sender_id', 'sms_phone_whitelist',
        ];
        $settings = array_combine($keys, array_map(fn ($k) => SystemSetting::getValue($k), $keys));
        $institution = Auth::user()?->institution;
        return view('settings.index', compact('settings', 'institution'));
    }

    public function save(Request $request)
    {
        $institution = Auth::user()?->institution;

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
            'sms_gateway' => ['nullable', 'string', 'max:100'],
            'sms_api_key' => ['nullable', 'string', 'max:255'],
            'sms_sender_id' => ['nullable', 'string', 'max:50'],
            'sms_phone_whitelist' => ['nullable', 'string', 'max:500'],
        ]);

        foreach ($request->only([
            'company_name', 'company_phone', 'company_email', 'company_address',
            'currency_code', 'default_country', 'timezone',
            'fiscal_year_start', 'fiscal_year_end',
            'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name',
            'sms_gateway', 'sms_api_key', 'sms_sender_id', 'sms_phone_whitelist',
        ]) as $key => $value) {
            SystemSetting::setValue($key, $value);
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