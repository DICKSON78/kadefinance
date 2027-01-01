<x-modal id="invoicePaid" icon="ph-check-circle" title="The money came" subtitle="The plan starts or goes on at once">
    <form method="POST" action="" class="space-y-4">@csrf
        <p class="font-medium" data-about></p>
        <x-field label="How it was paid" name="payment_method"><x-form.select name="payment_method" id="payment_method">@foreach(['Bank Transfer', 'Mobile Money', 'Cash', 'Cheque'] as $way)<option value="{{ $way }}">{{ $way }}</option>@endforeach</x-form.select></x-field>
        @include('insurer._buttons', ['modal' => 'invoicePaid', 'label' => 'It is paid'])
    </form>
</x-modal>
<script>
    function invoicePaid(button) {
        const box = document.getElementById('invoicePaid');
        box.querySelector('form').action = button.dataset.url;
        box.querySelector('[data-about]').textContent = button.dataset.about;
        openModal('invoicePaid');
    }
</script>
