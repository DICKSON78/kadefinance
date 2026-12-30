@extends('layouts.app')
@section('title', 'Reminders - FedhaDesk')
@section('content')
<x-page-head title="Reminders for late loans" subtitle="Sent by themselves at 09:00, as long as the loan is late"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newRule')"><i class="ph ph-plus"></i> Add reminder</button></x-slot:actions></x-page-head>
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-bell-ringing">Name</th><th>When late</th><th>How often</th><th>By</th><th>Product</th><th>Message</th><th></th></tr></thead><tbody>
    @forelse($rules as $rule)<tr><td class="font-medium">{{ $rule->name }}@unless($rule->is_active)<span class="badge badge-gray ml-2">Off</span>@endunless</td><td class="whitespace-nowrap">{{ $rule->from_days }} to {{ $rule->to_days }} days</td><td class="whitespace-nowrap">Every {{ $rule->every_days }} days</td><td>{{ \App\Models\DunningRule::CHANNELS[$rule->channel] }}</td><td>{{ $rule->product?->name ?? 'All' }}</td><td class="min-w-64">{{ Str::limit($rule->message, 110) }}</td>
        <td><div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('rule{{ $rule->id }}')">Edit</button><form method="POST" action="{{ route('loans.dunning.destroy', $rule) }}" data-confirm="Remove this reminder?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form></div></td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-megaphone" title="No reminders" subtitle="Late borrowers get no message until you add one." /></td></tr>@endforelse
</tbody></table></div></section>
<x-modal id="newRule" icon="ph-megaphone" title="Add reminder"><form method="POST" action="{{ route('loans.dunning.store') }}" class="space-y-4">@csrf @include('loans._dunning_fields', ['rule' => null]) @include('insurer._buttons', ['modal' => 'newRule', 'label' => 'Save'])</form></x-modal>
@foreach($rules as $rule)<x-modal id="rule{{ $rule->id }}" icon="ph-megaphone" title="{{ $rule->name }}"><form method="POST" action="{{ route('loans.dunning.update', $rule) }}" class="space-y-4">@csrf @method('PUT') @include('loans._dunning_fields')
    <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($rule->is_active)> In use</label>@include('insurer._buttons', ['modal' => 'rule'.$rule->id, 'label' => 'Save'])</form></x-modal>@endforeach
@endsection
