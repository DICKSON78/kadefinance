{{-- What the loan needs on paper, the agreement to sign, and letters to the borrower. --}}
@php
    use App\Models\Document;
    $there = collect($papers)->whereIn('state', ['accepted', 'waiting'])->count();
    $looks = ['accepted' => ['green', 'Checked'], 'waiting' => ['amber', 'To be checked'], 'missing' => ['gray', 'Missing'], 'refused' => ['red', 'Refused'], 'expired' => ['red', 'Expired']];
    $mayAdd = auth()->user()->can('loans.apply');
    $may = ['loan' => $mayAdd, 'collateral' => $mayAdd, 'client' => auth()->user()->can('clients.manage'), 'guarantor' => auth()->user()->can('clients.manage')];
    $signed = $loan->documents->where('type', Document::AGREEMENT);
    $guarantors = collect([$loan->guarantor1, $loan->guarantor2])->filter()->unique('id');
@endphp
<div class="grid lg:grid-cols-2 gap-4 items-start">
<div class="space-y-4 min-w-0">
@if($papers)
<x-section icon="ph-list-checks" title="Papers this loan needs" subtitle="{{ $there }} of {{ count($papers) }} are here">
    <div class="h-2 rounded-full bg-[#E4E6F5] overflow-hidden mb-2" role="img" aria-label="{{ $there }} of {{ count($papers) }} papers are here"><span class="block h-full rounded-full" style="width:{{ round($there / count($papers) * 100) }}%;background:{{ $there === count($papers) ? '#2F8F6B' : '#F69872' }}"></span></div>
    <div class="divide-y divide-gray-100">
        @foreach($papers as $paper)
            @if($paper['document'])<x-paper-row :document="$paper['document']" :label="$paper['label']" :canCheck="$may[$paper['kind']]" />
            @else
            <div class="flex items-center gap-3 py-3">
                <span class="paper-thumb {{ $paper['photo'] ? '' : 'is-missing' }}">@if($paper['photo'])<img src="{{ $paper['photo'] }}" alt="">@else<i class="ph ph-image-square"></i>@endif</span>
                <div class="min-w-0 flex-1"><p class="font-semibold text-sm">{{ $paper['label'] }} <span class="badge badge-{{ $looks[$paper['state']][0] }} ml-1">{{ $paper['photo'] ? 'On file' : $looks[$paper['state']][1] }}</span></p><p class="text-xs text-gray-600">{{ \App\Services\LoanPapers::TIMES[$paper['when']] }}</p></div>
                @if(! $paper['photo'] && $may[$paper['kind']])<button type="button" class="kade-btn kade-btn-outline kade-btn-sm shrink-0" onclick="addPaper(@js(route('documents.store', [$paper['kind'], $paper['id']])), @js($paper['type']), @js($paper['label']))"><i class="ph ph-upload-simple"></i> Add</button>@endif
            </div>
            @endif
        @endforeach
    </div>
</x-section>
@endif
@include('partials.documents', ['kind' => 'loan', 'owner' => $loan, 'types' => Document::LOAN_TYPES, 'title' => 'All papers of this loan', 'canAdd' => $mayAdd, 'canDelete' => $mayAdd])
</div>
<div class="space-y-4 min-w-0">
<x-section icon="ph-seal-check" title="Loan agreement" subtitle="{{ $signed->isNotEmpty() ? 'The signed one is here' : 'Print it, have it signed, and add the signed one' }}">
    <div class="flex flex-wrap gap-2">
        <button type="button" class="kade-btn kade-btn-primary kade-btn-sm" data-look="pdf" data-look-url="{{ route('loans.agreement', $loan) }}" data-look-name="Agreement {{ $loan->loan_no }}"><i class="ph ph-eye"></i> Preview</button>
        <a class="kade-btn kade-btn-outline kade-btn-sm" href="{{ route('loans.agreement', [$loan, 'download' => 1]) }}"><i class="ph ph-download-simple"></i> Download</a>
        @if($mayAdd && $loan->status !== 'Rejected')<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="addPaper(@js(route('documents.store', ['loan', $loan->id])), @js(Document::AGREEMENT), 'Loan agreement, signed')"><i class="ph ph-upload-simple"></i> Add the signed one</button>@endif
    </div>
    @if($signed->isNotEmpty())<div class="divide-y divide-gray-100 mt-2">@foreach($signed as $document)<x-paper-row :document="$document" :canCheck="$mayAdd" />@endforeach</div>@endif
    @if($loan->papers_note)<p class="text-sm mt-3"><strong>Paid out without all papers:</strong> {{ $loan->papers_note }}</p>@endif
</x-section>
@if($guarantors->isNotEmpty())
<x-section icon="ph-handshake" title="Guarantor statements" subtitle="What each guarantor answers for, for them to sign">
    <div class="divide-y divide-gray-100">@foreach($guarantors as $guarantor)<div class="flex flex-wrap items-center justify-between gap-3 py-2.5"><span class="font-medium text-sm">{{ $guarantor->full_name }}</span><span class="flex gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" data-look="pdf" data-look-url="{{ route('loans.guarantor_statement', [$loan, $guarantor]) }}" data-look-name="Guarantor statement, {{ $guarantor->full_name }}"><i class="ph ph-eye"></i> Preview</button>@if($mayAdd)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="addPaper(@js(route('documents.store', ['loan', $loan->id])), 'Guarantor statement', @js('Statement signed by '.$guarantor->full_name))"><i class="ph ph-upload-simple"></i> Add signed</button>@endif</span></div>@endforeach</div>
</x-section>
@endif
@include('letters._list', ['letters' => $loan->letters, 'templates' => $letterTemplates, 'client' => $loan->client])
<x-extra-forms kind="loan" :record="$loan" />
</div>
</div>
<x-modal id="addPaper" icon="ph-upload-simple" title="Add a paper"><form method="POST" action="" enctype="multipart/form-data" class="space-y-4">@csrf<input type="hidden" name="type">
    <p class="font-semibold" id="addPaperName"></p><x-paper-drop label="Add the paper" required />
    <x-field label="Valid until" name="paper_until" hint="Only for papers with a last day, such as a licence or a passport"><x-form.input type="date" id="paper_until" name="expires_on" min="{{ today()->addDay()->toDateString() }}" /></x-field>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('addPaper')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-upload-simple"></i> Upload</button></div></form></x-modal>
@push('scripts')
<script>
    function addPaper(url, type, name) {
        const form = document.querySelector('#addPaper form');
        form.action = url;
        form.elements.type.value = type;
        document.getElementById('addPaperName').textContent = name;
        openModal('addPaper');
    }
</script>
@endpush
