{{-- The form that asks the platform for help. $from: the page they came from. --}}
<x-modal id="askSupport" icon="ph-lifebuoy" title="Ask FedhaDesk" subtitle="We answer here, and the bell tells you" size="lg">
    <form method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data" class="space-y-4">@csrf<input type="hidden" name="_form" value="ask">
        <div><p class="form-label">What is it about? <span class="req">*</span></p><div class="grid sm:grid-cols-2 gap-3">
            @foreach(\Illuminate\Support\Arr::except(\App\Models\SupportRequest::KINDS, ['branches', 'chat']) as $key => [$icon, $name])<label class="reg-option"><input type="radio" name="kind" value="{{ $key }}" @checked(old('kind', 'help') === $key) required><i class="ph-fill {{ $icon }}"></i><span><b>{{ $name }}</b></span></label>@endforeach
        </div></div>
        <x-field label="In a few words" name="subject" required><x-form.input id="subject" name="subject" :value="old('subject')" maxlength="160" placeholder="The payment modal shows an error" required /></x-field>
        <x-field label="What happened?" name="body" required hint="What you pressed, and what the screen said. If it gave a code, write the code."><x-form.textarea id="body" name="body" rows="5" maxlength="4000" required>{{ old('body') }}</x-form.textarea></x-field>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="On which page?" name="page"><x-form.input id="page" name="page" :value="old('page', $from)" placeholder="/loans" /></x-field>
            <x-field label="Picture of the screen" name="file" hint="Picture or PDF, up to 5 MB"><input type="file" id="file" name="file" accept="image/*,application/pdf" class="kade-input"></x-field>
        </div>
        @include('insurer._buttons', ['modal' => 'askSupport', 'label' => 'Send'])
    </form>
</x-modal>
