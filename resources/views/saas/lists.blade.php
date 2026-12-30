@extends('layouts.app')

@section('title', 'Shared lists - FedhaDesk')

@section('content')
<x-page-head title="Shared lists" subtitle="What every institution chooses from" />

<div class="grid lg:grid-cols-2 gap-5 items-start">
    @foreach($lists as $kind => $list)
        <section class="card min-w-0">
            <div class="card-header">
                <h2 class="font-semibold">{{ ['sector' => 'Business sectors', 'collateral-type' => 'Kinds of collateral'][$kind] }}</h2>
                <button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('add-{{ $kind }}')"><i class="ph ph-plus"></i> Add</button>
            </div>
            <div class="overflow-x-auto"><table class="kade-table">
                <thead><tr><th data-mark="ph-tag">Name</th><th>Code</th><th></th></tr></thead>
                <tbody>
                    @forelse($list['rows'] as $row)
                        <tr>
                            <td class="font-medium">{{ $row->name }}@if($row->is_active === false) <span class="badge badge-gray ml-1">Off</span>@endif</td>
                            <td>{{ $row->code }}</td>
                            <td><div class="flex justify-end gap-1.5"><x-record-actions :kind="$kind" :record="$row" /></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty icon="ph-list" title="Nothing here yet" /></td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <x-modal id="add-{{ $kind }}" icon="ph-plus" title="Add {{ $list['rule']['name'] }}">
            <form method="POST" action="{{ route('saas.lists.store', $kind) }}" class="space-y-4">
                @csrf
                @include('records._fields', ['fields' => $list['fields'], 'record' => new $list['rule']['model'], 'prefix' => $kind.'-'])
                <div class="flex justify-end gap-3">
                    <button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('add-{{ $kind }}')">Cancel</button>
                    <button type="submit" class="kade-btn kade-btn-primary">Add</button>
                </div>
            </form>
        </x-modal>
    @endforeach
</div>
@endsection
