<?php

namespace App\Services;

use App\Models\Group;
use App\Support\VicobaRules;

/**
 * The papers a group needs to register as a community microfinance group. What a constitution must hold is the
 * First Schedule of GN 678 of 2019; what goes with the application is regulation 8 and its Forms No. 1 and 2.
 */
class VicobaPapers
{
    /** Part => its name in Swahili, for the members, and what the regulations call it. */
    public const SECTIONS = [
        'name' => ['Jina, anwani na mawasiliano', 'Name, physical address and contacts'],
        'area' => ['Mahali pa shughuli na eneo la kazi', 'Place of business and area of operation'],
        'objectives' => ['Malengo ya kikundi', 'Objectives of the group'],
        'membership' => ['Uanachama', 'Membership'],
        'governance' => ['Uongozi', 'Governance'],
        'meetings' => ['Mikutano', 'Meetings'],
        'proceedings' => ['Uendeshaji wa mikutano', 'Proceedings of the meeting'],
        'operations' => ['Hisa, michango na mikopo', 'Operations'],
        'surplus' => ['Mgawo wa faida', 'Distribution of surplus'],
        'records' => ['Kumbukumbu na taarifa', 'Reporting and record keeping'],
        'complaints' => ['Malalamiko na migogoro', 'Complaints and dispute handling'],
        'dissolution' => ['Kuvunjwa kwa kikundi', 'Dissolution'],
        'amendments' => ['Kubadilisha katiba', 'Review and amendments'],
    ];

    /** @return array<string, array{title: string, law: string, text: string, own: bool}> Made from the group's rules where it has not written its own words. */
    public function constitution(Group $group): array
    {
        $texts = $this->fromRules($group);

        return collect(self::SECTIONS)->map(fn (array $names, string $key) => [
            'title' => $names[0], 'law' => $names[1], 'own' => filled($group->constitution[$key] ?? null), 'text' => $group->constitution[$key] ?? $texts[$key],
        ])->all();
    }

    /** @return list<array{label: string, ok: ?bool, detail: string, url: ?string}> ok is null when only the group itself can tell. */
    public function registration(Group $group): array
    {
        $profile = $group->council_profile ?? [];
        $members = $group->vicobaMembers()->where('is_active', true)->get(['id', 'role']);
        $count = $members->count();
        [$least, $most] = VicobaRules::MEMBERS;
        $leaders = array_diff(GroupReadiness::LEADERS, $members->pluck('role')->all());
        $hasController = app(VicobaControl::class)->person($group) !== null;
        $clients = $group->vicobaMembers()->with('client')->where('is_active', true)->get()->pluck('client')->filter();
        $young = $clients->filter(fn ($client) => $client->date_of_birth && $client->date_of_birth->age < VicobaRules::ADULT)->count();
        $ageless = $clients->whereNull('date_of_birth')->count();
        $unsigned = $clients->reject(fn ($client) => (bool) $client->consent_shared)->count();
        $hasAccount = filled($profile['bank_account_no'] ?? null) || (float) $group->bank_money > 0 || (float) $group->mobile_money > 0;

        return [
            ['label' => 'Between '.$least.' and '.$most.' members', 'ok' => $count >= $least && $count <= $most, 'detail' => $count.' active members now', 'url' => route('vicoba.members.add', $group)],
            ['label' => 'Every member is '.VicobaRules::ADULT.' years old or more', 'ok' => $young > 0 ? false : ($ageless > 0 ? null : true), 'detail' => $young > 0 ? $young.' are younger' : ($ageless > 0 ? 'Date of birth not written for '.$ageless : 'All of them'), 'url' => route('vicoba.members', ['group' => $group->id])],
            ['label' => 'Every member signed the consent to share credit information (regulation 27)', 'ok' => $unsigned === 0 && $clients->isNotEmpty(), 'detail' => $unsigned > 0 ? 'Print the form; '.$unsigned.' have not signed' : 'All of them', 'url' => route('vicoba.paper', [$group, 'consent'])],
            ['label' => 'Name with the words “Community Microfinance Group”, and without “bank”', 'ok' => ! str_contains(strtolower($group->name), 'bank'), 'detail' => $this->legalName($group), 'url' => null],
            ['label' => 'Chairperson, secretary and treasurer proposed', 'ok' => $leaders === [], 'detail' => $leaders === [] ? 'All three are chosen' : 'Still to choose: '.implode(', ', $leaders), 'url' => route('vicoba.leaders', ['group' => $group->id])],
            ['label' => 'Two copies of the constitution, signed by all members', 'ok' => null, 'detail' => 'Print it and have everybody sign', 'url' => route('vicoba.paper', [$group, 'constitution'])],
            ['label' => 'Two copies of the minutes of the formation meetings, signed by all members', 'ok' => null, 'detail' => 'Kept by the secretary', 'url' => null],
            ['label' => 'Resolution to form the group (Form No. 1)', 'ok' => null, 'detail' => 'Print it with the names of the members', 'url' => route('vicoba.paper', [$group, 'resolution'])],
            ['label' => 'Application for registration (Form No. 2)', 'ok' => null, 'detail' => 'To the Bank of Tanzania or the council it chose', 'url' => route('vicoba.paper', [$group, 'application'])],
            ['label' => 'Proof that members paid their subscription', 'ok' => null, 'detail' => 'Passbooks or the cycle report', 'url' => route('vicoba.reports', $group)],
            ['label' => 'Letter of reference from the ward or village', 'ok' => null, 'detail' => 'From the ward or village office', 'url' => null],
            ['label' => 'Certificate of registration', 'ok' => filled($profile['registration_no'] ?? null), 'detail' => $profile['registration_no'] ?? 'Number not written yet', 'url' => route('vicoba.council.show', $group)],
            ['label' => 'Account at a bank or on a phone', 'ok' => $hasAccount, 'detail' => trim(($profile['bank_name'] ?? '').' '.($profile['bank_account_no'] ?? '')) ?: ($hasAccount ? 'Money is kept there' : 'Not written yet'), 'url' => route('vicoba.council.show', $group)],
            ['label' => 'A person for internal control, who holds no other post', 'ok' => $hasController ?: null, 'detail' => $hasController ? 'Chosen' : 'A member without a post, or somebody outside the group', 'url' => route('vicoba.control', ['group' => $group->id])],
        ];
    }

