<?php

/*
|--------------------------------------------------------------------------
| Council loans to groups (the 10% of own-source revenue)
|--------------------------------------------------------------------------
| What councils ask of a group, as published. Each requirement on the
| readiness report names the sources below it rests on. An institution can
| change the two limits when its council works with others.
*/

return [
    'youth_min_age' => 18,
    'youth_max_age' => 45,
    'min_members' => 5,

    'categories' => [
        'women' => ['label' => 'Women', 'share' => 40],
        'youth' => ['label' => 'Youth', 'share' => 40],
        'disability' => ['label' => 'Persons with disabilities', 'share' => 20, 'min_members' => 2],
    ],

    'sources' => [
        'act' => [
            'label' => 'Local Government Finances Act, Cap. 290 R.E. 2023, s. 41',
            'url' => 'https://www.ocpd.go.tz/uploads/documents/sw-1788253893-CHAPTER%20290%20-THE%20LOCAL%20GOVERNMENT%20FINANCE%20ACT%20ANNUAL%20SUPPLEMENT%202025.doc%20%2023.pdf',
        ],
        'minister' => [
            'label' => 'Minister for regional administration, February 2021',
            'url' => 'https://fullshangweblog.co.tz/2021/02/27/serikali-yafanya-mabadiliko-muundo-wa-kanuni-za-mikopo-ya-asilimia-10/',
        ],
        'kahama' => [
            'label' => 'Kahama Municipal Council, November 2024',
            'url' => 'https://habarileo.co.tz/umri-wanaostahili-mkopo-wasogezwa-hadi-45/',
        ],
        'tanga_new' => [
            'label' => 'Tanga City Council on the new regulations',
            'url' => 'https://dailynews.co.tz/tanga-reopens-loan-window-with-3bn-for-women-youth/',
        ],
        'ansaf' => [
            'label' => 'ANSAF 2024, citing regulation 6(1)(f)',
            'url' => 'https://ansaf.or.tz/wp-content/uploads/2024/10/ANSAF-Status-of-the-10-LGAs-loans-to-WYPWDs.pdf',
        ],
        'repoa' => [
            'label' => 'REPOA policy brief 04/2026',
            'url' => 'https://repoa.or.tz/wp-content/uploads/2026/08/Experience-of-youth-in-applying-for-the-Councils-Economic-Empowerment-loans-_PB-04-Feb-2026.pdf',
        ],
        'tanga' => [
            'label' => 'Tanga City Council call, 2026/27',
            'url' => 'https://www.mwananchi.co.tz/mw/habari/biashara/wanawake-vijana-tanga-kunufaika-na-sh1-bilioni-5671892',
        ],
    ],
];
