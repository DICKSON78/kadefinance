{{-- The five steps that open an institution. People register themselves with it, and the platform owner opens one for them ($forThem). --}}
@php
    $forThem ??= false;
    $steps = [
        ['Institution', $forThem ? 'About the institution' : 'Tell us about your institution', 'ph-bank', ['institution_name', 'institution_type', 'institution_phone', 'institution_email']],
        ['Registration', $forThem ? 'Where it is and how it is licensed' : 'Where you are and how you are licensed', 'ph-certificate', ['region_id', 'district_id', 'ward_id', 'street_id', 'institution_address', 'tin_no', 'bot_license_no', 'bot_supervision', 'bot_registration_date']],
        ['Main office', $forThem ? 'Its main office' : 'Your main office', 'ph-buildings', ['branch_name', 'branch_phone', 'branch_email', 'branch_address']],
        ['Apps', $forThem ? 'Choose what it needs' : 'Choose what your office needs', 'ph-squares-four', ['apps', 'apps.*']],
        [$forThem ? 'Director' : 'Your account', $forThem ? 'The director, who signs in first' : 'The first login, with full access', 'ph-user-circle', ['name', 'username', 'email', 'phone', 'password']],
    ];
    $failed = collect($steps)->search(fn (array $step) => $errors->hasAny($step[3]));
    $chosen = old('apps', array_keys($optionalApps));
