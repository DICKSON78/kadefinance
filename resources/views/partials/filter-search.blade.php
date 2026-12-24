@props(['action', 'placeholder' => 'Search...', 'inputs' => null])

<div class="filter-bar">
    <form method="GET" action="{{ $action }}" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}"/>
        </div>
        {{ $inputs ?? '' }}
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="ph ph-magnifying-glass"></i> Search
        </button>
        @if(request('search'))
            <a href="{{ $action }}" class="kade-btn kade-btn-outline">Clear</a>
        @endif
    </form>
</div>