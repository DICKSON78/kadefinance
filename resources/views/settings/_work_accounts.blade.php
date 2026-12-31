@if($providers || $workAccounts->isNotEmpty())
<div class="card" id="work-accounts">
    <div class="card-header"><h2 class="text-lg font-semibold text-gray-900">Sign in with a work account</h2></div>
    <div class="card-body space-y-5">
        <p class="text-sm text-gray-600">Connect the Google or Microsoft account you use for work, and sign in without typing a password here.{{ $user->usesTwoFactor() ? ' The code from your phone is still asked for.' : '' }}</p>
        @foreach(\App\Services\WorkAccounts::PROVIDERS as $provider => $about)
            @php $account = $workAccounts->get($provider); @endphp
            @continue(! $account && ! isset($providers[$provider]))
            <form method="POST" action="{{ $account ? route('users.work_accounts.destroy', $provider) : route('users.work_accounts.start', $provider) }}" class="flex flex-wrap items-end gap-3 border-t border-[#EDF0F9] pt-4">
                @csrf
                @if($account) @method('DELETE') @endif
                <input type="hidden" name="for" value="{{ $provider }}">
                <div class="w-full flex items-center gap-2.5 text-sm">@include('auth._provider_mark') <span class="font-medium">{{ $about['name'] }}</span><span class="text-gray-600 min-w-0 break-words">{{ $account ? $account->email.($account->last_used_at ? ', last used '.$account->last_used_at->format('d M Y') : '') : 'Not connected' }}</span></div>
                <x-field label="Your password" :name="'password_'.$provider" :error="old('for') === $provider ? $errors->workAccount->first('password') : null"><x-form.input type="password" name="password" :id="'password_'.$provider" autocomplete="current-password" required /></x-field>
                <button type="submit" class="kade-btn {{ $account ? 'kade-btn-outline' : 'kade-btn-primary' }}">{{ $account ? 'Disconnect' : 'Connect' }}</button>
            </form>
        @endforeach
    </div>
</div>
@endif
