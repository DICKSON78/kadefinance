{{-- Asks for the code number over the page somebody is on. Links with data-code open it; a page that is closed sends here with "ask_code". --}}
@php $manages = auth()->user()?->can('files.manage'); @endphp
<div id="askCode" class="modal-overlay hidden" role="dialog" aria-modal="true" aria-labelledby="askCodeName">
    <div class="modal-content modal-ask">
        <button type="button" class="modal-close" onclick="closeModal('askCode')" aria-label="Close"><i class="ph ph-x"></i></button>
        <span class="mark mark-lock" id="askCodeMark" aria-hidden="true"><svg viewBox="0 0 48 48"><path class="shackle" d="M15.5 24v-7.5a8.5 8.5 0 0 1 17 0V24" /><rect x="9.5" y="21" width="29" height="21" rx="4.5" /><path class="hole" d="M24 30v4.5" /><circle class="hole" cx="24" cy="29.5" r="1.6" /></svg></span>
        <h3 id="askCodeName"></h3>
        <form id="askCodeOpen" data-audit><p>This <span data-kind></span> is closed with a code number.</p>
            <label class="sr-only" for="askCodeNumber">Code number</label><input id="askCodeNumber" type="password" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="8" autocomplete="off" class="kade-input lock-code mt-4" placeholder="••••" required>
            <p class="form-error" data-problem role="alert" hidden></p>
            <div class="modal-ask-buttons"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('askCode')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-lock-key-open"></i> Open</button></div>
            <p class="!text-xs !mt-4">It stays open for {{ \App\Services\OfficeLocks::MINUTES }} minutes, and that you opened it is written down. <span data-by></span></p>
            @if($manages)<button type="button" class="text-sm font-semibold text-[#4E5186] hover:underline mt-3" data-new>Nobody knows the code any more? Put a new one</button>@endif</form>
        @if($manages)<form id="askCodeNew" data-audit hidden><p>The old code stops working. It is written down that you changed it, and whoever put the old one is told.</p>
            <div class="grid grid-cols-2 gap-3 mt-4 text-left"><div><label class="form-label" for="askCodeFresh">New code</label><input id="askCodeFresh" type="password" name="code" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" autocomplete="new-password" class="kade-input lock-code" required></div><div><label class="form-label" for="askCodeAgain">Write it again</label><input id="askCodeAgain" type="password" name="again" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" autocomplete="new-password" class="kade-input lock-code" required></div></div>
            <p class="form-error" data-problem role="alert" hidden></p>
            <div class="modal-ask-buttons"><button type="button" class="kade-btn kade-btn-outline" data-old><i class="ph ph-arrow-left"></i> Back</button><button type="submit" class="kade-btn kade-btn-primary">Put the new code</button></div></form>@endif
    </div>
</div>
<script>
(() => {
    const box = document.getElementById('askCode'), mark = document.getElementById('askCodeMark'), open = document.getElementById('askCodeOpen'), fresh = document.getElementById('askCodeNew');
    let of = null;
    const move = (state) => { const again = mark.cloneNode(true); again.setAttribute('class', `mark mark-lock ${state}`); document.getElementById('askCodeMark').replaceWith(again); };
    const tell = (form, words) => { const line = form.querySelector('[data-problem]'); line.textContent = words; line.hidden = ! words; };
    const show = (form) => { [open, fresh].forEach(one => { if (one) { one.hidden = one !== form; one.reset(); tell(one, ''); } }); form.querySelector('input').focus(); };
    window.askCode = (asked) => {
        of = asked;
        document.getElementById('askCodeName').textContent = of.name;
        open.querySelector('[data-kind]').textContent = of.kind;
        open.querySelector('[data-by]').textContent = of.by ? `The code was put by ${of.by}.` : '';
        move('');
        openModal('askCode');
        show(open);
    };
    const send = async (event, url) => {
        event.preventDefault();
        event.stopPropagation();
        const form = event.target, button = form.querySelector('[type=submit]');
        button.disabled = true;
        tell(form, '');
        try {
            const answer = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: new FormData(form) });
            if (answer.ok) {
                move('is-open');
                return setTimeout(() => { location.href = of.go; }, 750);
            }
            const said = await answer.json().catch(() => ({}));
            tell(form, answer.status === 419 ? 'You were away for long. Load the page again.' : Object.values(said.errors ?? {})[0]?.[0] ?? said.message ?? 'It did not work. Try again.');
        } catch { tell(form, 'There is no connection. Try again.'); }
        move('is-wrong');
        button.disabled = false;
        form.querySelectorAll('input').forEach(one => { one.value = ''; });
        form.querySelector('input').focus();
    };
    open.addEventListener('submit', (event) => send(event, of.open));
    fresh?.addEventListener('submit', (event) => send(event, of.set));
    open.querySelector('[data-new]')?.addEventListener('click', () => show(fresh));
    fresh?.querySelector('[data-old]').addEventListener('click', () => show(open));
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-code]');
        if (! link || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
        event.preventDefault();
        event.stopPropagation();
        window.askCode(JSON.parse(link.dataset.code));
    }, true);
    const now = @js(session('ask_code'));
    if (now) { window.askCode(now); }
})();
</script>
