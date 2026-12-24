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
    'youth_max_age' => 35,
    'min_members' => 5,

    'categories' => [
        'women' => ['label' => 'Women', 'share' => 40],
        'youth' => ['label' => 'Youth', 'share' => 40],
        'disability' => ['label' => 'Persons with disabilities', 'share' => 20],
    ],

    'sources' => [
        'act' => [
            'label' => 'Local Government Finances Act, s. 37A',
            'url' => 'https://tanzlii.org/akn/tz/act/1982/9/eng@2019-11-30',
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
