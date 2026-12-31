@extends('layouts.app')
@section('title', 'Settings - FedhaDesk')
@section('content')
@php
    $lender = $institution && ! $institution->isInsurer();
    $now = fn (string $key, $default = '') => old($key, $settings[$key] ?? $default);
    $gateways = ['log' => 'Log only (no real send)', 'macksms' => 'MackSMS (Tanzania)', 'africastalking' => "Africa's Talking", 'twilio' => 'Twilio'];
    $gateway = $settings['sms_gateway'] ?? 'log';
    $on = fn (string $key) => ($settings[$key] ?? '0') === '1';
    $pages = $lender ? [
        'apply_on' => ['Anybody can ask for a loan on the web', 'It becomes a lead for your staff to call.', route('apply', $institution->code)],
        'portal_on' => ['Clients can see their own loans and savings', 'They sign in with a code sent by SMS, so an SMS account must be set up first.', route('portal.sign_in', $institution->code)],
    ] : [];
    $openPages = count(array_filter(array_keys($pages), $on));
@endphp
<x-page-head title="Settings" subtitle="Save on any step. Everything you changed is kept." />

<form method="POST" action="{{ route('settings.save') }}">
    @csrf
    <x-steps stay changedOnly filled>
        <div data-step="Institution" data-icon="ph-buildings" data-note="{{ filled($settings['company_name'] ?? null) ? 'Done' : 'No name yet' }}" @if(filled($settings['company_name'] ?? null)) data-done @endif>
            <x-section icon="ph-buildings" title="Institution" subtitle="Printed on receipts, statements and letters">
                <x-slot:actions>@if ($institution)<a href="{{ route('letters.letterhead') }}" class="kade-btn kade-btn-outline"><i class="ph ph-seal-check"></i> Logo and stamp</a> @endif</x-slot:actions>
                <div class="grid sm:grid-cols-2 gap-5">
                    <div class="sm:col-span-2"><x-field label="Company name" name="company_name" :error="$errors->first('company_name')"><x-form.input name="company_name" id="company_name" :value="$now('company_name')" /></x-field></div>
                    <x-field label="Phone" name="company_phone" :error="$errors->first('company_phone')"><x-form.input name="company_phone" id="company_phone" :value="$now('company_phone')" /></x-field>
                    <x-field label="Email" name="company_email" :error="$errors->first('company_email')"><x-form.input type="email" name="company_email" id="company_email" :value="$now('company_email')" /></x-field>
                    <div class="sm:col-span-2"><x-field label="Address" name="company_address" :error="$errors->first('company_address')"><x-form.textarea name="company_address" id="company_address" rows="2">{{ $now('company_address') }}</x-form.textarea></x-field></div>
                </div>
            </x-section>
        </div>

        <div data-step="Region and currency" data-icon="ph-globe-hemisphere-east" data-note="{{ $settings['currency_code'] ?? 'TZS' }}" data-done>
            <x-section icon="ph-globe-hemisphere-east" title="Region and currency">
                <div class="grid sm:grid-cols-2 gap-5">
                    @foreach([
                        'currency_code' => ['Currency', 'TZS', ['TZS' => 'TZS - Tanzanian Shilling', 'USD' => 'USD - US Dollar', 'KES' => 'KES - Kenyan Shilling', 'UGX' => 'UGX - Ugandan Shilling']],
                        'default_country' => ['Country', 'TZ', ['TZ' => 'Tanzania', 'KE' => 'Kenya', 'UG' => 'Uganda']],
                        'timezone' => ['Time zone', 'Africa/Dar_es_Salaam', ['Africa/Dar_es_Salaam' => 'Dar es Salaam (EAT)', 'Africa/Nairobi' => 'Nairobi (EAT)', 'Africa/Kampala' => 'Kampala (EAT)', 'UTC' => 'UTC']],
                    ] as $key => [$label, $usual, $choices])
                        <x-field :label="$label" :name="$key" :error="$errors->first($key)"><x-form.select :name="$key" :id="$key">@foreach($choices as $value => $text)<option value="{{ $value }}" @selected($now($key, $usual) === $value)>{{ $text }}</option>@endforeach</x-form.select></x-field>
                    @endforeach
                </div>
            </x-section>
        </div>

        @php $mailOn = filled($settings['smtp_host'] ?? null); $inOn = filled($settings['imap_host'] ?? null); @endphp
        <div data-step="Email" data-icon="ph-envelope-simple" data-note="{{ $mailOn ? ($inOn || ! $institution ? 'Connected' : 'Sending only') : ($asked ? 'Asked, we call you' : 'Not connected') }}" @if($mailOn) data-done @endif>
            @if($connectsMail)
                <x-section icon="ph-envelope-simple" title="Email" subtitle="{{ $institution ? 'The mail server of this institution' : 'Used by institutions without a mail server of their own' }}">
                    <x-slot:actions><button type="submit" form="checkMail" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-plugs-connected"></i> Check the account</button></x-slot:actions>
                    @if($asked)<div class="notice notice-info"><span><strong>{{ $asked['by'] }} asked for {{ $asked['address'] }}</strong> on {{ \Illuminate\Support\Carbon::parse($asked['at'])->format('d M Y') }}{{ $asked['provider'] ? ', with '.$asked['provider'] : '' }}. Phone {{ $asked['phone'] }}.</span></div>@endif
                    <h4 class="font-semibold text-sm mb-3">Sending (SMTP)</h4>
                    <div class="grid sm:grid-cols-2 gap-5">
                        <x-field label="Server" name="smtp_host" :error="$errors->first('smtp_host')"><x-form.input name="smtp_host" id="smtp_host" :value="$now('smtp_host')" placeholder="mail.office.co.tz" /></x-field>
                        <x-field label="Port" name="smtp_port" :error="$errors->first('smtp_port')" hint="587, or 465"><x-form.input name="smtp_port" id="smtp_port" inputmode="numeric" :value="$now('smtp_port', '587')" /></x-field>
                        <x-field label="Username" name="smtp_username" :error="$errors->first('smtp_username')"><x-form.input name="smtp_username" id="smtp_username" autocomplete="off" :value="$now('smtp_username')" placeholder="info@office.co.tz" /></x-field>
                        <x-field label="Password" name="smtp_password" :error="$errors->first('smtp_password')"><x-form.input type="password" name="smtp_password" id="smtp_password" autocomplete="new-password" :placeholder="($storedSecrets['smtp_password'] ?? false) ? 'Saved, leave blank to keep' : ''" /></x-field>
                        <x-field label="Sent from (address)" name="smtp_from_address" :error="$errors->first('smtp_from_address')" hint="Empty uses the username"><x-form.input type="email" name="smtp_from_address" id="smtp_from_address" :value="$now('smtp_from_address')" /></x-field>
                        <x-field label="Sent from (name)" name="smtp_from_name" :error="$errors->first('smtp_from_name')"><x-form.input name="smtp_from_name" id="smtp_from_name" :value="$now('smtp_from_name')" /></x-field>
                    </div>
                    @if($institution)
                        <h4 class="font-semibold text-sm mt-7 mb-1">Incoming (IMAP)</h4>
                        <p class="text-sm text-gray-600 mb-3">With this, answers of clients come to the Mail page. The mail stays on the server.</p>
                        <div class="grid sm:grid-cols-2 gap-5">
                            <x-field label="Server" name="imap_host" :error="$errors->first('imap_host')"><x-form.input name="imap_host" id="imap_host" :value="$now('imap_host')" placeholder="mail.office.co.tz" /></x-field>
                            <div class="grid grid-cols-2 gap-4">
                                <x-field label="Port" name="imap_port" :error="$errors->first('imap_port')"><x-form.input name="imap_port" id="imap_port" inputmode="numeric" :value="$now('imap_port', '993')" /></x-field>
                                <x-field label="Encryption" name="imap_security"><x-form.select name="imap_security" id="imap_security">@foreach(['ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS'] as $value => $text)<option value="{{ $value }}" @selected($now('imap_security', 'ssl') === $value)>{{ $text }}</option>@endforeach</x-form.select></x-field>
                            </div>
                            <x-field label="Username" name="imap_username" hint="Empty uses the one for sending"><x-form.input name="imap_username" id="imap_username" autocomplete="off" :value="$now('imap_username')" /></x-field>
                            <x-field label="Password" name="imap_password" hint="Empty uses the one for sending"><x-form.input type="password" name="imap_password" id="imap_password" autocomplete="new-password" :placeholder="($storedSecrets['imap_password'] ?? false) ? 'Saved, leave blank to keep' : ''" /></x-field>
                        </div>
                        @if($mailAccount?->problem)<div class="notice notice-danger mt-5 !mb-0"><span><strong>The last time the mail did not come in.</strong> {{ $mailAccount->problem }}</span></div>@elseif($mailAccount?->checked_at)<p class="form-help mt-4">Last looked at {{ $mailAccount->checked_at->format('d M Y, H:i') }}.</p>@endif
                    @endif
                </x-section>
            @else
                <x-section icon="ph-envelope-simple" title="Email" subtitle="Your own address, for sending and for answers of clients">
                    @if($mailOn)
                        <div class="flex items-start gap-4"><span class="section-icon !bg-brand-100 !text-brand-700"><i class="ph ph-check"></i></span><div><p class="font-semibold">{{ ($settings['smtp_from_address'] ?? null) ?: ($settings['smtp_username'] ?? '') }}</p><p class="text-sm text-gray-600 mt-0.5">{{ $inOn ? 'Emails leave from this address, and what comes in is on the Mail page.' : 'Emails leave from this address. Answers are not brought in yet.' }}</p>
                            @if($mailAccount?->problem)<p class="text-sm text-red-700 mt-2">{{ $mailAccount->problem }} Call our support.</p>@endif</div></div>
                    @elseif($asked)
                        <div class="flex items-start gap-4"><span class="section-icon"><i class="ph ph-hourglass-medium"></i></span><div><p class="font-semibold">You asked for {{ $asked['address'] }}</p><p class="text-sm text-gray-600 mt-0.5">On {{ \Illuminate\Support\Carbon::parse($asked['at'])->format('d M Y') }}. Our support calls {{ $asked['phone'] }} to finish it.</p></div></div>
                    @else
                        <div class="flex items-start gap-4"><span class="section-icon"><i class="ph ph-plugs"></i></span><div><p class="font-semibold">No mail server is connected</p><p class="text-sm text-gray-600 mt-0.5">Emails are written down but do not leave. Our support connects your mail server for you.</p>
                            <button type="button" class="kade-btn kade-btn-primary mt-3" onclick="openModal('askMail')"><i class="ph ph-plugs-connected"></i> Ask support to connect it</button></div></div>
                    @endif
                    @include('settings._support')
                </x-section>
            @endif
        </div>

        @unless($institution)
            <div data-step="Support" data-icon="ph-headset" data-note="{{ $support ? 'Shown to institutions' : 'Nothing yet' }}" @if($support) data-done @endif>
                <x-section icon="ph-headset" title="Support" subtitle="Whom institutions call, for example to connect their mail server">
                    <div class="grid sm:grid-cols-2 gap-5">
                        <x-field label="Phone" name="support_phone" :error="$errors->first('support_phone')"><x-form.input type="tel" name="support_phone" id="support_phone" :value="$now('support_phone')" /></x-field>
                        <x-field label="WhatsApp" name="support_whatsapp" :error="$errors->first('support_whatsapp')"><x-form.input type="tel" name="support_whatsapp" id="support_whatsapp" :value="$now('support_whatsapp')" placeholder="255712345678" /></x-field>
                        <x-field label="Email" name="support_email" :error="$errors->first('support_email')"><x-form.input type="email" name="support_email" id="support_email" :value="$now('support_email')" /></x-field>
                    </div>
                </x-section>
            </div>
            @php $ways = \App\Services\WorkAccounts::PROVIDERS; $ready = array_filter(array_keys($ways), fn ($way) => filled($settings["{$way}_client_id"] ?? null) && ($storedSecrets["{$way}_client_secret"] ?? false)); @endphp
            <div data-step="Work accounts" data-icon="ph-identification-badge" data-note="{{ $ready ? implode(', ', array_map(fn ($way) => $ways[$way]['name'], $ready)) : 'Password only' }}" @if($ready) data-done @endif>
                <x-section icon="ph-identification-badge" title="Work accounts" subtitle="Staff of every institution can sign in with their Google or Microsoft account">
                    <div class="space-y-6">
                        @foreach($ways as $way => $about)
                            <div class="grid sm:grid-cols-2 gap-5 {{ $loop->first ? '' : 'border-t border-[#EDF0F9] pt-5' }}">
                                <p class="sm:col-span-2 flex items-center gap-2.5 text-sm font-semibold">@include('auth._provider_mark', ['provider' => $way]) {{ $about['name'] }}</p>
                                <x-field label="Client ID" :name="$way.'_client_id'" :error="$errors->first($way.'_client_id')"><x-form.input :name="$way.'_client_id'" :id="$way.'_client_id'" :value="$now($way.'_client_id')" autocomplete="off" /></x-field>
                                <x-field label="Client secret" :name="$way.'_client_secret'" :hint="($storedSecrets[$way.'_client_secret'] ?? false) ? 'Stored. Leave it empty to keep it' : null" :error="$errors->first($way.'_client_secret')"><x-form.input type="password" :name="$way.'_client_secret'" :id="$way.'_client_secret'" autocomplete="new-password" /></x-field>
                                <p class="sm:col-span-2 text-sm text-gray-600">Address to write there as the redirect URI: <code class="font-mono break-all">{{ route('login.with.back', $way) }}</code></p>
                            </div>
                        @endforeach
                    </div>
                </x-section>
            </div>
        @endunless

        <div data-step="SMS" data-icon="ph-chat-circle-text" data-note="{{ $gateway === 'log' ? 'Not sending yet' : strtok($gateways[$gateway] ?? $gateway, '(') }}" @if($gateway !== 'log') data-done @endif x-data="{ gateway: @js($now('sms_gateway', 'log')) }">
            <x-section icon="ph-chat-circle-text" title="SMS" subtitle="Reminders, receipts and sign-in codes">
                @if($gateway === 'macksms')<x-slot:actions><button type="submit" form="checkSms" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-plugs-connected"></i> Check the account</button></x-slot:actions> @endif
                <div class="grid sm:grid-cols-2 gap-5">
                    <x-field label="Send through" name="sms_gateway" :error="$errors->first('sms_gateway')"><x-form.select name="sms_gateway" id="sms_gateway" x-model="gateway">@foreach($gateways as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</x-form.select></x-field>
                    <x-field label="Sender ID" name="sms_sender_id" :error="$errors->first('sms_sender_id')" hint="The name clients see"><x-form.input name="sms_sender_id" id="sms_sender_id" :value="$now('sms_sender_id', 'FedhaDesk')" /></x-field>
                    <div x-show="gateway !== 'log'" x-cloak><label class="form-label" for="sms_username" x-text="{ macksms: 'Secret key', twilio: 'Account SID' }[gateway] ?? 'Username'">Username</label><x-form.input name="sms_username" id="sms_username" autocomplete="off" :value="$now('sms_username')" /></div>
                    <div x-show="gateway !== 'log'" x-cloak><label class="form-label" for="sms_api_key" x-text="{ macksms: 'Secret code', twilio: 'Auth token' }[gateway] ?? 'API key'">API key</label><x-form.input type="password" name="sms_api_key" id="sms_api_key" autocomplete="new-password" :placeholder="($storedSecrets['sms_api_key'] ?? false) ? 'Saved, leave blank to keep' : ''" /></div>
                    <div class="sm:col-span-2"><x-field label="Only send to these numbers" name="sms_phone_whitelist" :error="$errors->first('sms_phone_whitelist')" hint="For testing. Separate them with commas. Leave empty to send to all clients."><x-form.input name="sms_phone_whitelist" id="sms_phone_whitelist" :value="$now('sms_phone_whitelist')" placeholder="+255712345678" /></x-field></div>
                </div>
            </x-section>
        </div>

        @if($lender)
            <div data-step="Mobile money" data-icon="ph-device-mobile" data-note="{{ $on('clickpesa_enabled') ? 'On' : 'Off' }}" @if($on('clickpesa_enabled')) data-done @endif>
                <x-section icon="ph-device-mobile" title="Mobile money" subtitle="Money comes into and leaves your own ClickPesa account">
                    <div class="space-y-5">
                        <label class="reg-option"><input type="hidden" name="clickpesa_enabled" value="0"><input type="checkbox" name="clickpesa_enabled" value="1" @checked($now('clickpesa_enabled', '0') === '1') class="rounded border-gray-300"><span><b>Accept repayments by phone</b></span></label>
                        <div class="grid sm:grid-cols-2 gap-5">
                            <x-field label="Client ID" name="clickpesa_client_id" :error="$errors->first('clickpesa_client_id')"><x-form.input name="clickpesa_client_id" id="clickpesa_client_id" autocomplete="off" :value="$now('clickpesa_client_id')" /></x-field>
                            <x-field label="API key" name="clickpesa_api_key" :error="$errors->first('clickpesa_api_key')"><x-form.input type="password" name="clickpesa_api_key" id="clickpesa_api_key" autocomplete="new-password" :placeholder="($storedSecrets['clickpesa_api_key'] ?? false) ? 'Saved, leave blank to keep' : ''" /></x-field>
                        </div>
                        <label class="reg-option"><input type="hidden" name="clickpesa_payouts" value="0"><input type="checkbox" name="clickpesa_payouts" value="1" @checked($now('clickpesa_payouts', '0') === '1') class="rounded border-gray-300"><span><b>Send loans to banks and phones</b><small class="block text-gray-600">Whoever pays a loan out can send it from the ClickPesa account. This is real money from the first one.</small></span></label>
                        <div class="grid sm:grid-cols-2 gap-5">
                            <x-field label="Largest single payout (TZS)" name="clickpesa_largest_payout" hint="Empty for no limit" :error="$errors->first('clickpesa_largest_payout')"><x-form.input type="number" min="0" name="clickpesa_largest_payout" id="clickpesa_largest_payout" :value="$now('clickpesa_largest_payout')" /></x-field>
                            <x-field label="Checksum key" name="clickpesa_checksum_key" hint="Only if checksum is switched on in ClickPesa" :error="$errors->first('clickpesa_checksum_key')"><x-form.input type="password" name="clickpesa_checksum_key" id="clickpesa_checksum_key" autocomplete="new-password" :placeholder="($storedSecrets['clickpesa_checksum_key'] ?? false) ? 'Saved, leave blank to keep' : ''" /></x-field>
                        </div>
                    </div>
                </x-section>
            </div>

            <div data-step="Pages for clients" data-icon="ph-browser" data-note="{{ $openPages ? $openPages.' open' : 'Closed' }}" @if($openPages) data-done @endif>
                <x-section icon="ph-browser" title="Pages for clients" subtitle="What people outside the office can open">
                    <div class="space-y-4">
                        @foreach($pages as $key => [$label, $about, $link])
                            <div>
                                <label class="reg-option"><input type="hidden" name="{{ $key }}" value="0"><input type="checkbox" name="{{ $key }}" value="1" @checked($now($key, '0') === '1') class="rounded border-gray-300"><span><b>{{ $label }}</b><span class="block text-sm text-gray-600 mt-0.5">{{ $about }}</span></span></label>
                                @if($on($key))<p class="text-sm mt-2 ml-1 break-all"><i class="ph ph-link"></i> <a href="{{ $link }}" target="_blank" rel="noopener" class="font-medium hover:underline">{{ $link }}</a></p>@endif
                            </div>
                        @endforeach
                        <label class="reg-option"><input type="hidden" name="offer_needed" value="0"><input type="checkbox" name="offer_needed" value="1" @checked($now('offer_needed', '0') === '1') class="rounded border-gray-300"><span><b>A loan is paid out only after the borrower agreed to its terms there</b><span class="block text-sm text-gray-600 mt-0.5">They get an SMS when the loan is approved. It works while clients can see their own loans.</span></span></label>
                        <fieldset><legend class="form-label">Colour of these pages</legend><div class="flex flex-wrap gap-2">@foreach(\App\Http\Middleware\ClientPages::COLOURS as $value => $name)<label class="kade-chip cursor-pointer"><input type="radio" name="portal_colour" value="{{ $value }}" @checked($now('portal_colour', '#2F5D5B') === $value)><span class="inline-block w-4 h-4 rounded-full" style="background:{{ $value }}"></span> {{ $name }}</label>@endforeach</div>
                            <p class="text-sm text-gray-600 mt-2">Your logo is taken from the letterhead, under <a href="{{ route('letters.letterhead') }}" class="font-medium hover:underline">Letters</a>.</p></fieldset>
                    </div>
                </x-section>
            </div>
        @endif

        @if($institution)
            <div data-step="Security" data-icon="ph-shield-check" data-note="{{ $on('require_two_factor') ? 'Code needed' : 'Password only' }}" @if($on('require_two_factor')) data-done @endif>
                <x-section icon="ph-shield-check" title="Security">
                    <label class="reg-option"><input type="hidden" name="require_two_factor" value="0"><input type="checkbox" name="require_two_factor" value="1" @checked($now('require_two_factor', '0') === '1') class="rounded border-gray-300"><span><b>Everyone must sign in with a code from their phone</b><span class="block text-sm text-gray-600 mt-0.5">Staff without it are taken to their profile to turn it on before they can work.</span></span></label>
                </x-section>
            </div>
        @endif
    </x-steps>
</form>
@if($connectsMail)<form id="checkMail" method="POST" action="{{ route('settings.mail.check') }}">@csrf</form>
@else
    <x-modal id="askMail" icon="ph-plugs-connected" title="Connect your mail" subtitle="We call you and finish it together">
        <form method="POST" action="{{ route('settings.mail.ask') }}" class="space-y-4">@csrf
            <x-field label="Email address of the office" name="mail_address" required :error="$errors->first('mail_address')"><x-form.input type="email" name="mail_address" id="mail_address" :value="old('mail_address', $settings['company_email'] ?? '')" required /></x-field>
            <x-field label="Who keeps your mail" name="mail_provider" hint="The company you pay for it, if you know it"><x-form.input name="mail_provider" id="mail_provider" :value="old('mail_provider')" placeholder="Google, cPanel, Microsoft" /></x-field>
            <x-field label="Phone we can call" name="mail_phone" required :error="$errors->first('mail_phone')"><x-form.input type="tel" name="mail_phone" id="mail_phone" :value="old('mail_phone', auth()->user()->phone ?: ($settings['company_phone'] ?? ''))" required /></x-field>
            <p class="text-sm text-gray-600">Do not write the password here. We ask for it when we call.</p>
            @include('insurer._buttons', ['modal' => 'askMail', 'label' => 'Send'])
        </form>
    </x-modal>
@endif
<form id="checkSms" method="POST" action="{{ route('settings.sms') }}">@csrf</form>
@endsection
