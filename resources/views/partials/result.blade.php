{{-- What became of the last action: a cross that is drawn for what has to be put right, a tick for what is done.
     Written on the server, so that it is there before any script has run. $stays keeps good news open until OK is pressed. --}}
@php
    $problems = collect($errors->getBags())->flatMap(fn ($bag) => $bag->all())->unique()->values();
    $fields = collect($errors->getBags())->flatMap(fn ($bag) => $bag->keys())->unique()->values();
    $flash = collect(['error' => 'error', 'success' => 'success', 'status' => 'success', 'info' => 'info'])->first(fn ($kind, $key) => is_string(session($key)) && session($key) !== '');
    $kind = $problems->isNotEmpty() ? 'error' : $flash;
    $said = $problems->isNotEmpty() ? $problems : collect($flash ? [session('error') ?? session('success') ?? session('status') ?? session('info')] : []);
    // Only the pages for clients speak two languages.
    $say = fn (string $text): string => ($speaks ?? false) ? __($text) : $text;
    $titles = ['success' => $say('Done'), 'error' => $say('It did not work'), 'cancel' => $say('Cancelled'), 'warning' => $say('Please check'), 'info' => $say('Notice'), 'fields' => $say('Please correct this')];
    $title = $problems->isNotEmpty() && $fields->diff(['general'])->isNotEmpty() ? $titles['fields'] : ($titles[$kind] ?? '');
@endphp
<div id="kf-result-modal" @class(['modal-overlay', 'hidden' => ! $kind]) role="alertdialog" aria-modal="true" aria-labelledby="kf-result-title" aria-describedby="kf-result-message" data-kind="{{ $kind }}" data-fields="{{ $fields->toJson() }}">
    <div class="modal-content modal-ask">
        <span class="mark {{ $kind ? 'mark-'.$kind : '' }}" id="kf-result-mark" aria-hidden="true"><i class="{{ $kind ? 'ph-fill '.(['success' => 'ph-seal-check', 'error' => 'ph-x-circle'][$kind] ?? 'ph-info') : '' }}"></i></span>
        <h3 id="kf-result-title">{{ $title }}</h3>
        <div id="kf-result-message">@if($said->count() > 1)<ul>@foreach($said as $line)<li>{{ $line }}</li>@endforeach</ul>@elseif($said->isNotEmpty())<p>{{ $said->first() }}</p>@endif</div>
        <div class="modal-ask-buttons">@if($kind === 'success' && session('receipt'))<button type="button" class="kade-btn kade-btn-outline" data-look="pdf" data-look-url="{{ session('receipt') }}" data-look-name="{{ session('receipt_name', 'Receipt') }}" onclick="kfResultClose()"><i class="ph ph-receipt"></i> {{ session('receipt_name', 'Receipt') }}</button>@endif<button type="button" id="kf-result-ok" class="kade-btn kade-btn-primary">{{ $say('OK') }}</button></div>
        <span class="modal-ask-time" id="kf-result-time" aria-hidden="true" hidden></span>
    </div>
</div>
<script>
    // The marks that move: a tick for what is done, a cross for what failed or was called off, and one for each kind of question.
    const KF_MARKS = { success: 'ph-seal-check', error: 'ph-x-circle', cancel: 'ph-x-circle', delete: 'ph-trash', warning: 'ph-warning', question: 'ph-question', info: 'ph-info' };
    function kfMark(place, kind) {
        const icon = document.createElement('i');
        icon.className = 'ph-fill ' + (KF_MARKS[kind] || KF_MARKS.info);
        place.className = 'mark mark-' + kind;
        place.replaceChildren(icon); // A new one, so that it moves each time.
    }

    // Good news leaves by itself; a problem stays until it is read.
    const kfResult = document.getElementById('kf-result-modal'), KF_TITLES = {{ Js::from($titles) }}, KF_STAYS = {{ Js::from((bool) ($stays ?? false) || session()->has('receipt')) }};
    let kfResultTimer = null;
    function kfResultClose() {
        clearTimeout(kfResultTimer);
        kfResult.classList.add('hidden');
        // On to the first field that has to be put right.
        const names = JSON.parse(kfResult.dataset.fields || '[]').map(name => name.replace(/\.([^.]+)/g, '[$1]'));
        kfResult.dataset.fields = '[]';
        const field = [...document.querySelectorAll('input, select, textarea')].find(one => one.type !== 'hidden' && one.offsetParent && names.some(name => one.name === name || one.name === `${name}[]`));
        if (field) { field.scrollIntoView({ block: 'center' }); field.focus({ preventScroll: true }); }
    }
    function kfResultCount(kind, length) {
        const stay = KF_STAYS ? 0 : { success: 2600 + length * 25, cancel: 1500 }[kind] || 0, time = document.getElementById('kf-result-time');
        time.style.animation = 'none'; void time.offsetWidth;
        time.style.animation = stay ? `markTime ${stay}ms linear forwards` : 'none';
        time.hidden = ! stay;
        clearTimeout(kfResultTimer);
        if (stay) { kfResultTimer = setTimeout(kfResultClose, stay); }
        document.getElementById('kf-result-ok').focus({ preventScroll: true });
    }
    // `message` may be a list. `link` is one more button, to where it can be put right.
    function showResult(message, kind = 'success', { title = null, link = null } = {}) {
        const lines = [message].flat(), box = document.getElementById('kf-result-message'), ok = document.getElementById('kf-result-ok');
        const make = (tag, text) => Object.assign(document.createElement(tag), { textContent: text });
        kfMark(document.getElementById('kf-result-mark'), kind);
        document.getElementById('kf-result-title').textContent = title || KF_TITLES[kind] || KF_TITLES.info;
        const list = lines.length > 1 ? document.createElement('ul') : make('p', lines[0]);
        if (lines.length > 1) { list.append(...lines.map(line => make('li', line))); }
        box.replaceChildren(list);
        ok.parentElement.querySelectorAll('.kade-btn:not(#kf-result-ok)').forEach(button => button.remove());
        if (link) { ok.before(Object.assign(make('a', link.text), { href: link.url, className: 'kade-btn kade-btn-outline' })); }
        kfResult.classList.remove('hidden');
        kfResultCount(kind, lines.join(' ').length);
    }
    document.getElementById('kf-result-ok').addEventListener('click', kfResultClose);
    kfResult.addEventListener('click', (event) => { if (event.target === kfResult) { event.stopPropagation(); kfResultClose(); } });
    // Before anything else hears it, so that a form open behind it stays open.
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && ! kfResult.classList.contains('hidden')) { event.stopImmediatePropagation(); kfResultClose(); } }, true);
    if (kfResult.dataset.kind) { kfResultCount(kfResult.dataset.kind, document.getElementById('kf-result-message').textContent.length); }
</script>