    public function legalName(Group $group): string
    {
        return str_contains(strtolower($group->name), 'community microfinance group') ? $group->name : $group->name.' Community Microfinance Group';
    }

    /** @return array<string, string> */
    private function fromRules(Group $group): array
    {
        $c = $group->config;
        $money = fn (mixed $amount): string => 'TZS '.number_format((float) $amount);
        $profile = $group->council_profile ?? [];
        $days = ['Saturday' => 'Jumamosi', 'Sunday' => 'Jumapili', 'Monday' => 'Jumatatu', 'Tuesday' => 'Jumanne', 'Wednesday' => 'Jumatano', 'Thursday' => 'Alhamisi', 'Friday' => 'Ijumaa'];
        $every = ['week' => 'kila wiki', '2weeks' => 'kila baada ya wiki mbili', 'month' => 'kila mwezi'][$c['meeting_every']] ?? 'kila wiki';
        $place = array_filter([$profile['ward'] ?? null ? 'Kata ya '.$profile['ward'] : null, $profile['council'] ?? null]) ?: ['________________'];
        $shares = match (true) {
            $c['max_shares'] > 0 && $c['min_shares'] > 0 => 'kati ya hisa '.$c['min_shares'].' na '.$c['max_shares'].' kwa kila mkutano',
            $c['max_shares'] > 0 => 'hisa zisizozidi '.$c['max_shares'].' kwa kila mkutano',
            default => 'idadi ya hisa anayoweza kwa kila mkutano',
        };
        $fines = collect([['name' => 'Kutohudhuria mkutano bila ruhusa', 'amount' => $c['fine_amount']], ['name' => 'Kuchelewa mkutano', 'amount' => $c['late_fine']], ...($c['other_fines'] ?? [])])
            ->filter(fn (array $fine) => (float) $fine['amount'] > 0)->map(fn (array $fine) => '- '.$fine['name'].': '.$money($fine['amount']))->implode("\n");

        return [
            'name' => 'Jina la kikundi ni '.$this->legalName($group).".\nAnwani: ".implode(', ', $place).".\nSimu: ________________",
            'area' => 'Kikundi kitafanya shughuli zake '.($c['meeting_place'] ? $c['meeting_place'] : '________________').', '.implode(', ', $place).'. Kikundi hakitafungua tawi wala kupokea akiba za watu wasio wanachama.',
            'objectives' => "a) Kuwawezesha wanachama kuweka akiba kwa njia ya hisa.\nb) Kuwapatia wanachama mikopo yenye masharti nafuu.\nc) Kusaidiana wakati wa shida kupitia mfuko wa jamii.\nd) Kujenga elimu ya fedha na kipato cha wanachama.",
            'membership' => 'Kikundi kitakuwa na wanachama wasiopungua '.VicobaRules::MEMBERS[0].' na wasiozidi '.VicobaRules::MEMBERS[1].".\na) Mwanachama mpya atakubaliwa na mkutano na atapewa nakala ya katiba.\nb) Kila mwanachama ana haki ya kuhudhuria, kupiga kura, kukopa na kuona vitabu vya kikundi.\nc) Kila mwanachama ana wajibu wa kununua hisa, kuchangia mfuko wa jamii, kurejesha mkopo na kulipa faini.\nd) Mwanachama anayetoka kabla ya mzunguko kuisha atalipwa thamani halisi ya hisa zake ya siku hiyo, isiyozidi alicholipia, baada ya kuondoa madeni yake, bila faida. Kama kikundi kimepata hasara, naye anabeba sehemu yake. Mwanachama akifariki, warithi wake watalipwa fedha zake.\ne) Mwanachama awe na umri wa miaka ".VicobaRules::ADULT." au zaidi, na asaini ridhaa ya kushirikisha taarifa zake za mikopo.\nf) Mwanachama anaweza kusimamishwa au kuondolewa kwa uamuzi wa mkutano baada ya kusikilizwa.",
            'governance' => 'Viongozi ni Mwenyekiti, Katibu, Mweka Hazina, wahesabu fedha na watunza funguo za sanduku. Watachaguliwa kwa kura na wanachama na kukaa madarakani kwa miezi '.$c['leader_months'].".\na) Mwenyekiti huongoza mikutano.\nb) Katibu hutunza kumbukumbu na mihtasari.\nc) Mweka Hazina hutunza sanduku la fedha.\nd) Wahesabu fedha huhesabu fedha mbele ya wanachama.\ne) Watunza funguo hutunza funguo tofauti, na sanduku hufunguliwa kwenye mkutano tu.\nf) Kikundi kitamteua mtu wa udhibiti wa ndani ambaye si kiongozi na hashiriki kuidhinisha mikopo wala kutunza fedha.\ng) Kiongozi anaweza kuondolewa kwa kura za wanachama wengi.",
            'meetings' => 'Mkutano wa kawaida utafanyika '.$every.' siku ya '.($days[$c['meeting_day']] ?? $c['meeting_day']).($c['meeting_time'] ? ' saa '.$c['meeting_time'] : '').($c['meeting_place'] ? ', '.$c['meeting_place'] : '').".\nMkutano maalumu unaweza kuitishwa na Mwenyekiti au na theluthi moja ya wanachama. Mkutano mkuu utafanyika mara moja kwa mwaka.",
            'proceedings' => "a) Taarifa ya mkutano maalumu itatolewa angalau siku saba kabla.\nb) Akidi ni zaidi ya nusu ya wanachama.\nc) Uamuzi hupitishwa kwa kura za wengi.\nd) Katibu ataandika agenda, mahudhurio, muhtasari na maazimio ya kila mkutano.\n".($fines !== '' ? "e) Faini:\n".$fines : ''),
            'operations' => 'a) Thamani ya hisa moja ni '.$money($c['share_value']).'. Mwanachama atanunua '.$shares.". Thamani ya hisa haitabadilika ndani ya mzunguko.\nb) Mchango wa mfuko wa jamii ni ".$money($c['social_fund_amount']).' kwa kila mkutano. Mfuko huu ni wa kusaidiana wakati wa shida'.((float) $c['emergency_max'] > 0 ? '. Mwanachama mwenye dharura anaweza kukopeshwa humo hadi '.$money($c['emergency_max']).' kwa wiki zisizozidi '.$c['emergency_weeks'].', na fedha hizo zinarudi kwenye mfuko huo' : ' na hautumiki kwa mikopo').".\nc) Mwanachama anaweza kukopa hadi mara ".rtrim(rtrim(number_format((float) $c['max_loan_multiple'], 1), '0'), '.').' ya thamani ya hisa zake'.($c['guarantors_needed'] > 0 ? ', akiwa na wadhamini '.$c['guarantors_needed'] : '').".\nd) Riba ni asilimia ".rtrim(rtrim(number_format((float) $c['interest_rate'], 2), '0'), '.').($c['interest_per'] === 'month' ? ' kwa mwezi' : ' ya mkopo').', na mkopo utarejeshwa ndani ya wiki '.$c['cycle_weeks'].", kabla ya mzunguko kuisha. Mwenye mkopo uliochelewa hapati mwingine.\ne) Kikundi kitakuwa na akaunti ya benki au ya simu kwa ajili ya fedha zake.",
            'surplus' => 'Mzunguko ni wa miezi '.$c['cycle_months'].'. Mwisho wa mzunguko mikopo yote itarejeshwa, kisha fedha za mfuko wa mikopo zitagawanywa kwa idadi ya hisa: kila mwanachama atapata thamani ya hisa zake pamoja na sehemu yake ya faida. Deni la mwanachama litakatwa kwenye hisa zake. '.($c['social_at_end'] === 'share' ? 'Mfuko wa jamii utagawanywa sawasawa kwa wanachama wote.' : 'Mfuko wa jamii hautagawanywa isipokuwa mkutano umeamua.'),
            'records' => "Kikundi kitatunza daftari la wanachama, mihtasari, daftari la hisa, mikopo, faini na mfuko wa jamii. Kila mwanachama ana haki ya kuviona.\nTaarifa ya kila robo mwaka itapelekwa Benki Kuu ya Tanzania au mamlaka iliyokasimiwa.",
            'complaints' => "a) Lalamiko litapelekwa kwanza kwa Katibu na kujibiwa ndani ya siku saba.\nb) Lisipotatuliwa litajadiliwa na mkutano.\nc) Asiyeridhika anaweza kupeleka lalamiko kwa mamlaka iliyokisajili kikundi.",
            'dissolution' => 'Kikundi kinaweza kuvunjwa kwa kura za theluthi mbili ya wanachama au kwa kufutiwa usajili. Madeni yatalipwa kwanza, kisha kilichobaki kitagawanywa kwa wanachama kwa kadiri ya hisa zao.',
            'amendments' => 'Katiba hii itapitiwa mwisho wa kila mzunguko. Mabadiliko yatapitishwa na theluthi mbili ya wanachama na kuandikwa.',
        ];
    }
}
