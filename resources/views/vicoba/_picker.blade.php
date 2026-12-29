{{-- Which group the page is about. Hidden when there is only one. --}}
@if($groups->count() > 1)
    <form method="GET" class="flex items-center gap-2 no-print">
        @foreach(request()->except(['group', 'page']) as $key => $value)@if(is_string($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
        <x-form.select name="group" aria-label="Group" onchange="this.form.submit()">
            @unless($one ?? false)<option value="">All groups</option>@endunless
            @foreach($groups as $item)<option value="{{ $item->id }}" @selected(($one ?? false) ? $group?->id === $item->id : $chosen?->id === $item->id)>{{ $item->name }}</option>@endforeach
        </x-form.select>
    </form>
@endif
