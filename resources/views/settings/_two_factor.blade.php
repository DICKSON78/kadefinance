<div class="card" id="two-step">
    <div class="card-header">
        <div class="flex items-center gap-2">
            <h2 class="text-lg font-semibold text-gray-900">Two-step sign-in</h2>
            <span class="badge {{ $user->usesTwoFactor() ? 'badge-green' : 'badge-gray' }}">{{ $user->usesTwoFactor() ? 'On' : 'Off' }}</span>
        </div>
    </div>
    <div class="card-body space-y-4">
        @if($codes = session('recovery_codes'))
            <div class="notice notice-warning">
                <div>
                    <p><strong>Write these down now. They are shown only once.</strong> If you lose your phone, each one signs you in one time.</p>
                    <ul class="grid grid-cols-2 gap-x-8 gap-y-1 mt-3 font-mono text-sm">
                        @foreach($codes as $code)<li>{{ $code }}</li>@endforeach
                    </ul>
                </div>
            </div>
        @endif

        @if($user->usesTwoFactor())
            <p class="text-sm text-gray-600">After your password we ask for the 6-digit code from the app on your phone. You have {{ count($user->two_factor_recovery_codes ?? []) }} recovery codes left.</p>
        @elseif($user->two_factor_secret)
            <ol class="list-decimal pl-5 space-y-3 text-sm text-gray-700">
                <li>Open an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator.</li>
                <li>Add an account, choose to type a key, and enter this one:
                    <span class="block font-mono text-base text-gray-900 mt-1 break-all">{{ trim(chunk_split($user->two_factor_secret, 4, ' ')) }}</span>
                    <a href="{{ \App\Support\Totp::uri($user->two_factor_secret, $user->email) }}" class="font-medium underline text-[#2F5D5B]">On this phone? Open the app directly</a>
                </li>
                <li>Type the 6-digit code that the app shows.</li>
            </ol>
            <form method="POST" action="{{ route('users.two_factor.confirm') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <x-field label="Code from the app" name="code" :error="$errors->first('code')">
                    <x-form.input type="text" name="code" id="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required />
                </x-field>
                <button type="submit" class="kade-btn kade-btn-primary">Turn on</button>
            </form>
        @else
            <p class="text-sm text-gray-600">Someone who learns your password still cannot sign in without a code from your phone.</p>
        @endif

        @if($user->usesTwoFactor() || ! $user->two_factor_secret)
            <form method="POST" action="{{ $user->usesTwoFactor() ? route('users.two_factor.destroy') : route('users.two_factor.start') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                @if($user->usesTwoFactor()) @method('DELETE') @endif
                <x-field label="Your password" name="password" :error="$errors->first('password')">
                    <x-form.input type="password" name="password" id="password" autocomplete="current-password" required />
                </x-field>
                <button type="submit" class="kade-btn {{ $user->usesTwoFactor() ? 'kade-btn-outline' : 'kade-btn-primary' }}">{{ $user->usesTwoFactor() ? 'Turn off' : 'Set up' }}</button>
            </form>
        @endif
    </div>
</div>
