{{-- $kind loan|client|guarantor|collateral|staff and the insurer's own, $owner with its documents, $types, $canAdd, $canDelete --}}
<x-section icon="ph-folder-open" title="{{ $title ?? 'Documents' }}" subtitle="Kept privately and opened only by signed-in staff">@include('partials._papers')</x-section>
