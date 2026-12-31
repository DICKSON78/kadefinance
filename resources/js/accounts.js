// Which of our accounts the money comes from or goes into. Shown beside "paid by" on any form,
// but only when the institution has more than one account of that kind.
const NAMES = ['payment_method', 'method', 'disposal_method'];

function offer(way, accounts) {
    const form = way.closest('form');
    if (! form || form.method !== 'post' || way.dataset.accounts) { return; }
    way.dataset.accounts = '1';
    const place = document.createElement('div'), label = document.createElement('label'), list = document.createElement('select');
    place.className = 'mt-3';
    label.className = 'form-label';
    label.textContent = 'Our account';
    list.className = 'kade-input';
    list.id = label.htmlFor = `account_${Math.random().toString(36).slice(2, 8)}`;
    list.name = 'money_account_id';
    place.append(label, list);

    const show = () => {
        const open = accounts.filter(account => account.kind === way.value);
        list.replaceChildren(...open.map(account => new Option(account.held === null ? account.name : `${account.name} (TZS ${Math.round(account.held).toLocaleString()})`, account.id, account.main, account.main)));
        if (open.length > 1) {
            if (! place.isConnected) { (way.parentElement.classList.contains('relative') ? way.parentElement : way).after(place); }
        } else { place.remove(); }
    };
    way.addEventListener('change', show);
    show();
}

export default function accounts() {
    const data = document.getElementById('money-accounts');
    if (! data) { return; }
    const list = JSON.parse(data.textContent);
    const look = () => document.querySelectorAll(NAMES.map(name => `select[name="${name}"]`).join()).forEach(way => offer(way, list));
    look();
    new MutationObserver(look).observe(document.body, { childList: true, subtree: true });
}
