@extends('layouts.app')
@section('title', 'Mail - FedhaDesk')
@section('content')
@php
    use App\Services\Mailbox;
    $folders = Mailbox::FOLDERS; $labels = Mailbox::LABELS;
    $link = fn (string $key) => route('campaigns.mailings', ['folder' => $key]);
    $mine = $own->mapWithKeys(fn ($one) => ['label-'.$one->id => $one]);
    $title = $folders[$folder][0] ?? $labels[$folder][0] ?? $mine[$folder]->name;
    if (! $receives) { unset($folders['inbox'], $folders['archive']); }
    $when = fn ($at) => $at === null ? '' : ($at->isToday() ? $at->format('H:i') : ($at->year === today()->year ? $at->format('d M') : $at->format('d/m/Y')));
    $named = fn (array $values) => collect($values)->filter()->map(fn ($one) => ['value' => $one, 'name' => str_starts_with((string) $one, 'client:') ? (\App\Models\Client::find((int) substr($one, 7))?->full_name ?? $one) : $one])->values()->all();
    $start = match (true) {
        $errors->any() && $again !== null => $again->forWindow(),
        $errors->any() && old('channel') !== null => ['to' => $named(old('to', [])), 'cc' => $named(old('cc', [])), 'bcc' => $named(old('bcc', [])), 'subject' => (string) old('subject'), 'body' => (string) old('body'), 'html' => old('html') ? \App\Support\SafeHtml::clean(old('html'), true) : null, 'channel' => old('channel')],
        $to !== null => ['to' => [['value' => 'client:'.$to->id, 'name' => $to->full_name]]],
        default => null,
    };
    $quiet = ! $leaves && ! $smsLeaves ? 'Emails and SMS do' : (! $leaves ? 'Emails do' : (! $smsLeaves ? 'SMS do' : null));
    $config = [
        'at' => $open?->id, 'isReading' => (bool) ($open || $mailing), 'folder' => $folder, 'counts' => $counts, 'receives' => $receives, 'start' => $start, 'token' => csrf_token(), 'signature' => auth()->user()->mail_signature, 'labels' => $own->map->only(['id', 'name', 'colour'])->values(), 'notice' => $quiet ? md5($quiet) : null,
        'urls' => collect(['people', 'upload', 'papers', 'meeting', 'signature', 'mark', 'draft', 'fetch', 'counts'])->mapWithKeys(fn ($one) => [$one => route('campaigns.mailings.'.$one)])->all() + ['take' => route('campaigns.mailings.papers.take'), 'message' => route('campaigns.mailings.message', 0), 'discard' => route('campaigns.mailings.discard', 0), 'hold' => route('campaigns.mailings.hold', 0)],
    ];
