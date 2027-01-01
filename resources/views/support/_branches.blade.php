{{-- Asks the platform for room for more branches. --}}
<x-modal id="askBranches" icon="ph-buildings" title="Ask for more branches" subtitle="FedhaDesk answers with the price, if there is one">
    <form method="POST" action="{{ route('support.store') }}" class="space-y-4">@csrf<input type="hidden" name="kind" value="branches">
        <x-field label="How many more?" name="branches" required><x-form.input type="number" id="branches" name="branches" min="1" max="500" :value="old('branches', 1)" required /></x-field>
        <x-field label="Where, and when do they open?" name="body" required><x-form.textarea id="branches_body" name="body" rows="4" maxlength="4000" placeholder="Mbeya in March, Songea in June" required>{{ old('body') }}</x-form.textarea></x-field>
        @include('insurer._buttons', ['modal' => 'askBranches', 'label' => 'Ask'])
    </form>
</x-modal>