@endphp
<div x-data="registration()">
    <div class="flex items-baseline justify-between gap-4">
        <{{ $forThem ? 'h4' : 'h1' }} class="{{ $forThem ? 'text-lg' : 'text-2xl' }} font-semibold" x-text="titles[step]">{{ $steps[0][1] }}</{{ $forThem ? 'h4' : 'h1' }}>
        <span class="text-sm text-gray-600 whitespace-nowrap" x-text="`Step ${step + 1} of ${titles.length}`">Step 1 of {{ count($steps) }}</span>
    </div>

    <ol class="reg-steps" aria-label="Registration steps">
        @foreach($steps as $index => [$label, , $icon])
            <li :class="{ 'is-done': step > {{ $index }}, 'is-now': step === {{ $index }} }" class="{{ $index === 0 ? 'is-now' : '' }}">
                <button type="button" @click="open({{ $index }})" :disabled="{{ $index }} > reached" :aria-current="step === {{ $index }} ? 'step' : false" aria-label="{{ $label }}">
                    <span><i class="ph" :class="step > {{ $index }} ? 'ph-check' : '{{ $icon }}'"></i></span>
                    <b>{{ $label }}</b>
                </button>
            </li>
        @endforeach
    </ol>

    <form method="POST" action="{{ route($forThem ? 'saas.institutions.store' : 'register.post') }}" novalidate x-ref="form" @submit="submit($event)">
        @csrf

        <fieldset class="reg-step" x-show="step === 0">
            <x-field label="Institution name" name="institution_name" required><x-form.input id="institution_name" name="institution_name" :value="old('institution_name')" placeholder="Kilimanjaro Savings" autocomplete="organization" required /></x-field>
            <div>
                <p class="form-label">Type <span class="req">*</span></p>
                <div class="grid grid-cols-2 gap-3">
                    @foreach($institutionTypes as $type)
                        @php $about = \App\Models\InstitutionType::ABOUT[$type->name] ?? [$type->name, '']; @endphp
                        <label class="reg-option">
                            <input type="radio" name="institution_type" x-model="type" @change="suggest()" value="{{ $type->name }}" @checked(old('institution_type') === $type->name) required>
                            <span><b>{{ $about[0] }}</b><small>{{ $about[1] }}</small></span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Phone" name="institution_phone"><x-form.input type="tel" id="institution_phone" name="institution_phone" :value="old('institution_phone')" placeholder="+255 700 000 000" /></x-field>
                <x-field label="Email" name="institution_email"><x-form.input type="email" id="institution_email" name="institution_email" :value="old('institution_email')" placeholder="info@institution.co.tz" /></x-field>
            </div>
        </fieldset>

        <fieldset class="reg-step" x-show="step === 1" x-cloak>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-location-fields :required="['region', 'district']" />
                <div class="sm:col-span-2"><x-field label="Physical address" name="institution_address"><x-form.input id="institution_address" name="institution_address" :value="old('institution_address')" placeholder="Road, building, plot number" /></x-field></div>
                <x-field label="TIN" name="tin_no"><x-form.input id="tin_no" name="tin_no" :value="old('tin_no')" placeholder="123-456-789" /></x-field>
                <x-field label="Licence or registration number" name="bot_license_no"><x-form.input id="bot_license_no" name="bot_license_no" :value="old('bot_license_no')" /></x-field>
                <div x-show="type !== 'BIMA'"><x-field label="Supervision" name="bot_supervision"><x-form.select id="bot_supervision" name="bot_supervision" ::disabled="type === 'BIMA'"><option value="">Choose</option>@foreach($botSupervisions as $supervision)<option @selected(old('bot_supervision') === $supervision->name)>{{ $supervision->name }}</option>@endforeach</x-form.select></x-field></div>
                <x-field label="Registered on" name="bot_registration_date"><x-form.input type="date" id="bot_registration_date" name="bot_registration_date" max="{{ today()->toDateString() }}" :value="old('bot_registration_date')" /></x-field>
            </div>
            <p class="form-help">No papers at hand? Leave the tax and licence details blank{{ $forThem ? '; the director fills them in later' : ' and fill them in later' }} under Settings.</p>
        </fieldset>

        <fieldset class="reg-step" x-show="step === 2" x-cloak>
            <x-field label="Office name" name="branch_name" required><x-form.input id="branch_name" name="branch_name" :value="old('branch_name', 'Head Office')" required /></x-field>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Phone" name="branch_phone"><x-form.input type="tel" id="branch_phone" name="branch_phone" :value="old('branch_phone')" placeholder="+255 700 000 000" /></x-field>
                <x-field label="Email" name="branch_email"><x-form.input type="email" id="branch_email" name="branch_email" :value="old('branch_email')" placeholder="office@institution.co.tz" /></x-field>
            </div>
            <x-field label="Address" name="branch_address"><x-form.input id="branch_address" name="branch_address" :value="old('branch_address')" placeholder="Road, building, plot number" /></x-field>
            <p class="form-help">Anything left blank is taken from the institution. {{ $forThem ? 'The director adds' : 'You can add' }} other branches after signing in.</p>
        </fieldset>

        <fieldset class="reg-step" x-show="step === 3" x-cloak>
            <input type="hidden" name="apps[]" value="">
            <div class="grid sm:grid-cols-2 gap-3">
                @foreach($optionalApps as $key => $app)
                    <label class="reg-option" @if(isset($app['for'])) x-show="(type === 'BIMA') === {{ $app['for'] === 'insurers' ? 'true' : 'false' }}" @endif>
                        <input type="checkbox" name="apps[]" value="{{ $key }}" @checked(in_array($key, $chosen, true))>
                        <i class="ph-fill {{ $app['icon'] }}"></i>
                        <span><b>{{ $app['name'] }}</b><small>{{ $app['tagline'] }}</small></span>
                    </label>
                @endforeach
            </div>
            <p class="form-help"><span x-text="type === 'BIMA' ? 'Policies, premium, claims, reinsurance' : 'Borrowers, loans'">Borrowers, loans</span>, staff and settings are always included. {{ $forThem ? 'The director' : 'You' }} can add or remove apps at any time.</p>
        </fieldset>

        <fieldset class="reg-step" x-show="step === 4" x-cloak>
            <x-field label="Full name" name="name" required><x-form.input id="name" name="name" :value="old('name')" :autocomplete="$forThem ? 'off' : 'name'" required /></x-field>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Email" name="email" required :hint="$forThem ? 'They sign in with this' : 'You sign in with this'"><x-form.input type="email" id="email" name="email" :value="old('email')" :autocomplete="$forThem ? 'off' : 'email'" required /></x-field>
                <x-field label="Phone" name="phone"><x-form.input type="tel" id="phone" name="phone" :value="old('phone')" :autocomplete="$forThem ? 'off' : 'tel'" /></x-field>
                <div>
                    <label class="form-label" for="password">{{ $forThem ? 'First password' : 'Password' }} <span class="req">*</span></label>
                    <div class="relative">
                        <x-form.input ::type="shown ? 'text' : 'password'" type="password" id="password" name="password" x-model="password" class="!pr-11" autocomplete="new-password" required />
                        <button type="button" class="absolute inset-y-0 right-0 px-3.5 text-gray-500" @click="shown = ! shown" :aria-label="shown ? 'Hide password' : 'Show password'"><i class="ph" :class="shown ? 'ph-eye-slash' : 'ph-eye'"></i></button>
                    </div>
                </div>
                <x-field label="Password again" name="password_confirmation" required><x-form.input ::type="shown ? 'text' : 'password'" type="password" id="password_confirmation" name="password_confirmation" x-model="again" autocomplete="new-password" required /></x-field>
            </div>
            <ul class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                <template x-for="[label, ok] in checks" :key="label"><li class="flex items-center gap-1.5" :class="ok ? 'text-green-700' : 'text-gray-600'"><i class="ph" :class="ok ? 'ph-check-circle' : 'ph-circle'"></i><span x-text="label"></span></li></template>
            </ul>
            @if($forThem)<p class="form-help">Give the director this password. They change it after signing in.</p>
            @else<label class="flex items-start gap-2 text-sm"><input type="checkbox" id="terms" class="mt-1" required> <span>I may register this institution, and I agree to the <a href="{{ route('terms') }}" target="_blank" class="underline">Terms of Service</a> and <a href="{{ route('privacy') }}" target="_blank" class="underline">Privacy Policy</a>.</span></label>@endif
        </fieldset>

        <div class="flex items-center justify-between gap-3 mt-7">
            <button type="button" class="kade-btn kade-btn-outline" x-show="step > 0" x-cloak @click="open(step - 1)"><i class="ph ph-arrow-left"></i> Back</button>
            <button type="submit" data-wait="{{ $forThem ? 'Opening the institution…' : 'Opening your account…' }}" class="kade-btn kade-btn-primary !px-6 !py-2.5 ml-auto" :disabled="sending"><span x-text="step === titles.length - 1 ? @js($forThem ? 'Open institution' : 'Start free trial') : 'Continue'">Continue</span> <i class="ph ph-arrow-right"></i></button>
        </div>
    </form>