@endphp
<div class="mail" x-data="mailbox(@js($config))" :class="{ 'is-reading': reading, 'has-notice': noticed }">
    @if($quiet)<div class="mail-notice" x-show="noticed" x-cloak role="status"><i class="ph ph-warning-circle"></i><p><strong>{{ $quiet }} not leave this system yet.</strong> They are only written down here, until an account is set up.</p>@can('settings.manage')<a href="{{ route('settings.index') }}#{{ $leaves ? 'sms' : 'email' }}">{{ $leaves || Gate::allows('platform.manage') ? 'Settings' : 'Ask support to connect it' }}</a>@endcan<button type="button" aria-label="Hide this" title="Hide this" @click="hush()"><i class="ph ph-x"></i></button></div>@endif
    <nav class="mail-folders" aria-label="Folders">
        <button type="button" class="mail-compose-btn" @click="compose({})"><i class="ph ph-pencil-simple"></i> Compose</button>
        <div class="mail-folder-list">
            @foreach($folders as $key => [$name, $icon])<a href="{{ $link($key) }}" class="mail-folder {{ $folder === $key ? 'is-on' : '' }}" @if($folder === $key) aria-current="page" @endif><i class="{{ $folder === $key ? 'ph-fill' : 'ph' }} {{ $icon }}"></i><span>{{ $name }}</span>@isset($counts[$key])<b x-show="counts.{{ $key }}" x-text="counts.{{ $key }}">{{ $counts[$key] ?: '' }}</b>@endisset</a>@endforeach
            <p class="mail-heading">Labels <button type="button" aria-label="New label" title="New label" onclick="openModal('newLabel')"><i class="ph ph-plus"></i></button></p>
            @foreach($mine as $key => $one)<a href="{{ $link($key) }}" class="mail-folder {{ $folder === $key ? 'is-on' : '' }}"><i class="ph-fill ph-tag-simple" style="color:{{ $one->colour }}"></i><span>{{ $one->name }}</span></a>@endforeach
            @foreach($labels as $key => [$name, $colour])<a href="{{ $link($key) }}" class="mail-folder {{ $folder === $key ? 'is-on' : '' }}"><i class="ph-fill ph-tag-simple" style="color:{{ $colour }}"></i><span>{{ $name }}</span></a>@endforeach
        </div>
        <p class="mail-state" title="{{ $account?->problem }}"><i class="ph-fill ph-circle" style="color:{{ $account?->problem ? '#B3261E' : ($leaves ? '#3F7C79' : '#D08A1D') }}"></i> <span class="truncate">{{ $account?->problem ? 'Mail is not coming in' : ($leaves ? $from : 'Email is not connected') }}</span></p>
    </nav>

    <section class="mail-list" aria-label="{{ $title }}">
        <header class="mail-list-head">
            @php $clearUrl = fn (string $key) => route('campaigns.mailings', array_filter(['folder' => $folder, 'q' => $search] + \Illuminate\Support\Arr::except($filter, $key))); $isIn = in_array($folder, ['inbox', 'archive'], true); @endphp
            <form data-manual method="GET" action="{{ route('campaigns.mailings') }}" class="mail-search" role="search" x-data="{ panel: false }" @submit="$el.querySelectorAll('input').forEach(one => one.disabled = one.name !== 'folder' && ! (one.type === 'checkbox' ? one.checked : one.value))" @click.outside="panel = false" @keydown.escape.stop="panel = false"><input type="hidden" name="folder" value="{{ $folder }}"><i class="ph ph-magnifying-glass"></i><input type="search" name="q" value="{{ $search }}" placeholder="Search in {{ Str::lower($title) }}" aria-label="Search mail">@if($search)<a href="{{ $link($folder) }}" aria-label="Clear"><i class="ph ph-x"></i></a>@endif
                @if($messages)<button type="button" class="mail-filter-btn {{ $filter ? 'is-on' : '' }}" title="Search by more" aria-label="Search by more" :aria-expanded="panel" @click="panel = ! panel"><i class="ph ph-sliders-horizontal"></i></button>
                <div class="mail-filter" x-show="panel" x-cloak>
                    @if($isIn)<label>From<input type="text" name="from" value="{{ $filter['from'] ?? '' }}" class="kade-input" placeholder="Name or address"></label>@endif
                    <label>To<input type="text" name="to" value="{{ $filter['to'] ?? '' }}" class="kade-input" placeholder="Name or address"></label>
                    <label>Subject<input type="text" name="subject" value="{{ $filter['subject'] ?? '' }}" class="kade-input"></label>
                    <label>Has the words<input type="text" name="words" value="{{ $filter['words'] ?? '' }}" class="kade-input"></label>
                    <label>Does not have<input type="text" name="without" value="{{ $filter['without'] ?? '' }}" class="kade-input"></label>
                    <div><label>From day<input type="date" name="since" value="{{ $filter['since'] ?? '' }}" class="kade-input"></label><label>To day<input type="date" name="until" value="{{ $filter['until'] ?? '' }}" class="kade-input"></label></div>
                    <p><span><input type="checkbox" id="mail_files" name="files" value="1" class="rounded" @checked($filter['files'] ?? false)> <label for="mail_files">With files</label></span>@if($isIn)<span><input type="checkbox" id="mail_unread" name="unread" value="1" class="rounded" @checked($filter['unread'] ?? false)> <label for="mail_unread">Not read</label></span>@endif</p>
                    <footer><a href="{{ $link($folder) }}" class="kade-btn kade-btn-outline kade-btn-sm">Clear</a><button type="submit" class="kade-btn kade-btn-primary kade-btn-sm">Search</button></footer>
                </div>@endif</form>
            @if($filter)<div class="mail-filters">@foreach($filter as $key => $value)<a href="{{ $clearUrl($key) }}" title="Take this out">{{ ['from' => 'From', 'to' => 'To', 'subject' => 'Subject', 'words' => 'Has', 'without' => 'Without', 'since' => 'Since', 'until' => 'Until', 'files' => 'With files', 'unread' => 'Not read'][$key] }}@unless(in_array($key, ['files', 'unread'], true)): {{ in_array($key, ['since', 'until'], true) ? \Carbon\Carbon::parse($value)->format('d M Y') : $value }}@endunless <i class="ph ph-x"></i></a>@endforeach</div>
            @elseif($messages)<div class="mail-filters is-quick">@if($isIn)<a href="{{ route('campaigns.mailings', ['folder' => $folder, 'unread' => 1]) }}">Not read</a>@endif<a href="{{ route('campaigns.mailings', ['folder' => $folder, 'files' => 1]) }}">With files</a><a href="{{ route('campaigns.mailings', ['folder' => $folder, 'since' => today()->subDays(6)->toDateString()]) }}">Last 7 days</a><a href="{{ route('campaigns.mailings', ['folder' => $folder, 'since' => today()->startOfMonth()->toDateString()]) }}">This month</a></div>@endif
            <div class="flex items-center justify-between gap-2 px-1 text-sm"><h1 class="font-semibold">{{ $title }}</h1>
                @if(isset($mine[$folder]))<form method="POST" action="{{ route('campaigns.mailings.labels.drop', $mine[$folder]) }}" data-confirm="Remove the label {{ $title }}? Its messages stay." class="ml-auto">@csrf @method('DELETE')<button type="submit" class="mail-page" title="Remove this label" aria-label="Remove this label"><i class="ph ph-trash"></i></button></form>@endif
                @if($folder === 'inbox')<button type="button" class="mail-page ml-auto" title="Look for new mail" aria-label="Look for new mail" @click="refresh()"><i class="ph ph-arrow-clockwise" :class="fetching && 'animate-spin'"></i></button>@endif
                @if($folder === 'scheduled')<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('newMailing')"><i class="ph ph-plus"></i> Schedule</button>
                @elseif($messages && $messages->total())<span class="flex items-center gap-1 text-gray-600 tabular-nums">{{ $messages->firstItem() }}–{{ $messages->lastItem() }} of {{ number_format($messages->total()) }}
                    @if($messages->hasPages())<a class="mail-page {{ $messages->onFirstPage() ? 'is-off' : '' }}" @if(! $messages->onFirstPage()) href="{{ $messages->previousPageUrl() }}" @endif aria-label="Newer"><i class="ph ph-caret-left"></i></a><a class="mail-page {{ $messages->hasMorePages() ? '' : 'is-off' }}" @if($messages->hasMorePages()) href="{{ $messages->nextPageUrl() }}" @endif aria-label="Older"><i class="ph ph-caret-right"></i></a>@endif</span>@endif</div>
            <div class="mail-many" x-show="chosen.length" x-cloak><span x-text="`${chosen.length} chosen`"></span>@if(in_array($folder, ['inbox', 'archive'], true))<button type="button" title="Mark as read" aria-label="Mark as read" @click="mark(chosen, 'read')"><i class="ph ph-envelope-open"></i></button><button type="button" title="Mark as unread" aria-label="Mark as unread" @click="mark(chosen, 'unread')"><i class="ph ph-envelope-simple"></i></button><button type="button" title="{{ $folder === 'inbox' ? 'Archive' : 'Back to the inbox' }}" aria-label="{{ $folder === 'inbox' ? 'Archive' : 'Back to the inbox' }}" @click="mark(chosen, '{{ $folder === 'inbox' ? 'archive' : 'back' }}')"><i class="ph {{ $folder === 'inbox' ? 'ph-archive' : 'ph-tray' }}"></i></button>@endif
                @if($own->isNotEmpty())<select class="kade-input !w-auto !py-1 text-sm" aria-label="Label" @change="$el.value && mark(chosen, 'label', $el.value === '0' ? null : Number($el.value))"><option value="">Label</option>@foreach($own as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach<option value="0">No label</option></select>@endif<button type="button" class="ml-auto" title="Choose none" aria-label="Choose none" @click="chosen = []"><i class="ph ph-x"></i></button></div>
        </header>
        <div class="mail-rows" x-ref="rows">
            @if($messages)
                @forelse($messages as $message)
                    @php $address = Mailbox::other($message); $person = $people[Mailbox::key($address)] ?? null; $isIn = $message->isIncoming(); $isSms = $message->channel === 'sms'; $isNew = $isIn && $message->read_at === null;
                        [$label, $colour] = $message->label ? [$message->label->name, $message->label->colour] : ($isIn ? [null, null] : $labels[Mailbox::labelOf($message)]); $name = $person?->full_name ?? (($isIn ? $message->from_name : null) ?: $address); $more = count($message->people['to'] ?? []) - 1; @endphp
                    <div class="mail-row {{ $isNew ? 'is-new' : '' }}" data-row="{{ $message->id }}" :class="open === {{ $message->id }} && 'is-on'"><a href="{{ request()->fullUrlWithQuery(['m' => $message->id]) }}" class="mail-row-link" @click.prevent="read({{ $message->id }}, $el.href)" aria-label="{{ $name }}, {{ $isSms ? 'SMS' : $message->subject }}"></a>
                        <input type="checkbox" class="mail-choose" value="{{ $message->id }}" x-model.number="chosen" aria-label="Choose this message">
                        <div class="min-w-0"><div class="flex items-baseline justify-between gap-2"><span class="mail-row-name truncate">@if(! $isIn && $message->status !== 'Sent')<i class="ph-fill ph-warning-circle text-red-700" title="Not delivered"></i> @endif{{ $name }}@if(! $isIn && $more > 0) <span class="text-gray-600 font-normal">and {{ $more }} more</span>@endif</span><time class="text-xs text-gray-600 shrink-0">@if($message->files)<i class="ph ph-paperclip" title="With files"></i> @endif{{ $when($message->sent_at) }}</time></div>
                        <p class="mail-row-subject truncate text-sm">{{ $isSms ? 'SMS' : ($message->subject ?: 'No subject') }}</p>
                        <div class="flex items-center gap-2 mt-0.5"><p class="truncate text-sm text-gray-600 flex-1 min-w-0">{{ Str::limit(preg_replace('/\s+/', ' ', (string) $message->content), 90) }}</p>@if($label && ! isset($labels[$folder]) && ! isset($mine[$folder]))<span class="mail-label" style="--c:{{ $colour }}">{{ $message->label ? Str::limit($label, 14) : (Str::before($label, ' ') === 'Written' ? 'By hand' : Str::before($label, ' ')) }}</span>@endif
                            <button type="button" class="mail-star" x-data="{ on: @js($stars->has($message->id)) }" :class="on && 'is-on'" @click="on = await star({{ $message->id }})" :aria-pressed="on" aria-label="Star"><i :class="on ? 'ph-fill ph-star' : 'ph ph-star'"></i></button></div></div></div>
                @empty<x-empty :icon="$folders[$folder][1] ?? 'ph-tag-simple'" title="{{ $search || $filter ? 'Nothing found' : 'Nothing here' }}" subtitle="{{ $search || $filter ? 'Try other words, or take a filter out.' : ($folder === 'failed' ? 'Everything was delivered.' : ($folder === 'inbox' ? 'What people write to you shows here.' : 'What the institution sends shows here.')) }}" />@endforelse
            @elseif($folder === 'drafts')
                @forelse($drafts as $draft)<div class="mail-row"><button type="button" class="mail-row-link" aria-label="Go on writing" @click="compose(@js($draft->forWindow()))"></button>
                    <div class="flex items-baseline justify-between gap-2"><span class="truncate font-medium"><span class="text-red-700">Draft</span> {{ collect($draft->recipients)->pluck('name')->implode(', ') }}</span><time class="text-xs text-gray-600 shrink-0">{{ $when($draft->updated_at) }}</time></div><p class="truncate text-sm">@if($draft->attached->isNotEmpty())<i class="ph ph-paperclip"></i> @endif{{ $draft->channel === 'sms' ? 'SMS' : ($draft->subject ?: 'No subject') }}</p>
                    <div class="flex items-center gap-2 mt-0.5"><p class="truncate text-sm text-gray-600 flex-1 min-w-0">{{ Str::limit((string) $draft->body, 90) }}</p><form method="POST" action="{{ route('campaigns.mailings.discard', $draft) }}" class="relative z-10">@csrf @method('DELETE')<button type="submit" class="mail-star" aria-label="Throw away"><i class="ph ph-trash"></i></button></form></div></div>
                @empty<x-empty icon="ph-file" title="No drafts" subtitle="What you begin to write is kept here." />@endforelse
            @else
                @foreach($later as $draft)<div class="mail-row"><button type="button" class="mail-row-link" aria-label="Change it" @click="hold({{ $draft->id }})"></button>
                    <div class="flex items-baseline justify-between gap-2"><span class="truncate font-medium">{{ collect($draft->recipients)->pluck('name')->implode(', ') }}</span><time class="text-xs shrink-0 font-medium text-[#8A5A0B]">{{ $draft->send_at->format('d M, H:i') }}</time></div><p class="truncate text-sm">{{ $draft->channel === 'sms' ? 'SMS' : ($draft->subject ?: 'No subject') }}</p>
                    <div class="flex items-center gap-2 mt-0.5"><p class="truncate text-sm text-gray-600 flex-1 min-w-0">{{ Str::limit((string) $draft->body, 90) }}</p><span class="mail-label" style="--c:#8FC1E3">Send later</span></div></div>@endforeach
                @forelse($mailings as $one)<div class="mail-row {{ $mailing?->id === $one->id ? 'is-on' : '' }}"><a href="{{ route('campaigns.mailings', ['folder' => 'scheduled', 'm' => $one->id]) }}" class="mail-row-link" aria-label="{{ $one->name }}"></a><div class="flex items-baseline justify-between gap-2"><span class="truncate font-medium">{{ $one->name }}</span><time class="text-xs text-gray-600 shrink-0">{{ $one->is_active ? $one->next_on->format('d M') : 'Off' }}</time></div><p class="truncate text-sm">{{ $one->subject }}</p><div class="flex items-center gap-2 mt-0.5"><p class="truncate text-sm text-gray-600 flex-1 min-w-0">{{ \App\Models\Mailing::REPEATS[$one->repeats] }}</p>@if($one->last_problem)<i class="ph-fill ph-warning-circle text-red-700" title="{{ $one->last_problem }}"></i>@endif<span class="mail-label" style="--c:#6E72A8">{{ $one->kind === 'report' ? 'Report' : 'Statements' }}</span></div></div>
                @empty @if($later->isEmpty())<x-empty icon="ph-clock" title="Nothing goes out by itself" subtitle="Schedule monthly statements to clients, or a weekly report to the board." />@endif @endforelse
            @endif
        </div>
    </section>

    <article class="mail-pane" x-ref="pane" aria-live="polite">
        @if($mailing)@include('campaigns._scheduled')
        @elseif($open)@include('campaigns._message', ['message' => $open, 'person' => $people[Mailbox::key(Mailbox::other($open))] ?? null])
        @else<div class="mail-nothing"><i class="ph ph-envelope-open"></i><p class="font-medium text-gray-900">{{ $folder === 'drafts' ? 'Choose a draft to go on writing' : 'Choose a message to read it' }}</p>@unless($receives)<p>Answers of clients go to {{ $from }}. They show here once your incoming mail is connected.</p>@endunless</div>@endif
    </article>

    @include('campaigns._compose')

    <template x-teleport="body"><div class="mail-look" x-show="looking" x-cloak role="dialog" aria-label="File" @keydown.escape.window="looking && ($event.stopImmediatePropagation(), looking = null)" @keydown.arrow-right.window="looking && step(1)" @keydown.arrow-left.window="looking && step(-1)">
        <template x-if="looking"><div class="contents">
            <header><i class="ph" :class="file.icon"></i><span class="truncate" x-text="file.name"></span><small x-text="file.weight"></small><a :href="`${file.url}?download=1`" title="Download" aria-label="Download"><i class="ph ph-download-simple"></i></a><button type="button" title="Close" aria-label="Close" @click="looking = null"><i class="ph ph-x"></i></button></header>
            <div class="mail-look-body" @click.self="looking = null">
                <button type="button" class="mail-look-step" aria-label="File before" x-show="looking.length > 1" @click="step(-1)"><i class="ph ph-caret-left"></i></button>
                <template x-if="file.look === 'picture'"><img :src="file.url" :alt="file.name"></template>
                <template x-if="file.look === 'pdf' || file.look === 'page'"><iframe :src="file.url" :title="file.name"></iframe></template>
                <template x-if="file.look === 'none'"><div class="mail-look-none"><i class="ph" :class="file.icon"></i><p>This kind of file cannot be shown here.</p><a :href="`${file.url}?download=1`" class="kade-btn kade-btn-primary"><i class="ph ph-download-simple"></i> Download</a></div></template>
                <button type="button" class="mail-look-step" aria-label="Next file" x-show="looking.length > 1" @click="step(1)"><i class="ph ph-caret-right"></i></button>
            </div></div></template>
    </div></template>

    <x-modal id="newMeeting" icon="ph-calendar-plus" title="Set a time to meet" subtitle="Goes along as an invitation for their calendar"><form class="space-y-4" @submit.prevent="meet($el)">
        <x-field label="About" name="meet_title" required><x-form.input id="meet_title" name="title" maxlength="120" required /></x-field>
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="Day and time" name="meet_at" required><x-form.input type="datetime-local" id="meet_at" name="starts_at" min="{{ now()->format('Y-m-d\TH:i') }}" required /></x-field><x-field label="How long" name="meet_for"><x-form.select id="meet_for" name="minutes">@foreach([15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes', 60 => 'One hour', 90 => 'An hour and a half', 120 => 'Two hours'] as $minutes => $word)<option value="{{ $minutes }}" @selected($minutes === 30)>{{ $word }}</option>@endforeach</x-form.select></x-field></div>
        <x-field label="Where" name="meet_place"><x-form.input id="meet_place" name="place" maxlength="160" placeholder="The office, or a link" /></x-field>
        @include('insurer._buttons', ['modal' => 'newMeeting', 'label' => 'Put it in'])</form></x-modal>
    <x-modal id="mySignature" icon="ph-signature" title="Your signature" subtitle="Put under every new email you write"><div class="space-y-4"><div class="kade-input mail-signature" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Signature" x-ref="signature"></div><div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('mySignature')">Cancel</button><button type="button" class="kade-btn kade-btn-primary" @click="sign()">Save</button></div></div></x-modal>
</div>
<x-modal id="newLabel" icon="ph-tag-simple" title="New label"><form method="POST" action="{{ route('campaigns.mailings.labels') }}" class="space-y-4">@csrf
    <x-field label="Name" name="label_name" required :error="$errors->first('name')"><x-form.input id="label_name" name="name" maxlength="40" required /></x-field>
    <fieldset><legend class="form-label">Colour</legend><div class="mail-tints">@foreach(\App\Models\MailLabel::COLOURS as $at => $colour)<label style="background:{{ $colour }}"><input type="radio" name="colour" value="{{ $colour }}" @checked($at === 0) aria-label="{{ $colour }}"></label>@endforeach</div></fieldset>
    @include('insurer._buttons', ['modal' => 'newLabel', 'label' => 'Add'])</form></x-modal>
<x-modal id="newMailing" icon="ph-clock" title="Schedule" subtitle="It leaves at 07:30 on its day" size="lg"><form method="POST" action="{{ route('campaigns.mailings.store') }}" class="space-y-4">@csrf @include('campaigns._mailing_fields', ['mailing' => null]) @include('insurer._buttons', ['modal' => 'newMailing', 'label' => 'Save'])</form></x-modal>
@endsection
