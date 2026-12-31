{{-- Gives every table its faces and icons. It runs while the page is read, so nothing jumps afterwards.
     A column is known by its heading; a heading such as "Name" says what it holds with data-mark="person" or data-mark="ph-…". --}}
<script>
    (function () {
        const kinds = {};
        const say = (mark, headings) => headings.split('|').forEach((heading) => { kinds[heading] = mark; });
        say('person', 'who|followed by|case|member|borrower|client|customer|client / customer|employee|staff|user|officer|guarantor|cashier|complainant|recipient|supplier|agent or broker|by|made by|asked by|decided by|checked by|signed by|held by|paid by|with|contact|paid to');
        say('pill', 'grows with|contract|entity|activity|came by|class of business|status|post|role|kind|type|method|payment method|channel|gender|category|through|transaction type|plan');
        say('ph-users-three', 'group|groups|department');
        say('ph-bank', 'institution|insurer|reinsurer|partner|bank');
        say('ph-buildings', 'branch|center');
        say('ph-map-pin', 'region|where');
        say('ph-package', 'products|loan wanted|on|product|cover|charge|payhead');
        say('ph-money-wavy', 'loan|loan no|loan number|line');
        say('ph-notebook', 'income goes to|account|account no.|from account|gl account');
        say('ph-receipt', 'receipt|invoice|cheque|claim');
        say('ph-shield-check', 'policy');
        say('ph-file-text', 'letter|journal|file|document|run no|form|request');
        say('ph-hash', 'number|no.|no|code|ref|reference|id|id number|nida number|licence|id type / no.');
        say('ph-calendar-blank', 'date|month|day|period|year|cycle|between|dates|meeting|timestamp|day / time|week');
        say('ph-clock', 'last check|last contact|last used|last time|how often|when it is taken|when late|meets|time|when|tenor|tenure');
        say('ph-note', 'about|covers|what it does|next step|reason|why|note|notes|what|what for|for|description|message|subject|summary|what happened|complaint|what is wrong|loss|missing');
        say('ph-briefcase', 'position');
        say('ph-scales', 'registered|rule|classification|bucket|aging bucket|measure');
        say('ph-lock-key', 'money box');
        say('ph-cube', 'asset|app');
        say('ph-globe', 'ip address|browser|os');

        const pills = {
            chairperson: 'ph-crown-simple', secretary: 'ph-pencil-simple-line', treasurer: 'ph-coins', 'internal controller': 'ph-magnifying-glass', member: 'ph-user',
            female: 'ph-gender-female', male: 'ph-gender-male', cash: 'ph-money', bank: 'ph-bank', 'bank transfer': 'ph-bank', cheque: 'ph-receipt', sms: 'ph-chat-text', email: 'ph-envelope-simple',
            debit: 'ph-arrow-down-left', credit: 'ph-arrow-up-right', posted: 'ph-check', monitor: 'ph-eye',
            assets: 'ph-bank', liabilities: 'ph-receipt', equity: 'ph-scales', income: 'ph-trend-up', expenses: 'ph-trend-down',
            deposit: 'ph-arrow-down-left', withdrawal: 'ph-arrow-up-right',
        };
        const pillFor = (text) => pills[text] || (/money|pesa|mobile|mixx|halo/.test(text) ? 'ph-device-mobile' : /leave|annual|sick/.test(text) ? 'ph-calendar-check' : 'ph-tag');
        // Posts that stand side by side never share a colour; any other word keeps the colour its letters give it.
        const pillTones = { chairperson: 0, secretary: 1, treasurer: 2, 'internal controller': 3, 'money counter': 4, 'key holder': 5, 'loan officer': 6, member: 7,
            director: 0, cashier: 2, accountant: 3, admin: 5, female: 5, male: 1, cash: 4, debit: 1, credit: 2, assets: 1, liabilities: 2, equity: 3, income: 4, expenses: 6, earning: 4, deduction: 6 };
        const pillTone = (text) => pillTones[text] ?? tone(text);
        const tones = 8; // As many as .avatar-N in app.css, and x-avatar counts the same way.
        const tone = (name) => [...name.toLowerCase()].reduce((sum, letter, place) => sum + letter.codePointAt(0) * (place + 1), 0) % tones;
        const isDate = (text) => /^((mon|tue|wed|thu|fri|sat|sun)[a-z]*,? )?\d{1,2} (jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\b/i.test(text) || /^(\d{4}-\d{2}-\d{2}|\d{2}\/\d{2}\/\d{4})/.test(text);
        const isPhone = (text) => /^(\+?255|0)[\d ]{9,12}$/.test(text);
        const isEmail = (text) => /^\S+@\S+\.\S+$/.test(text);
        const isBlank = (text) => ! /[\p{L}\d]/u.test(text) || /^(total|none|nobody|nothing|not )/i.test(text);
        const isFigure = (text) => /^(tzs )?[-+(]?[\d.,]+[)%]?( tzs)?$/i.test(text);

        function firstText(cell) {
            const walker = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const text = walker.currentNode.nodeValue.replace(/\s+/g, ' ').trim();
                if (text && ! walker.currentNode.parentElement.closest('template,script')) {
                    return text;
                }
            }
            return '';
        }

        function lead(cell, mark) {
            const row = document.createElement('div');
            const body = document.createElement('div');
            row.className = 'cell-lead';
            body.className = 'min-w-0';
            body.append(...cell.childNodes);
            row.append(mark, body);
            cell.append(row);
        }

        function icon(name, className) {
            const mark = document.createElement('span');
            mark.className = className;
            mark.setAttribute('aria-hidden', 'true');
            mark.innerHTML = '<i class="' + (className === 'cell-icon' ? 'ph ' : 'ph-fill ') + name + '"></i>';
            return mark;
        }

        function face(name, small) {
            const mark = document.createElement('span');
            const plain = name.replace(/^((dr|mr|mrs|ms|miss|prof|eng|adv|rev|hon|capt)\b\.?\s+)+/i, '') || name;
            mark.className = 'table-avatar avatar-' + tone(name) + (small ? ' table-avatar-sm' : '');
            mark.setAttribute('aria-hidden', 'true');
            mark.textContent = (plain.match(/[\p{L}\d]/u) || ['?'])[0].toUpperCase();
            return mark;
        }

        function markCell(cell, kind, state) {
            const text = firstText(cell);
            if (isFigure(text) && cell.textContent.trim().length <= 24) {
                cell.classList.add('whitespace-nowrap');
            }
            if (isBlank(text) || cell.querySelector('.table-avatar,.cell-lead,.badge:first-child,img,svg,i,select,textarea,input:not([type=hidden])')) {
                state.met ||= !! cell.querySelector('.table-avatar');
                return;
            }
            if (kind === 'person' && ! /^(never|all|by )/i.test(text) && ! isFigure(text) && ! isPhone(text) && ! isDate(text)) {
                lead(cell, face(text, state.met));
                state.met = true;
                return;
            }
            if (/text-(right|center)/.test(cell.className) || state.dense) {
                return;
            }
            if (isDate(text)) { kind = 'ph-calendar-blank'; } else if (isPhone(text) && kind !== 'ph-hash') { kind = 'ph-phone'; } else if (isEmail(text)) { kind = 'ph-envelope-simple'; }
            if (! kind || kind === 'person') {
                return;
            }
            if (kind === 'pill') {
                if (! cell.children.length && text.length <= 28 && ! isFigure(text)) {
                    const pill = icon(pillFor(text.toLowerCase()), 'cell-pill');
                    pill.classList.add('pill-' + pillTone(text.toLowerCase()));
                    pill.removeAttribute('aria-hidden');
                    pill.append(text);
                    cell.replaceChildren(pill);
                }
                return;
            }
            const code = kind === 'ph-hash' || kind === 'ph-calendar-blank' || kind === 'ph-clock' || kind === 'ph-note' || kind === 'ph-phone' || kind === 'ph-envelope-simple';
            if (isFigure(text) && ! code) {
                return;
            }
            if (['ph-calendar-blank', 'ph-hash', 'ph-clock'].includes(kind) && text.length <= 24) {
                cell.classList.add('whitespace-nowrap');
            }
            lead(cell, icon(kind, state.first && ! code ? 'cell-tile' : 'cell-icon'));
        }

        window.markTables = function (root = document) {
            root.querySelectorAll('table.kade-table').forEach((table) => {
                const head = table.tHead;
                if (! head || head.rows.length !== 1 || table.querySelector('tbody [rowspan]')) {
                    return;
                }
                const marks = [];
                [...head.rows[0].cells].forEach((th) => {
                    const mark = th.dataset.mark || kinds[th.textContent.replace(/\(tzs\)/i, '').replace(/\s+/g, ' ').trim().toLowerCase()];
                    for (let span = 0; span < th.colSpan; span++) { marks.push(mark); }
                });
                const rows = [...table.tBodies].flatMap((body) => [...body.rows]);
                rows.forEach((row) => {
                    const state = { met: false, first: true, dense: table.classList.contains('table-fixed') };
                    let place = 0;
                    [...row.cells].forEach((cell) => {
                        if (cell.colSpan === 1 && ! cell.classList.contains('flex')) {
                            markCell(cell, marks[place], state);
                        }
                        place += cell.colSpan;
                        state.first = false;
                    });
                });
                // On a wide screen a table that would be cut first sits closer, then gives up its small icons.
                const isCut = () => table.parentElement.clientWidth && table.scrollWidth > table.parentElement.clientWidth + 1;
                ['kade-table-snug', 'kade-table-tight'].forEach((step) => {
                    if (window.innerWidth >= 1024 && isCut()) {
                        table.classList.add(step);
                    }
                });
            });
        };
        window.markTables();
        document.querySelectorAll('.role-pill').forEach((pill) => pill.classList.add('pill-' + pillTone(pill.textContent.trim().toLowerCase())));
    })();
</script>
