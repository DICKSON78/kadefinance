{{-- Pieces of FedhaDesk on the website, one set for each scene of the story. $scene is 1 to 5. The figures follow the example in the passbook. --}}
@php
    $stat = fn (string $tone, string $icon, string $label, string $figure, string $note) => new \Illuminate\Support\HtmlString(
        '<div class="piece piece-stat is-'.$tone.'"><div><i class="ph-fill '.$icon.'" aria-hidden="true"></i>'.e($label).'</div><b>'.e($figure).'</b><span>'.e($note).'</span></div>'
    );
    $signs = ['Loan officer' => 'M4 34C14 6 24 4 22 26s-14 14-6 2 22-20 24-6-10 16-4 4 16-12 18 0 10 8 16-6 10-10 14 2 14 8 30-8', 'Accountant' => 'M6 30C10 4 26 2 24 18S6 38 14 40s18-24 26-22-6 18 4 14 12-18 18-10-2 14 10 8 18-14 40-6', 'Director' => 'M4 36 22 6l8 30M12 26h18c8-2 12-16 20-12s-8 18 2 18 12-22 20-18-6 16 4 16 14-10 36-14'];
@endphp
<div class="board" data-marks>
    @if($scene === 1)
        <div>
            <div class="piece piece-paper is-main">
                <div class="piece-top"><img src="/images/mark.svg" alt="" width="28" height="28"><strong>Statement</strong><small>Example</small></div>
                <dl>
                    @foreach(['Brought forward' => '180,000', 'Deposit, 14 Oct' => '50,000', 'Deposit, 12 Nov' => '40,000', 'Deposit, today' => '50,000'] as $label => $sum)<div><dt>{{ $label }}</dt><dd>{{ $sum }}</dd></div>@endforeach
                </dl>
                <div class="piece-total"><span>Balance</span><b>320,000</b></div>
            </div>
            {{ $stat('coral', 'ph-cash-register', 'Cashier till', '+50,000', 'Added to the drawer') }}
        </div>
        <div>
            {{ $stat('sky', 'ph-piggy-bank', 'Savings account', '320,000', '50,000 more than this morning') }}
            <div class="piece">
                <div class="piece-top"><i class="ph-fill ph-chart-bar" aria-hidden="true"></i><strong>Saved each month</strong></div>
                <div class="piece-bars">@foreach(['Jul' => 30, 'Aug' => 40, 'Sep' => 20, 'Oct' => 50, 'Nov' => 40, 'Dec' => 50] as $month => $sum)<div><span style="--h:{{ $sum * 2 }}%;--w:{{ $loop->index }}"></span>{{ $month }}</div>@endforeach</div>
            </div>
        </div>
    @elseif($scene === 2)
        <div>
            <div class="piece is-main">
                <div class="piece-top"><i class="ph-fill ph-users-four" aria-hidden="true"></i><strong>Meeting</strong><small>Example</small></div>
                <ul class="piece-people">
                    @foreach([['Asha', 'Came', '40,000'], ['Juma', 'Came', '40,000'], ['Neema', 'Late', '25,000'], ['Baraka', 'Excused', '15,000']] as [$name, $state, $sum])
                        <li style="--w:{{ $loop->index }}"><em>{{ $name[0] }}</em><span>{{ $name }}<small class="is-{{ strtolower($state) }}">{{ $state }}</small></span><b>{{ $sum }}</b></li>
                    @endforeach
                </ul>
                <div class="piece-total"><span>Shares</span><b>120,000</b></div>
            </div>
            {{ $stat('violet', 'ph-gavel', 'Fines', '2,000', 'One member came late') }}
        </div>
        <div>
            {{ $stat('amber', 'ph-first-aid-kit', 'Social fund', '18,000', 'Kept apart, for hard times') }}
            <div class="piece">
                <div class="piece-top"><i class="ph-fill ph-chart-donut" aria-hidden="true"></i><strong>Money of the meeting</strong></div>
                <div class="piece-ring"><svg viewBox="0 0 42 42" aria-hidden="true"><circle cx="21" cy="21" r="15.9"/><circle cx="21" cy="21" r="15.9" pathLength="100" style="--part:86;--from:0;stroke:#6E72A8"/><circle cx="21" cy="21" r="15.9" pathLength="100" style="--part:13;--from:-86;stroke:#FCC077"/><circle cx="21" cy="21" r="15.9" pathLength="100" style="--part:1;--from:-99;stroke:#F69872"/></svg><b>140,000</b></div>
                <p class="piece-key"><span style="--c:#6E72A8">Shares</span><span style="--c:#FCC077">Social fund</span><span style="--c:#F69872">Fines</span></p>
            </div>
        </div>
    @elseif($scene === 3)
        <div>
            <div class="piece piece-paper is-main">
                <div class="piece-top"><img src="/images/mark.svg" alt="" width="28" height="28"><strong>Loan of 150,000</strong><small>Example</small></div>
                <ul class="piece-signs">
                    @foreach($signs as $who => $line)
                        <li style="--w:{{ $loop->index }}"><svg viewBox="0 0 120 46" aria-hidden="true"><path d="{{ $line }}" pathLength="1"/></svg><span>{{ $who }}</span><i class="ph-fill ph-seal-check" aria-hidden="true"></i></li>
                    @endforeach
                </ul>
            </div>
            {{ $stat('sky', 'ph-identification-card', 'Identity', 'Checked', 'Before anybody signs') }}
        </div>
        <div>
            {{ $stat('coral', 'ph-hand-coins', 'Paid out', '150,000', 'By mobile money, for 6 months') }}
            <div class="piece">
                <div class="piece-top"><i class="ph-fill ph-gauge" aria-hidden="true"></i><strong>Credit score</strong></div>
                <div class="piece-gauge"><svg viewBox="0 0 100 56" aria-hidden="true"><path d="M8 50a42 42 0 0 1 84 0" pathLength="100"/><path d="M8 50a42 42 0 0 1 84 0" pathLength="100"/></svg><b>72</b></div>
                <p class="piece-key"><span style="--c:#F69872">Risky</span><span style="--c:#2F8F6B">Safe</span></p>
            </div>
        </div>
    @elseif($scene === 4)
        <div>
            <div class="piece piece-paper is-receipt is-main">
                <div class="piece-top"><img src="/images/mark.svg" alt="" width="28" height="28"><strong>Receipt</strong><small>Example</small></div>
                <dl>
                    @foreach(['Principal' => '25,000', 'Interest' => '4,500', 'Fees' => '2,500', 'Penalty' => '0'] as $label => $sum)<div><dt>{{ $label }}</dt><dd>{{ $sum }}</dd></div>@endforeach
                </dl>
                <div class="piece-total"><span>Paid</span><b>32,000</b></div>
                <span class="piece-code" aria-hidden="true"></span>
            </div>
            {{ $stat('violet', 'ph-scales', 'Debit and credit', '32,000 = 32,000', 'Both sides, every time') }}
        </div>
        <div>
            {{ $stat('amber', 'ph-calendar-check', 'Installment 1 of 6', 'Paid', 'The next one is in a month') }}
            <div class="piece">
                <div class="piece-top"><i class="ph-fill ph-chart-line-down" aria-hidden="true"></i><strong>Principal still owed</strong></div>
                <svg class="piece-line" viewBox="0 0 240 110" aria-hidden="true"><path class="is-area" d="M6 10 44 25 82 40 120 55 158 70 196 85 234 100V110H6Z"/><path d="M6 10 44 25 82 40 120 55 158 70 196 85 234 100" pathLength="1"/><circle cx="44" cy="25" r="6"/></svg>
                <p class="piece-ends"><span>150,000</span><span>0</span></p>
            </div>
        </div>
    @else
        <div>
            <div class="piece is-main">
                <div class="piece-top"><i class="ph-fill ph-bank" aria-hidden="true"></i><strong>BOT returns</strong><small>Example</small></div>
                <ul class="piece-people is-files">
                    @foreach(['Balance sheet', 'Income and expense', 'Sectoral classification', 'Interest rates'] as $name)
                        <li style="--w:{{ $loop->index }}"><em><i class="ph-fill ph-file-text" aria-hidden="true"></i></em><span>{{ $name }}<small>MSP2_0{{ $loop->iteration }}</small></span><i class="ph-fill ph-check-circle" aria-hidden="true"></i></li>
                    @endforeach
                </ul>
            </div>
            {{ $stat('sky', 'ph-warning-circle', 'Portfolio at risk', '4.2%', 'More than 30 days late') }}
        </div>
        <div>
            {{ $stat('coral', 'ph-file-pdf', 'Reports', 'PDF', 'Printed with your own name') }}
            <div class="piece">
                <div class="piece-top"><i class="ph-fill ph-map-pin" aria-hidden="true"></i><strong>Collected by branch</strong></div>
                <ul class="piece-rows">@foreach(['Dar es Salaam' => 94, 'Mwanza' => 88, 'Arusha' => 81] as $branch => $part)<li style="--w:{{ $loop->index }}"><span>{{ $branch }}</span><b>{{ $part }}%</b><div><span style="--h:{{ $part }}%"></span></div></li>@endforeach</ul>
            </div>
        </div>
    @endif
</div>
