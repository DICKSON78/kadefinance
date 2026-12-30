@props(['rows' => null, 'placeholder' => 'Search this list'])
{{-- Search, order and page size above a table. resources/js/lists.js answers every change at once. --}}
@if($rows instanceof \App\Support\ListPage)
@php
    $prefix = $rows->prefix();
    $asked = is_string(request()->query($prefix.'search')) ? request()->query($prefix.'search') : '';
@endphp
@if($rows->total() > 0 || $asked !== '')
<form method="GET" class="list-tools no-print" data-list-tools="{{ $rows->getPageName() }}" role="search">
    @if($rows->searches)<label class="list-search"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input type="search" name="{{ $prefix }}search" value="{{ $asked }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" autocomplete="off" maxlength="100"></label>@endif
    <span class="list-total" data-list-total aria-live="polite">{{ number_format($rows->total()) }} {{ $asked !== '' ? 'found' : 'in all' }}</span>
    @if($rows->sorts)<label class="list-pick"><span>Sort by</span><select name="{{ $prefix }}sort"><option value="">Usual order</option>@foreach($rows->sorts as $value => $label)<option value="{{ $value }}" @selected(request()->query($prefix.'sort') === $value)>{{ $label }}</option>@endforeach</select></label>@endif
    <label class="list-pick"><span>Show</span><select name="per_page">@foreach(\App\Support\Lists::ROWS as $size)<option value="{{ $size }}" @selected($rows->perPage() === $size)>{{ $size }} rows</option>@endforeach</select></label>
</form>
@endif
@endif
