{{-- Period and place. --}}
<x-period-filter :period="$period" route="reports.branches" :keep="['region', 'branch', 'institution']">
    @if($institutions->isNotEmpty())
        <div class="lg:w-52">
            <label class="form-label" for="institution">Institution</label>
            <x-form.select id="institution" name="institution">
                <option value="">All institutions</option>
                @foreach($institutions as $item)<option value="{{ $item->id }}" @selected(request('institution') == $item->id)>{{ $item->name }}</option>@endforeach
            </x-form.select>
        </div>
    @endif
    @if($regions->isNotEmpty())
        <div class="lg:w-44">
            <label class="form-label" for="region">Region</label>
            <x-form.select id="region" name="region">
                <option value="">All regions</option>
                @foreach($regions as $name)<option value="{{ $name }}" @selected(request('region') === $name)>{{ $name }}</option>@endforeach
            </x-form.select>
        </div>
    @endif
    <div class="lg:w-52">
        <label class="form-label" for="branch">Branch</label>
        <x-form.select id="branch" name="branch">
            <option value="">All branches</option>
            @foreach($branches as $item)<option value="{{ $item->id }}" @selected(request('branch') == $item->id)>{{ $item->name }}</option>@endforeach
        </x-form.select>
    </div>
</x-period-filter>