</div>

<script>
    function registration() {
        return {
            titles: @js(array_column($steps, 1)), step: {{ $failed === false ? 0 : $failed }}, reached: {{ $errors->any() ? count($steps) - 1 : 0 }}, sending: false, type: @js(old('institution_type', '')),
            password: '', again: '', shown: false,

            get checks() {
                return [['10 characters', this.password.length >= 10], ['A capital and a small letter', /[a-z]/.test(this.password) && /[A-Z]/.test(this.password)], ['A number', /\d/.test(this.password)], ['Both the same', this.password !== '' && this.password === this.again]];
            },

            // The first field of a step the browser itself would refuse.
            refused(step) { return [...this.$refs.form.querySelectorAll('fieldset')[step].querySelectorAll('input, select')].find(field => ! field.checkValidity()); },

            // A village savings group begins with its own app and the books; the rest can be ticked too.
            suggest() { this.$refs.form.querySelectorAll('input[type=checkbox][name="apps[]"]').forEach(box => { box.checked = this.type !== 'VICOBA' || ['vicoba', 'accounting'].includes(box.value); }); },

            open(step) {
                if (step > this.reached) { return; }
                this.step = step;
                (this.$root.closest('.modal-content') ?? window).scrollTo({ top: 0, behavior: 'smooth' });
            },

            submit(event) {
                // Enter and the button both mean "go on" until the last step.
                const last = this.step === this.titles.length - 1;
                const wrong = last ? this.titles.findIndex((title, step) => this.refused(step)) : (this.refused(this.step) ? this.step : -1);
                const weak = last && this.checks.some(([label, ok]) => ! ok);

                if (last && wrong === -1 && ! weak && ! this.sending) { this.sending = true; return; }
                event.preventDefault();

                if (wrong !== -1) {
                    this.step = wrong;
                    this.$nextTick(() => this.refused(wrong).reportValidity());
                } else if (weak) {
                    document.getElementById('password').focus();
                } else if (! last) {
                    this.reached = Math.max(this.reached, this.step + 1);
                    this.open(this.step + 1);
                }
            },
        };
    }
</script>
