@extends('layouts.app')
@section('title', 'Who sees what - FedhaDesk')
@section('content')
<x-page-head title="Who Sees What" subtitle="Choose which apps each role or person opens, and who installs them"><x-slot:actions><a href="{{ route('users.roles') }}" class="kade-btn kade-btn-outline"><i class="ph ph-key"></i> Roles</a>@can('apps.manage')<a href="{{ route('app.store.index') }}" class="kade-btn kade-btn-outline"><i class="ph ph-storefront"></i> App Store</a>@endcan</x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['roles' => ['By role', 'ph-identification-badge'], 'people' => ['By person', 'ph-user'], 'install' => ['Who installs apps', 'ph-storefront']] as $key => [$name, $icon])<a href="{{ route('users.access', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}" @if($show === $key) aria-current="page" @endif><i class="ph {{ $icon }}"></i> {{ $name }}</a>@endforeach</div>

@if($show === 'roles')
<form method="POST" action="{{ route('users.access.save') }}" class="card">@csrf
    @foreach(array_keys($apps) as $key)<input type="hidden" name="apps[]" value="{{ $key }}">@endforeach @foreach($roles as $row)@unless($row['isFixed'])<input type="hidden" name="roles[]" value="{{ $row['role']->id }}">@endunless @endforeach
    <div class="access-top"><div><h2 class="font-semibold">Apps of each role</h2><p class="text-sm text-gray-600">When an app is off, its icon goes and its pages do not open, not even from a link.</p></div><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Save</button></div>
    <div class="access-scroll"><table class="access-table"><thead><tr><th>App</th>@foreach($roles as $row)<th><b>{{ $row['role']->name }}</b><small>{{ $row['role']->users_count }} {{ Str::plural('person', $row['role']->users_count) }}</small></th>@endforeach</tr></thead>
        <tbody>@foreach($apps as $key => $app)<tr><th><div><span class="app-mark app-mark-sm" style="--c:{{ $app['color'] }}"><i class="ph-fill {{ $app['icon'] }}"></i></span><span><b>{{ $app['name'] }}</b><small>{{ $app['tagline'] }}</small></span></div></th>
            @foreach($roles as $row)@php $cell = $row['cells'][$key]; $says = $row['role']->name.': '.$app['name']; @endphp<td>@if($row['isFixed'])<i class="ph-fill {{ $cell['sees'] ? 'ph-lock-simple' : 'ph-minus' }} access-fixed" title="{{ $cell['sees'] ? 'Always' : 'Not for this role' }}"><span class="sr-only">{{ $cell['sees'] ? 'Always' : 'Not for this role' }}</span></i>
                @elseif(! $cell['can'])<span class="text-gray-500" title="You do not have it yourself">–</span>
                @else<label class="toggle" title="{{ $says }}"><input type="checkbox" name="sees[{{ $row['role']->id }}][{{ $key }}]" value="1" @checked($cell['sees']) aria-label="{{ $says }}"><i></i></label>@if($cell['gives'])<small class="access-gives" title="Turning it on also gives this: {{ $cell['gives'] }}">{{ $cell['gives'] }}</small>@elseif($cell['sees'] !== $cell['usual'])<small class="access-gives">Your choice</small>@endif @endif</td>@endforeach</tr>@endforeach</tbody></table></div>
    <p class="access-note"><i class="ph ph-info"></i><span>A director and an auditor always see everything of theirs. Small words under a switch say what turning it on lets that role do; for finer choices make an own role under <a href="{{ route('users.roles') }}">Roles</a>.</span></p></form>
@endif

@if($show === 'install')
<form method="POST" action="{{ route('users.access.save') }}" class="card mb-4">@csrf<input type="hidden" name="apps[]" value="store">@foreach($roles as $row)@unless($row['isFixed'])<input type="hidden" name="roles[]" value="{{ $row['role']->id }}">@endunless @endforeach
    <div class="access-top"><div><h2 class="font-semibold">Roles that install and remove apps</h2><p class="text-sm text-gray-600">An app that is removed goes for everybody; its data is kept. Only apps of your plan can be installed.</p></div><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Save</button></div>
    <div class="access-roles">@foreach($roles as $row)@php $cell = $row['cells']['store']; @endphp<label class="access-role {{ $row['isFixed'] ? 'is-fixed' : '' }}"><span><b>{{ $row['role']->name }}</b><small>{{ $row['role']->users_count }} {{ Str::plural('person', $row['role']->users_count) }}{{ $row['isFixed'] ? ($cell['sees'] ? ', always' : ', never') : '' }}</small></span>
        @if($row['isFixed'])<i class="ph-fill {{ $cell['sees'] ? 'ph-lock-simple' : 'ph-minus' }} access-fixed"></i>@elseif($cell['can'])<span class="toggle"><input type="checkbox" name="sees[{{ $row['role']->id }}][store]" value="1" @checked($cell['sees']) aria-label="{{ $row['role']->name }} installs apps"><i></i></span>@else<span class="text-gray-500">–</span>@endif</label>@endforeach</div></form>
@endif

@if($people)
<section class="card"><x-list-tools :rows="$people" placeholder="Name, email or phone" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="person">{{ $show === 'install' ? 'May install apps now' : 'Person' }}</th><th>Role</th>@if($show === 'people')<th>Apps they see</th><th>Installs apps</th>@endif<th>Chosen for them</th><th></th></tr></thead><tbody>
    @forelse($people as $one)@php $fixed = \App\Support\AppAccess::isFixed($one); $many = $own[$one->id] ?? 0; @endphp<tr><td><x-person :of="$one" :sub="$one->branch?->name ?? $one->email" /></td><td>{{ $one->roles->pluck('name')->implode(', ') ?: $one->account_type }}</td>
        @if($show === 'people')<td><span class="access-apps">@foreach($sees($one) as $app)<span class="app-mark" style="--c:{{ $app['color'] }}" title="{{ $app['name'] }}"><i class="ph-fill {{ $app['icon'] }}"></i><span class="sr-only">{{ $app['name'] }}</span></span>@endforeach</span></td><td>@if($one->can('apps.manage'))<span class="badge badge-green">Yes</span>@else<span class="badge badge-gray">No</span>@endif</td>@endif
        <td>{{ $fixed ? 'Always everything' : ($many ? $many.' own '.Str::plural('choice', $many) : 'As the role') }}</td><td class="text-right">@if($fixed || $one->is(auth()->user()))<i class="ph-fill ph-lock-simple text-gray-500" title="Not changed here"></i>@else<a href="{{ route('users.access.person', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs"><i class="ph ph-sliders-horizontal"></i> Choose</a>@endif</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-users" title="Nobody found" subtitle="Try another name." /></td></tr>@endforelse</tbody></table></div>@if($people->hasPages())<div class="px-5 py-4">{{ $people->links() }}</div>@endif</section>
@endif
@endsection
