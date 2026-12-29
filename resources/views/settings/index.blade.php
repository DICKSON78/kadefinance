@extends('layouts.app')

@section('title', 'Settings')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">System Settings</h1>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Institution Details</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.save') }}">
                @csrf

                <div class="space-y-4">
                    <div>
                        <label for="company_name" class="form-label">Company Name</label>
                        <x-form.input type="text" name="company_name" id="company_name" value="{{ old('company_name', $settings['company_name'] ?? ($institution?->company_name ?? '')) }}" />
                        @error('company_name')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="company_phone" class="form-label">Company Phone</label>
                            <x-form.input type="text" name="company_phone" id="company_phone" value="{{ old('company_phone', $settings['company_phone'] ?? ($institution?->company_phone ?? '')) }}" />
                            @error('company_phone')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="company_email" class="form-label">Company Email</label>
                            <x-form.input type="email" name="company_email" id="company_email" value="{{ old('company_email', $settings['company_email'] ?? ($institution?->company_email ?? '')) }}" />
                            @error('company_email')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="company_address" class="form-label">Company Address</label>
                        <x-form.textarea name="company_address" id="company_address" rows="2">{{ old('company_address', $settings['company_address'] ?? ($institution?->company_address ?? '')) }}</x-form.textarea>
                        @error('company_address')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="currency_code" class="form-label">Currency</label>
                            <x-form.select name="currency_code" id="currency_code">
                                <option value="TZS" {{ old('currency_code', $settings['currency_code'] ?? 'TZS') === 'TZS' ? 'selected' : '' }}>TZS - Tanzanian Shilling</option>
                                <option value="USD" {{ old('currency_code', $settings['currency_code'] ?? '') === 'USD' ? 'selected' : '' }}>USD - US Dollar</option>
                                <option value="KES" {{ old('currency_code', $settings['currency_code'] ?? '') === 'KES' ? 'selected' : '' }}>KES - Kenyan Shilling</option>
                                <option value="UGX" {{ old('currency_code', $settings['currency_code'] ?? '') === 'UGX' ? 'selected' : '' }}>UGX - Ugandan Shilling</option>
                            </x-form.select>
                            @error('currency_code')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="default_country" class="form-label">Default Country</label>
                            <x-form.select name="default_country" id="default_country">
                                <option value="TZ" {{ old('default_country', $settings['default_country'] ?? 'TZ') === 'TZ' ? 'selected' : '' }}>Tanzania</option>
                                <option value="KE" {{ old('default_country', $settings['default_country'] ?? '') === 'KE' ? 'selected' : '' }}>Kenya</option>
                                <option value="UG" {{ old('default_country', $settings['default_country'] ?? '') === 'UG' ? 'selected' : '' }}>Uganda</option>
                            </x-form.select>
                            @error('default_country')
                                <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="timezone" class="form-label">Timezone</label>
                        <x-form.select name="timezone" id="timezone">
                            <option value="Africa/Dar_es_Salaam" {{ old('timezone', $settings['timezone'] ?? 'Africa/Dar_es_Salaam') === 'Africa/Dar_es_Salaam' ? 'selected' : '' }}>Africa/Dar_es_Salaam (EAT)</option>
                            <option value="Africa/Nairobi" {{ old('timezone', $settings['timezone'] ?? '') === 'Africa/Nairobi' ? 'selected' : '' }}>Africa/Nairobi (EAT)</option>
                            <option value="Africa/Kampala" {{ old('timezone', $settings['timezone'] ?? '') === 'Africa/Kampala' ? 'selected' : '' }}>Africa/Kampala (EAT)</option>
                            <option value="UTC" {{ old('timezone', $settings['timezone'] ?? '') === 'UTC' ? 'selected' : '' }}>UTC</option>
                        </x-form.select>
                        @error('timezone')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end mt-6">
                    <button type="submit" class="kade-btn kade-btn-primary">
                        Save Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">SMTP / Email Settings</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.save') }}">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="smtp_host" class="form-label">SMTP Host</label>
                        <x-form.input type="text" name="smtp_host" id="smtp_host" value="{{ old('smtp_host', $settings['smtp_host'] ?? '') }}" placeholder="smtp.gmail.com" />
                    </div>
                    <div>
                        <label for="smtp_port" class="form-label">SMTP Port</label>
                        <x-form.input type="text" name="smtp_port" id="smtp_port" value="{{ old('smtp_port', $settings['smtp_port'] ?? '587') }}" />
                    </div>
                    <div>
                        <label for="smtp_username" class="form-label">SMTP Username</label>
                        <x-form.input type="text" name="smtp_username" id="smtp_username" value="{{ old('smtp_username', $settings['smtp_username'] ?? '') }}" />
                    </div>
                    <div>
                        <label for="smtp_password" class="form-label">SMTP Password</label>
                        <x-form.input type="password" name="smtp_password" id="smtp_password" autocomplete="new-password" placeholder="{{ ($storedSecrets['smtp_password'] ?? false) ? 'Saved — leave blank to keep' : '' }}" />
                    </div>
                    <div>
                        <label for="smtp_from_address" class="form-label">From Address</label>
                        <x-form.input type="email" name="smtp_from_address" id="smtp_from_address" value="{{ old('smtp_from_address', $settings['smtp_from_address'] ?? '') }}" placeholder="noreply@yourdomain.com" />
                    </div>
                    <div>
                        <label for="smtp_from_name" class="form-label">From Name</label>
                        <x-form.input type="text" name="smtp_from_name" id="smtp_from_name" value="{{ old('smtp_from_name', $settings['smtp_from_name'] ?? '') }}" />
                    </div>
                </div>

                <div class="flex items-center justify-end mt-6">
                    <button type="submit" class="kade-btn kade-btn-primary">
                        Save SMTP Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">SMS Gateway Settings</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.save') }}">
                @csrf

                <div class="space-y-4">
                    <div>
                        <label for="sms_gateway" class="form-label">SMS Gateway</label>
                        <x-form.select name="sms_gateway" id="sms_gateway">
                            <option value="log" {{ old('sms_gateway', $settings['sms_gateway'] ?? 'log') === 'log' ? 'selected' : '' }}>Log only (no real send)</option>
                            <option value="macksms" @selected(old('sms_gateway', $settings['sms_gateway'] ?? '') === 'macksms')>MackSMS (Tanzania)</option>
                            <option value="africastalking" {{ old('sms_gateway', $settings['sms_gateway'] ?? '') === 'africastalking' ? 'selected' : '' }}>Africa's Talking</option>
                            <option value="twilio" {{ old('sms_gateway', $settings['sms_gateway'] ?? '') === 'twilio' ? 'selected' : '' }}>Twilio</option>
                        </x-form.select>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label for="sms_username" class="form-label">Username / Account SID / Secret key</label>
                            <x-form.input type="text" name="sms_username" id="sms_username" value="{{ old('sms_username', $settings['sms_username'] ?? '') }}" />
                        </div>
                        <div>
                            <label for="sms_api_key" class="form-label">API Key / Auth Token / Secret code</label>
                            <x-form.input type="password" name="sms_api_key" id="sms_api_key" autocomplete="new-password" placeholder="{{ ($storedSecrets['sms_api_key'] ?? false) ? 'Saved — leave blank to keep' : '' }}" />
                        </div>
                        <div>
                            <label for="sms_sender_id" class="form-label">Sender ID</label>
                            <x-form.input type="text" name="sms_sender_id" id="sms_sender_id" value="{{ old('sms_sender_id', $settings['sms_sender_id'] ?? 'FedhaDesk') }}" />
                        </div>
                    </div>
                    <div>
                        <label for="sms_phone_whitelist" class="form-label">Test Phone Whitelist <span class="text-xs text-gray-500">(comma-separated, e.g. +2557...)</span></label>
                        <x-form.input type="text" name="sms_phone_whitelist" id="sms_phone_whitelist" value="{{ old('sms_phone_whitelist', $settings['sms_phone_whitelist'] ?? '') }}" placeholder="+255712345678" />
                        <p class="text-xs text-gray-500 mt-1">Leave blank to send to all clients. When set, only these numbers receive SMS.</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 mt-6">
                    @if(($settings['sms_gateway'] ?? '') === 'macksms')<button type="submit" form="checkSms" class="kade-btn kade-btn-outline">Check the account</button>@endif
                    <button type="submit" class="kade-btn kade-btn-primary">
                        Save SMS Settings
                    </button>
                </div>
            </form>
            <form id="checkSms" method="POST" action="{{ route('settings.sms') }}">@csrf</form>
        </div>
    </div>

    @if($institution)
    @unless($institution->isInsurer())
    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Mobile Money (Clickpesa)</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.save') }}" class="space-y-4">
                @csrf
                <p class="text-sm text-gray-600">Loan repayments made by phone go straight to your own Clickpesa account.</p>
                <label class="flex items-center gap-2">
                    <input type="hidden" name="clickpesa_enabled" value="0">
                    <input type="checkbox" name="clickpesa_enabled" value="1" @checked(old('clickpesa_enabled', $settings['clickpesa_enabled'] ?? '0') === '1') class="rounded border-gray-300 text-[#4E5186] focus:ring-[#6E72A8]">
                    <span class="text-sm text-gray-700">Accept repayments by phone</span>
                </label>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-field label="Client ID" name="clickpesa_client_id" :error="$errors->first('clickpesa_client_id')">
                        <x-form.input type="text" name="clickpesa_client_id" id="clickpesa_client_id" value="{{ old('clickpesa_client_id', $settings['clickpesa_client_id'] ?? '') }}" />
                    </x-field>
                    <x-field label="API key" name="clickpesa_api_key">
                        <x-form.input type="password" name="clickpesa_api_key" id="clickpesa_api_key" autocomplete="new-password" placeholder="{{ ($storedSecrets['clickpesa_api_key'] ?? false) ? 'Saved, leave blank to keep' : '' }}" />
                    </x-field>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="kade-btn kade-btn-primary">Save Mobile Money Settings</button>
                </div>
            </form>
        </div>
    </div>
    @endunless

    @unless($institution->isInsurer())
    <div class="card">
        <div class="card-header"><h2 class="text-lg font-semibold text-gray-900">Pages for your clients</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.save') }}" class="space-y-4">@csrf
                @foreach(['apply_on' => ['Anybody can ask for a loan on the web', 'It becomes a lead for your staff to call.', route('apply', $institution->code)], 'portal_on' => ['Clients can see their own loans and savings', 'They sign in with a code sent by SMS, so an SMS account must be set up above.', route('portal.sign_in', $institution->code)]] as $key => [$label, $hint, $link])
                    <div><label class="flex items-start gap-2"><input type="hidden" name="{{ $key }}" value="0"><input type="checkbox" name="{{ $key }}" value="1" @checked(($settings[$key] ?? '0') === '1') class="mt-0.5 rounded border-gray-300"><span class="text-sm text-gray-700">{{ $label }}<span class="block text-xs text-gray-600">{{ $hint }}</span></span></label>
                        @if(($settings[$key] ?? '0') === '1')<p class="text-sm mt-1 ml-6 break-all"><a href="{{ $link }}" target="_blank" rel="noopener" class="font-medium hover:underline">{{ $link }}</a></p>@endif</div>
                @endforeach
                <div class="flex justify-end"><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
            </form>
        </div>
    </div>
    @endunless
    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Security</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.save') }}" class="space-y-4">
                @csrf
                <label class="flex items-start gap-2">
                    <input type="hidden" name="require_two_factor" value="0">
                    <input type="checkbox" name="require_two_factor" value="1" @checked(($settings['require_two_factor'] ?? '0') === '1') class="mt-0.5 rounded border-gray-300 text-[#4E5186] focus:ring-[#6E72A8]">
                    <span class="text-sm text-gray-700">Everyone must sign in with a code from their phone<span class="block text-xs text-gray-600">Staff without it are taken to their profile to turn it on before they can work.</span></span>
                </label>
                <div class="flex justify-end">
                    <button type="submit" class="kade-btn kade-btn-primary">Save Security Settings</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
