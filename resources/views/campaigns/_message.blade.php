{{-- One message, as it was sent or as it came. --}}
@php
    use App\Services\Mailbox;
    $isSms = $message->channel === 'sms'; $isIn = $message->isIncoming(); $isSent = $isIn || $message->status === 'Sent';
    [$label, $colour] = $message->label ? [$message->label->name, $message->label->colour] : ($isIn ? [null, null] : Mailbox::LABELS[Mailbox::labelOf($message)]);
    $address = Mailbox::other($message);
    $name = $person?->full_name ?? (($isIn ? $message->from_name : null) ?: ($address ?: 'Unknown'));
    $files = $message->attached->where('is_inline', false)->values();
    $loose = $files->isEmpty() ? ($message->files ?? []) : [];
    $told = $message->people ?? [];
    $isMany = $isIn && count([...($told['to'] ?? []), ...($told['cc'] ?? [])]) > 1;
    $hidesPictures = $message->html !== null && preg_match('/<img[^>]+src\s*=\s*["\']?https?:/i', $message->html);
    $others = $isSms ? collect() : $message->conversation();
    $page = route('campaigns.mailings.body', $message, false);
@endphp
<div class="mail-tools"><button type="button" class="kade-icon-btn lg:hidden" aria-label="Back to the list" @click="reading = false"><i class="ph ph-arrow-left"></i></button>
    <button type="button" class="kade-icon-btn" title="{{ $isIn ? 'Reply' : 'Write to them again' }}" aria-label="{{ $isIn ? 'Reply' : 'Write to them again' }}" @click="answer({{ $message->id }}, 'reply')"><i class="ph ph-arrow-bend-up-left"></i></button>
    @if($isMany)<button type="button" class="kade-icon-btn" title="Reply to all" aria-label="Reply to all" @click="answer({{ $message->id }}, 'all')"><i class="ph ph-arrow-bend-double-up-left"></i></button>@endif
    <button type="button" class="kade-icon-btn" title="Forward" aria-label="Forward" @click="answer({{ $message->id }}, 'forward')"><i class="ph ph-arrow-bend-up-right"></i></button>
    @if($isIn)<span class="mail-split"></span>
        <button type="button" class="kade-icon-btn" title="{{ $message->archived_at ? 'Back to the inbox' : 'Archive' }}" aria-label="{{ $message->archived_at ? 'Back to the inbox' : 'Archive' }}" @click="mark([{{ $message->id }}], '{{ $message->archived_at ? 'back' : 'archive' }}')"><i class="ph {{ $message->archived_at ? 'ph-tray' : 'ph-archive' }}"></i></button>
        <button type="button" class="kade-icon-btn" title="Mark as unread" aria-label="Mark as unread" @click="mark([{{ $message->id }}], 'unread')"><i class="ph ph-envelope-simple"></i></button>@endif
    <div class="relative" x-data="{ on: false }" @click.outside="on = false"><button type="button" class="kade-icon-btn" title="Label" aria-label="Label" @click="on = ! on"><i class="ph ph-tag-simple"></i></button>
        <div class="mail-menu !bottom-auto top-full mt-1" x-show="on" x-cloak>@foreach($own as $one)<button type="button" @click="mark([{{ $message->id }}], 'label', {{ $one->id }}); on = false"><i class="ph-fill ph-tag-simple" style="color:{{ $one->colour }}"></i> {{ $one->name }}</button>@endforeach @if($message->mail_label_id)<button type="button" @click="mark([{{ $message->id }}], 'label', null); on = false"><i class="ph ph-x"></i> No label</button>@endif<button type="button" onclick="openModal('newLabel')"><i class="ph ph-plus"></i> New label</button></div></div>
    @unless($isSms)<button type="button" class="kade-icon-btn" title="Print" aria-label="Print" @click="print(@js($page.'?print=1'))"><i class="ph ph-printer"></i></button>@endunless
    @if($person)@can('crm.use')<a class="kade-icon-btn" title="Story of the client" aria-label="Story of the client" href="{{ route('crm.timeline', $person) }}"><i class="ph ph-clock-counter-clockwise"></i></a>@endcan @endif</div>
