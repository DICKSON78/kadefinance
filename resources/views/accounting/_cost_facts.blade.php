{{-- The receipt, the taxes and the months of an expense or a bill. --}}
@php use App\Services\Taxes; @endphp
<x-section icon="ph-receipt" title="Receipt and tax">
    <x-show-row icon="ph-receipt" label="EFD receipt" :value="$of->receipt_no ?? 'Not written'" :tone="$of->receipt_no ? 'brand' : 'amber'" />
    <x-show-row icon="ph-identification-card" label="TIN of whoever is paid" :value="$of->tin ?? 'Not written'" />
    <x-show-row icon="ph-percent" label="VAT in the amount" :value="$of->vat > 0 ? 'TZS '.number_format($of->vat, 2).($of->vat_claimed ? ', claimed back' : ', part of the cost') : 'None'" />
    <x-show-row icon="ph-scales" label="Tax to keep back" :value="$of->withholding ? Taxes::KINDS[$of->withholding][0].', '.$of->withholding_rate.'%' : 'None'" />
    @if($of->vat_kept)<x-show-row icon="ph-scales" label="VAT to keep back" :value="Taxes::VAT_KINDS[$of->vat_kept][0].', '.$of->vat_kept_rate.'%'" />@endif
    @if($ahead)<x-show-row icon="ph-hourglass-medium" label="Paid ahead" :value="$ahead->months.' months from '.$ahead->starts_on->format('F Y').($ahead->stopped_at ? ', stopped' : ', TZS '.number_format($ahead->left()).' still to come')" />@endif
</x-section>
