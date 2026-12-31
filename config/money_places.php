<?php

/*
|--------------------------------------------------------------------------
| Where money can be sent in Tanzania
|--------------------------------------------------------------------------
| Banks: the list of licensed institutions of the Bank of Tanzania, read on
| 31 December 2026 (bot.go.tz, Banking Supervision, Institutions). A bank that
| is no longer there keeps its line, so that old loans keep their name; set
| 'open' => false to stop offering it.
|
| Networks: `starts` are the first digits after 0 or 255 in the numbering plan
| of the TCRA. A number can move to another network and keep its digits, so
| they only suggest a network and never decide it.
*/

return [
    'banks' => [
        'Commercial banks' => [
            'absa' => 'Absa Bank Tanzania', 'access' => 'Access Bank Tanzania', 'africa_gulf' => 'Africa and Gulf Bank (Tanzania)', 'akiba' => 'Akiba Commercial Bank', 'amana' => 'Amana Bank',
            'azania' => 'Azania Bank', 'boa' => 'Bank of Africa Tanzania', 'baroda' => 'Bank of Baroda Tanzania', 'boi' => 'Bank of India Tanzania', 'canara' => 'Canara Bank Tanzania',
            'dasheng' => 'China Dasheng Bank', 'citi' => 'Citibank Tanzania', 'coop' => 'Co-operative Bank Tanzania', 'crdb' => 'CRDB Bank', 'dcb' => 'DCB Commercial Bank',
            'dtb' => 'Diamond Trust Bank Tanzania', 'ecobank' => 'Ecobank Tanzania', 'equity' => 'Equity Bank Tanzania', 'exim' => 'Exim Bank Tanzania', 'gtb' => 'Guaranty Trust Bank Tanzania',
            'im' => 'I&M Bank Tanzania', 'icb' => 'International Commercial Bank Tanzania', 'kcb' => 'KCB Bank Tanzania', 'letshego' => 'Letshego Faidika Bank Tanzania', 'maendeleo' => 'Maendeleo Bank',
            'mkombozi' => 'Mkombozi Commercial Bank', 'mwalimu' => 'Mwalimu Commercial Bank', 'mwanga' => 'Mwanga Hakika Bank', 'nbc' => 'National Bank of Commerce (NBC)', 'ncba' => 'NCBA Bank Tanzania',
            'nmb' => 'NMB Bank', 'pbz' => "People's Bank of Zanzibar (PBZ)", 'stanbic' => 'Stanbic Bank Tanzania', 'stanchart' => 'Standard Chartered Bank Tanzania', 'tcb' => 'Tanzania Commercial Bank (TCB)',
            'uchumi' => 'Uchumi Commercial Bank', 'uba' => 'United Bank for Africa Tanzania (UBA)',
        ],
        'Microfinance banks' => [
            'finca' => 'FINCA Microfinance Bank Tanzania', 'lolc' => 'LOLC Tanzania Microfinance Bank', 'radiance' => 'Radiance Microfinance Bank', 'selcom' => 'Selcom Microfinance Bank Tanzania', 'visionfund' => 'VisionFund Tanzania Microfinance Bank',
        ],
        'Community banks' => ['mucoba' => 'Mucoba Bank', 'tandahimba' => 'Tandahimba Community Bank'],
        'Development banks' => ['tadb' => 'Tanzania Agricultural Development Bank (TADB)', 'tib' => 'TIB Development Bank'],
    ],

    'networks' => [
        'mpesa' => ['name' => 'M-Pesa (Vodacom)', 'starts' => ['74', '75', '76', '79']],
        'mixx' => ['name' => 'Mixx by Yas (Tigo Pesa)', 'starts' => ['65', '67', '71', '77']],
        'airtel' => ['name' => 'Airtel Money', 'starts' => ['68', '69', '78']],
        'halopesa' => ['name' => 'HaloPesa (Halotel)', 'starts' => ['61', '62']],
        'tpesa' => ['name' => 'T-Pesa (TTCL)', 'starts' => ['73']],
        'azampesa' => ['name' => 'AzamPesa', 'starts' => []],
    ],
];