<div class="mail-body">
    <h2 class="text-xl font-medium break-words">{{ $isSms ? 'SMS' : ($message->subject ?: 'No subject') }} @if($label)<span class="mail-label" style="--c:{{ $colour }}">{{ $label }}</span>@endif</h2>
    @if($others->isNotEmpty())<div class="mail-thread">@foreach($others as $one)<button type="button" @click="read({{ $one->id }}, @js(route('campaigns.mailings', ['folder' => $one->isIncoming() ? 'inbox' : 'sent', 'm' => $one->id])))"><i class="ph {{ $one->isIncoming() ? 'ph-arrow-down-left' : 'ph-arrow-up-right' }}"></i><b>{{ $one->isIncoming() ? ($one->from_name ?: $one->from_email) : 'You' }}</b><span>{{ Str::limit(preg_replace('/\s+/', ' ', (string) $one->content), 80) }}</span><time>{{ $one->sent_at?->format('d M, H:i') }}</time></button>@endforeach</div>@endif
    <div class="flex items-start gap-x-3 gap-y-1 mt-5 max-sm:flex-wrap"><span class="mail-face">{{ Str::upper(mb_substr($name, 0, 1)) }}</span><div class="min-w-0 flex-1"><p class="font-medium break-words">{{ $name }}@if($name !== $address) <span class="font-normal text-gray-600 text-sm">&lt;{{ $address }}&gt;</span>@endif</p>
            <p class="text-sm text-gray-600 break-words">@if($isIn){{ $told['to'] ?? [] ? 'To '.implode(', ', $told['to']) : 'To you' }}@else{{ $message->author ? 'Sent by '.$message->author->name : 'Sent by the system' }}@if(count($told['to'] ?? []) > 1), to {{ implode(', ', $told['to']) }}@endif @endif</p>
            @foreach(['cc' => 'Cc', 'bcc' => 'Bcc'] as $key => $word)@if($told[$key] ?? null)<p class="text-sm text-gray-600 break-words">{{ $word }} {{ implode(', ', $told[$key]) }}</p>@endif @endforeach</div><p class="text-sm text-gray-600 sm:text-right shrink-0 max-sm:w-full max-sm:pl-[3.25rem]">{{ $message->sent_at?->format('D, d M Y, H:i') }}</p></div>
    @unless($isSent)<div class="notice notice-danger mt-4"><span><strong>{{ $message->status === 'Skipped' ? 'It was held back.' : 'It was not delivered.' }}</strong> {{ $message->error }}</span></div>@endunless
    @if($message->html !== null)
        <div x-data="{ all: false }" class="mt-5">
            @if($hidesPictures)<div class="mail-hidden" x-show="! all"><i class="ph ph-image"></i><span>Pictures from outside are hidden, because they tell the sender that you opened this.</span><button type="button" @click="all = true; $refs.page.src = @js($page.'?pictures=1')">Show them</button></div>@endif
            <iframe x-ref="page" src="{{ $page }}" class="mail-page-frame" title="The message" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" @load="fit($el)"></iframe>
        </div>
    @else<div class="mt-5 leading-relaxed whitespace-pre-line break-words">{{ $message->content }}</div>@endif
    @if($files->isNotEmpty() || $loose)<div class="mail-files"><p>{{ ($n = $files->count() ?: count($loose)) === 1 ? 'One file' : $n.' files' }}</p><div>
        @foreach($files as $at => $file)<div class="mail-file"><button type="button" class="mail-file-face" @click="show(@js($files->map->forWindow()), {{ $at }})" aria-label="Look at {{ $file->name }}">@if($file->look() === 'picture')<img src="{{ $file->url() }}" alt="" loading="lazy">@else<i class="ph {{ $file->icon() }}"></i>@endif</button><div><button type="button" class="truncate font-medium text-left" title="{{ $file->name }}" @click="show(@js($files->map->forWindow()), {{ $at }})">{{ $file->name }}</button><span>{{ $file->weight() }}</span><a href="{{ $file->url() }}?download=1" title="Download" aria-label="Download {{ $file->name }}"><i class="ph ph-download-simple"></i></a></div></div>@endforeach
        @foreach($loose as $file)<span class="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm" title="Sent before files were kept here"><i class="ph ph-paperclip"></i> {{ $file }}</span>@endforeach</div></div>@endif
    <div class="flex flex-wrap gap-2 mt-8"><button type="button" class="mail-answer" @click="answer({{ $message->id }}, '{{ $isSent ? 'reply' : 'again' }}')"><i class="ph ph-{{ $isSent ? 'arrow-bend-up-left' : 'arrow-clockwise' }}"></i> {{ $isIn ? 'Reply' : ($isSent ? 'Write again' : 'Try again') }}</button>@if($isMany)<button type="button" class="mail-answer" @click="answer({{ $message->id }}, 'all')"><i class="ph ph-arrow-bend-double-up-left"></i> Reply to all</button>@endif<button type="button" class="mail-answer" @click="answer({{ $message->id }}, 'forward')"><i class="ph ph-arrow-bend-up-right"></i> Forward</button></div>
</div>
