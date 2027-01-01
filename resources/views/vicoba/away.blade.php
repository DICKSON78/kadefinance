{{-- Kept on the device by public/sw.js. Everybody gets the same page: no name, no figure and no token may stand on it. --}}
<!DOCTYPE html>
<html translate="no" lang="en">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meeting without internet - FedhaDesk</title>
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    @include('partials.app-head')
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">
    @vite(['resources/css/app.css', 'resources/js/meeting/page.js'])
</head>
<body class="bg-canvas">
<script>
    const openModal = (id) => document.getElementById(id)?.classList.remove('hidden');
    const closeModal = (id) => document.getElementById(id)?.classList.add('hidden');
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') { document.querySelectorAll('.modal-overlay').forEach((one) => one.classList.add('hidden')); } });
</script>
@include('partials.result')
<div x-data="meetingAway" x-cloak>
    <header class="away-bar"><a href="{{ route('vicoba.meetings', absolute: false) }}" class="flex items-center gap-2.5 font-semibold"><img src="/images/mark.svg" alt="" width="30" height="30"> FedhaDesk</a>
        <span class="text-sm flex items-center gap-1.5"><i class="ph" :class="isOnline ? 'ph-wifi-high' : 'ph-wifi-slash'"></i><span x-text="isOnline ? 'Internet is on' : 'No internet'"></span></span></header>

    <main class="mx-auto p-4 sm:p-6" :class="form ? 'max-w-5xl' : 'max-w-7xl'">
        <template x-if="! form"><div>
            <x-page-head title="Group meeting book" subtitle="Write who came, shares, loans and fines of a group meeting, even without internet" :backUrl="route('vicoba.meetings', absolute: false)" />
            <div class="grid xl:grid-cols-[minmax(0,1fr)_19rem] gap-4 items-start"><div class="space-y-4 min-w-0">
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach([
                        ['ph-device-mobile', 'On this device', 'rows.length', "rows.length === 1 ? 'Group taken along' : 'Groups taken along'"],
                        ['ph-pencil-simple-line', 'Being written', "count('draft')", "'Kept after every change'"],
                        ['ph-paper-plane-tilt', 'To be sent', "count('saved')", "count('saved') ? 'Send with internet' : 'Nothing is waiting'"],
                        ['ph-hourglass-medium', 'Days left', "least ?? '—'", "least === null ? 'No group is unused' : 'Before the first one goes'"],
                    ] as [$icon, $label, $value, $hint])
                        <div class="kpi stat-card"><p class="kpi-label"><i class="ph-fill {{ $icon }}"></i><span>{{ $label }}</span></p><div><p class="kpi-value" style="--len:10" x-text="{{ $value }}"></p><p class="kpi-hint" x-text="{{ $hint }}"></p></div></div>
                    @endforeach
                </div>

                <section class="card" x-show="rows.length"><div class="card-header"><h2 class="font-semibold">On this device</h2></div>
                    <template x-for="row in rows" :key="row.group"><div class="away-row">
                        <span class="table-avatar" :class="'avatar-' + row.group % 8" x-text="initials(row.name)"></span>
                        <div class="min-w-0 flex-1"><p class="font-medium truncate" x-text="row.name"></p><p class="text-xs text-gray-600" x-text="row.state === 'taken' ? 'Taken on ' + day(row.taken) : 'Meeting of ' + day(row.day)"></p></div>
                        <span class="badge" :class="{ taken: 'badge-gray', draft: 'badge-amber', saved: 'badge-green' }[row.state]" x-text="say(row)"></span>
                        <div class="away-buttons"><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" @click="ask(row)" x-text="{ taken: 'Record the meeting', draft: 'Go on writing', saved: 'Open and send' }[row.state]"></button>
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="chosen = row; openModal('remove')">Remove</button></div>
                    </div></template>
                </section>

                <section class="card"><div class="card-header flex-wrap gap-2"><h2 class="font-semibold">Take a group along</h2>
                        <input type="search" class="kade-input w-full sm:w-64" placeholder="Search a group" aria-label="Search a group" x-model="search" x-show="groups?.length"></div>
                    <template x-for="group in found" :key="group.id"><div class="away-row">
                        <span class="table-avatar" :class="'avatar-' + group.id % 8" x-text="initials(group.name)"></span>
                        <div class="min-w-0 flex-1"><p class="font-medium truncate" x-text="group.name"></p><p class="text-xs text-gray-600" x-text="group.members + (group.members === 1 ? ' member' : ' members') + ', meets ' + day(group.next)"></p></div>
                        <span class="badge badge-green" x-show="isHere(group)">On this device</span>
                        <div class="away-buttons" x-show="! isHere(group)"><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="choose(group)"><i class="ph ph-download-simple"></i> Take it along</button></div>
                    </div></template>
                    <p class="px-5 py-6 text-sm text-gray-600" x-show="! found.length" x-text="! isOnline || groups === null ? 'The groups show here when there is internet.' : (groups.length ? 'No group has that name.' : 'No group has members and an open cycle yet.')"></p>
                </section>
            </div>
            <aside class="grid sm:grid-cols-2 xl:grid-cols-1 gap-4">
                <section class="card p-5"><h2 class="font-semibold mb-4">How it works</h2><ol class="space-y-4">
                    @foreach([['ph-download-simple', 'Take the group', 'Before you leave, while there is internet.'], ['ph-pencil-simple-line', 'Record the meeting', 'At the group, without internet.'], ['ph-paper-plane-tilt', 'Send it', 'When the internet is back.']] as [$icon, $what, $when])
                        <li class="flex items-start gap-3"><span class="section-icon"><i class="ph {{ $icon }}"></i></span><div><p class="font-medium text-sm">{{ $loop->iteration }}. {{ $what }}</p><p class="text-sm text-gray-600">{{ $when }}</p></div></li>
                    @endforeach
                </ol></section>
                <section class="card p-5"><h2 class="font-semibold mb-3">Keep in mind</h2><ul class="space-y-3 text-sm text-gray-600">
                    <li class="flex gap-2.5"><i class="ph ph-lock-key text-lg text-[#4E5186]"></i><span>A forgotten PIN cannot be found again, and what was written is lost.</span></li>
                    <li class="flex gap-2.5"><i class="ph ph-number-circle-one text-lg text-[#4E5186]"></i><span>Send one meeting of a group before you record its next one.</span></li>
                </ul></section>
            </aside></div>
        </div></template>

        <template x-if="form"><form class="space-y-4" @submit.prevent="save()" novalidate>
            <div class="page-header"><div class="page-header-left"><button type="button" class="page-header-back" aria-label="Back" @click="back()"><i class="ph ph-arrow-left"></i></button>
                <div><h1 x-text="pack.group.name"></h1><p class="subtitle" x-text="'A share is TZS ' + money(pack.rules.share_value) + (keptAt ? '. Kept on this device at ' + keptAt : '')"></p></div></div></div>

            <section class="card p-5"><div class="grid sm:grid-cols-3 gap-4">
                <x-field label="Date" name="away_date" required><input type="date" id="away_date" class="kade-input" x-model="form.meeting_date" :min="pack.from" :max="today()"></x-field>
                <x-field label="Place" name="away_place"><input id="away_place" class="kade-input" x-model="form.place" maxlength="255"></x-field>
                <x-field label="Agenda" name="away_agenda"><input id="away_agenda" class="kade-input" x-model="form.agenda" maxlength="2000"></x-field>
            </div></section>

            <section class="card">
                <div class="card-header flex-wrap gap-2"><h2 class="font-semibold">Members</h2><div class="flex flex-wrap gap-2">
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="each('shares', Math.max(1, pack.rules.min_shares))" x-text="Math.max(1, pack.rules.min_shares) + (pack.rules.min_shares > 1 ? ' shares' : ' share') + ' each'"></button>
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="pack.rules.social > 0" @click="each('social_fund', pack.rules.social)" x-text="'Social fund of ' + money(pack.rules.social) + ' each'"></button>
                </div></div>
                <template x-for="member in pack.members" :key="member.id"><div class="away-member">
                    <div class="flex items-center gap-3 min-w-0"><span class="table-avatar" :class="'avatar-' + member.id % 8" x-text="initials(member.name)"></span><div class="min-w-0"><p class="font-medium" x-text="member.name"></p>
                        <p class="text-xs text-gray-600" x-text="'Shares ' + money(member.shares)"></p>
                        <p class="text-xs text-amber-800" x-show="owes(member) > 0" x-text="'Owes ' + money(owes(member)) + ', brings ' + money(due(member)) + ' today'"></p>
                        <p class="text-xs text-red-700" x-show="member.fine > 0" x-text="'Fine not paid: ' + money(member.fine)"></p>
                        <p class="text-xs text-green-800" x-show="member.request" x-text="member.request ? 'Loan of ' + money(member.request.amount) + ' agreed, ' + member.request.weeks + ' weeks' : ''"></p></div></div>
                    <div class="away-figures">
                        <label>Attendance<select class="kade-input" x-model="form.items[member.id].attendance">@foreach(\App\Models\VicobaAttendance::STATUSES as $mark)<option>{{ $mark }}</option>@endforeach</select></label>
                        @foreach(['shares' => 'Shares', 'social_fund' => 'Social fund', 'fine' => 'Fine paid', 'loan_repayment' => 'Loan repaid', 'loan_disbursed' => 'New loan'] as $key => $label)
                            <label>{{ $label }}<input class="kade-input text-right tabular-nums" type="number" min="0" inputmode="{{ $key === 'shares' ? 'numeric' : 'decimal' }}" step="{{ $key === 'shares' ? 1 : '0.01' }}" x-model="form.items[member.id].{{ $key }}" placeholder="0"></label>
                        @endforeach
                    </div>
                </div></template>
                <label class="flex items-start gap-2 px-5 py-4 text-sm border-t border-gray-100" x-show="pack.rules.absent_fine > 0 || pack.rules.late_fine > 0"><input type="checkbox" class="mt-1" x-model="form.auto_fine_absent"><span x-text="'Give a fine to those who are absent (TZS ' + money(pack.rules.absent_fine) + ') or late (TZS ' + money(pack.rules.late_fine) + '). They owe it until it is paid.'"></span></label>
            </section>

            <section class="card p-5"><div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-6">
                <x-field label="Minutes: what was said and decided" name="away_minutes"><textarea id="away_minutes" class="kade-input" rows="6" maxlength="20000" x-model="form.minutes"></textarea></x-field>
                <div class="space-y-3 text-sm">
                    @foreach(['Came in' => 'came', 'Lent out' => 'lent', 'Left to lend' => 'fund', 'Should be in the box now' => 'box'] as $label => $what)<div class="flex justify-between"><span class="text-gray-600">{{ $label }}</span><b class="tabular-nums" :class="sums.{{ $what }} < 0 && 'text-red-700'" x-text="money(sums.{{ $what }})"></b></div>@endforeach
                    <x-field label="Cash counted in the box" name="away_counted"><input id="away_counted" class="kade-input" type="number" min="0" step="0.01" inputmode="decimal" x-model="form.cash_counted"></x-field>
                    <p x-show="difference !== null" :class="difference === 0 ? 'text-green-700' : 'text-red-700'" x-text="difference === 0 ? 'It agrees.' : (difference > 0 ? 'Over by ' : 'Short by ') + money(Math.abs(difference))"></p>
                </div></div>
                <div class="flex flex-wrap items-center justify-end gap-3 mt-5"><p class="text-sm text-gray-600" x-show="state === 'saved'">Recorded, not yet sent.</p>
                    <button type="submit" class="kade-btn kade-btn-primary" :disabled="isBusy"><i class="ph" :class="isOnline ? 'ph-paper-plane-tilt' : 'ph-floppy-disk'"></i> <span x-text="isBusy ? 'Please wait…' : (isOnline ? 'Save and send' : 'Save on this device')"></span></button></div></section>
        </form></template>
    </main>

    <x-modal id="unlock" icon="ph-lock-key" title="Enter the PIN" subtitle="The one chosen when the group was taken along"><form class="space-y-4" @submit.prevent="unlock()">
        <x-field label="PIN" name="pin" required><input type="password" id="pin" class="kade-input" x-model="pin" autocomplete="off" required></x-field>
        <div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('unlock')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary" :disabled="isBusy" x-text="isBusy ? 'Opening…' : 'Open'"></button></div></form></x-modal>
    <x-modal id="take" icon="ph-download-simple" title="Take it along" subtitle="Kept on this device for 7 days"><form class="space-y-4" @submit.prevent="take()">
        <p class="text-sm">The names, shares and debts of <b class="font-medium" x-text="chosen?.name"></b> are kept here, locked with a PIN you choose.</p>
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="PIN" name="take_pin" required hint="At least 6. Letters make it stronger."><input type="password" id="take_pin" class="kade-input" x-model="pin" autocomplete="new-password" required></x-field>
            <x-field label="The same again" name="take_again" required><input type="password" id="take_again" class="kade-input" x-model="again" autocomplete="new-password" required></x-field></div>
        <p class="form-error" role="alert" x-show="problem" x-text="problem"></p>
        <div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('take')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary" :disabled="isBusy" x-text="isBusy ? 'Keeping it…' : 'Keep on this device'"></button></div></form></x-modal>
    <x-modal id="remove" icon="ph-trash" title="Remove it from this device?"><p class="text-sm" x-text="chosen?.state === 'taken' ? 'Nothing was written for this meeting yet. You can take the group again with internet.' : 'What was written for this meeting has not reached the server, and it cannot be brought back.'"></p>
        <div class="flex justify-end gap-2 mt-5"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('remove')">Keep it</button><button type="button" class="kade-btn kade-btn-danger" @click="remove()">Remove</button></div></x-modal>
    <x-modal id="signin" icon="ph-sign-in" title="Sign in, then send"><p class="text-sm">The meeting is kept on this device. After signing in you come back here; open it with the PIN and send it.</p>
        <div class="flex justify-end gap-2 mt-5"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('signin')">Later</button><button type="button" class="kade-btn kade-btn-primary" onclick="location.reload()">Sign in</button></div></x-modal>
    <div id="sent" class="modal-overlay hidden" role="alertdialog" aria-modal="true" aria-labelledby="sent-title"><div class="modal-content modal-ask"><span class="mark" id="sent-mark" aria-hidden="true"></span><h3 id="sent-title">The meeting is saved</h3>
        <div><p>It reached the server and was taken off this device.</p><p id="sent-again" hidden>The server already had it from an earlier try. If you changed something since, look at the meeting and correct it there.</p></div>
        <div class="modal-ask-buttons"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('sent')">Close</button><a id="sent-link" href="#" class="kade-btn kade-btn-primary">See the meeting</a></div></div></div>
</div>
</body>
</html>
