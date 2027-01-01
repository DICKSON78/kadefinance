/**
 * Checks Swahili on the computer itself. There is no free grammar checker for the language, so this knows two things:
 * words (a list, and how verbs and nouns are built from it) and the mistakes that are made most in office letters.
 */
const SUBJECTS = 'nina|na|ninge|ni|una|unge|u|ana|ange|a|tuna|tunge|tu|mna|mnge|m|wana|wange|wa|ina|inge|i|lina|linge|li|yana|yange|ya|kina|kinge|ki|vina|vinge|vi|zina|zinge|zi|kuna|ku|pana|pa|muna|mu';
const TENSES = 'na|li|ta|me|ki|ka|nge|ngali|ngeli|ja|si|hu|taka|sipo|mesha|lisha|kisha|metoka|nalo';
const RELATIVES = 'ye|o|cho|vyo|lo|yo|zo|po|ko|mo|ni';
const OBJECTS = 'ni|ku|mw|mu|m|tu|wa|u|i|li|ya|ki|vi|zi|ji|pa|ku';
const ENDINGS = [
    [/(?:li|le)?wa$/, 'a'], [/shwa$/, 'sha'], [/iwa$/, 'a'], [/ewa$/, 'a'], [/liwa$/, 'a'], [/lewa$/, 'a'], [/ia$/, 'a'], [/ea$/, 'a'], [/lia$/, 'a'], [/lea$/, 'a'], [/isha$/, 'a'], [/esha$/, 'a'], [/ika$/, 'a'], [/eka$/, 'a'], [/ana$/, 'a'], [/iana$/, 'a'], [/eana$/, 'a'],
    [/iwa$/, 'i'], [/ishwa$/, 'a'], [/eshwa$/, 'a'], [/ishia$/, 'isha'], [/sha$/, 'ka'], [/za$/, 'a'], [/e$/, 'a'], [/i$/, 'a'], [/eni$/, 'a'], [/ni$/, ''], [/eni$/, 'e'], [/po$/, ''], [/ye$/, ''], [/cho$/, ''], [/vyo$/, ''], [/zo$/, ''], [/lo$/, ''], [/yo$/, ''], [/o$/, ''], [/je$/, ''],
];
/** Words of every day that the list does not have. */
const MORE = 'na ni si au ama kama bila katika kwenye hadi mpaka kisha pia tu sana hivyo hii hizi huu hao hawa hili haya hiki hivi huyu huo hiyo hizo hilo hicho hapo hapa huko huku humo yangu yako yake yetu yenu yao langu lako lake letu lenu lao wangu wako wake wetu wenu wao changu chako chake chetu chao vyangu vyako vyake vyetu vyao zangu zako zake zetu zenu zao kwangu kwako kwake kwetu kwenu kwao lenye chenye vyenye yenye zenye wenye mwenye penye wote yote zote lote chote vyote pote kote wowote yoyote zozote lolote chochote vyovyote popote kila kompyuta intaneti kiambatanisho viambatanisho mtandao rejesho barua pepe mkopo mikopo marejesho akaunti taasisi wakala bima kidijitali kielektroniki mfumo mifumo programu data ofisini idarani bi bw ndg mh dkt yah slp tsh tzs shilingi jumatatu jumanne jumatano alhamisi ijumaa jumamosi jumapili januari februari machi aprili mei juni julai agosti septemba oktoba novemba desemba tanzania dodoma arusha mwanza zanzibar'.split(' ');

/** What is often written, and how it should be. The first bracket of a rule is kept. */
const HABITS = [
    [/\bkwaajili\b/gi, 'kwa ajili', 'Yaandikwa kwa maneno mawili.'], [/\bkwajili\b/gi, 'kwa ajili', 'Yaandikwa kwa maneno mawili.'], [/\bkwa ajiri\b/gi, 'kwa ajili', 'Ni “ajili”, si “ajiri” (kuajiri ni kumpa mtu kazi).'], [/\bkwasababu\b/gi, 'kwa sababu', 'Yaandikwa kwa maneno mawili.'], [/\bkwakuwa\b/gi, 'kwa kuwa', 'Yaandikwa kwa maneno mawili.'],
    [/\bkwamba kwamba\b/gi, 'kwamba', 'Neno limerudiwa.'], [/\bnamna gani\b/gi, null, ''], [/\bilikwamba\b/gi, 'ili kwamba', 'Yaandikwa kwa maneno mawili.'], [/\bhatahivyo\b/gi, 'hata hivyo', 'Yaandikwa kwa maneno mawili.'], [/\bhivohivo\b/gi, 'hivyo hivyo', 'Yaandikwa “hivyo hivyo”.'], [/\bhivo\b/gi, 'hivyo', 'Yaandikwa “hivyo”.'], [/\bivo\b/gi, 'hivyo', 'Yaandikwa “hivyo”.'],
    [/\btafadhari\b/gi, 'tafadhali', 'Yaandikwa kwa “l”.'], [/\btafazali\b/gi, 'tafadhali', 'Yaandikwa kwa “dh”.'], [/\bkaratasi\b(?=\s+hicho)/gi, null, ''], [/\bhusiana na somo\b/gi, 'husika na somo', 'Katika barua rasmi: “Tafadhali husika na somo tajwa hapo juu.”'], [/\bsomo tajwa hapojuu\b/gi, 'somo tajwa hapo juu', 'Yaandikwa kwa maneno mawili.'], [/\bhapojuu\b/gi, 'hapo juu', 'Yaandikwa kwa maneno mawili.'],
    [/\bsabab\b/gi, 'sababu', 'Herufi imepungua.'], [/\bsahii\b/gi, 'sahihi', 'Yaandikwa “sahihi”.'], [/\bruksa\b/gi, 'ruhusa', 'Yaandikwa “ruhusa”.'], [/\blikizo\b/gi, 'likizo', ''], [/\bmaombii\b/gi, 'maombi', 'Herufi imezidi.'], [/\bnashukuruni\b/gi, 'nawashukuru', 'Yaandikwa “nawashukuru”.'],
    [/\bnyinyi\b/gi, 'ninyi', 'Katika maandishi rasmi: “ninyi”.'], [/\bxx?a+na\b/gi, 'sana', 'Yaandikwa “sana”.'], [/\bxasa\b/gi, 'sasa', 'Yaandikwa “sasa”.'], [/\bcjui\b/gi, 'sijui', 'Yaandikwa “sijui”.'], [/\bm2\b/g, 'mtu', 'Andika neno zima.'], [/\bwa2\b/g, 'watu', 'Andika neno zima.'], [/\bk2\b/g, 'kitu', 'Andika neno zima.'], [/\bvi2\b/g, 'vitu', 'Andika neno zima.'],
    [/\bhawana budi kwamba\b/gi, 'hawana budi', 'Neno “kwamba” halihitajiki.'], [/\bmara nyingi zaidi sana\b/gi, 'mara nyingi zaidi', 'Neno “sana” halihitajiki.'], [/\bbaina ya\b(?=.{1,40}\bna\b)/gi, null, ''], [/\bmiongoni wa\b/gi, 'miongoni mwa', 'Ni “miongoni mwa”.'], [/\bkatika ya\b/gi, 'katika', 'Neno “ya” halihitajiki.'], [/\bkwenye ya\b/gi, 'kwenye', 'Neno “ya” halihitajiki.'],
    // Which word goes with which kind of noun.
    [/\b(barua|karatasi|fomu|ofisi|idara|taarifa|ripoti|nyaraka|hati|picha|kazi|fedha|siku|nyumba|sababu|huduma)\s+(hiki|huu|hili|huyu)\b/gi, (found, noun) => `${noun} hii`, 'Neno hili ni la ngeli ya I-ZI: “hii” kwa moja, “hizi” kwa nyingi.'],
    [/\b(ombi|jina|jambo|tatizo|lengo|gari|neno|shirika|jengo|agizo|azimio|kosa)\s+(hii|hiki|huu|huyu)\b/gi, (found, noun) => `${noun} hili`, 'Neno hili ni la ngeli ya LI-YA: “hili”.'], [/\b(maombi|majina|mambo|matatizo|malengo|magari|maneno|mashirika|maagizo|maazimio|makosa|malipo|maelezo|matumizi|marejesho)\s+(hizi|hii|hivi|haya haya|hawa)\b/gi, (found, noun) => `${noun} haya`, 'Neno hili ni la ngeli ya LI-YA kwa wingi: “haya”.'],
    [/\b(kikao|kitu|kifaa|kiambatanisho|kitabu|kiasi|kipindi|kituo|cheti|chombo|kikundi|kitengo)\s+(hii|hili|huu|huyu)\b/gi, (found, noun) => `${noun} hiki`, 'Neno hili ni la ngeli ya KI-VI: “hiki”.'], [/\b(vikao|vitu|vifaa|viambatanisho|vitabu|vituo|vyeti|vyombo|vikundi|vitengo)\s+(hizi|haya|hawa|hii)\b/gi, (found, noun) => `${noun} hivi`, 'Neno hili ni la ngeli ya KI-VI kwa wingi: “hivi”.'],
    [/\b(mkataba|mkutano|mfumo|mpango|mradi|mkopo|mwezi|mwaka|mshahara|mtandao|muda|uamuzi|utaratibu)\s+(hii|hili|hiki|huyu)\b/gi, (found, noun) => `${noun} huu`, 'Neno hili ni la ngeli ya U-I: “huu”.'], [/\b(mikataba|mikutano|mifumo|mipango|miradi|mikopo|miezi|miaka|mishahara)\s+(hizi|haya|hivi|hawa)\b/gi, (found, noun) => `${noun} hii`, 'Neno hili ni la ngeli ya U-I kwa wingi: “hii”.'],
    [/\b(mfanyakazi|mtu|mteja|mwanachama|mkurugenzi|meneja|mhasibu|mwalimu|kiongozi)\s+(hii|hiki|hili|huu)\b/gi, (found, noun) => `${noun} huyu`, 'Kwa watu: “huyu”.'], [/\b(wafanyakazi|watu|wateja|wanachama|wakurugenzi|mameneja|wahasibu|viongozi)\s+(hizi|haya|hivi|hii)\b/gi, (found, noun) => `${noun} hawa`, 'Kwa watu wengi: “hawa”.'],
    [/\b(kiasi|kikao|kifaa|kitabu|kipindi|kituo|cheti|kiambatanisho)\s+ya\b/gi, (found, noun) => `${noun} cha`, 'Neno la ngeli ya KI-VI hufuatwa na “cha”.'], [/\b(vikao|vifaa|vitabu|vituo|vyeti|viambatanisho)\s+(ya|za)\b/gi, (found, noun) => `${noun} vya`, 'Wingi wa KI-VI hufuatwa na “vya”.'], [/\b(ombi|jina|lengo|tatizo|jengo|azimio)\s+(ya|la la|cha)\b/gi, (found, noun) => `${noun} la`, 'Neno la ngeli ya LI-YA hufuatwa na “la”.'],
    [/\b(mkataba|mkutano|mfumo|mpango|mradi|mkopo|mwezi|mwaka|mshahara)\s+(ya|cha|la)\b/gi, (found, noun) => `${noun} wa`, 'Neno hili hufuatwa na “wa”.'], [/\b(mikataba|mikutano|mifumo|mipango|miradi|mikopo|miezi|miaka|mishahara)\s+(za|wa|vya)\b/gi, (found, noun) => `${noun} ya`, 'Neno hili hufuatwa na “ya”.'],
];

export class Swahili {
    constructor(list) {
        this.words = new Set(list.split('\n').filter(word => word && ! word.startsWith('#')));
        MORE.forEach(word => this.words.add(word));
        // What can follow a person and a time: the verbs are in the list with "ku" before them, and often with "ana" and the like.
        this.verbs = new Set(['wa', 'la', 'ja', 'pa', 'nywa', 'fa', 'na', 'leta', 'enda', 'isha', 'peleka', 'ambatanisha', 'kubali', 'hifadhi', 'jibu', 'subiri', 'shukuru', 'sajili', 'rudi', 'jaribu', 'fikiri', 'samehe', 'hitaji', 'ruhusu', 'thibitisha', 'idhinisha']);
        for (const word of this.words) {
            const stem = word.match(/^(?:ku|kw)([a-z]{3,}[aiu])$/)?.[1] ?? word.match(/^(?:ana|wana|ali|wali|ata|wata|ina|ili)([a-z]{4,}[aiu])$/)?.[1];
            if (stem) { this.verbs.add(stem); }
        }
    }

    knows(word) {
        const low = word.toLowerCase().replace(/[’‘]/g, "'");
        if (this.words.has(low) || low.split('-').every(part => this.words.has(part))) { return true; }
        // A noun with its place at the end: ofisini, kazini.
        if (low.endsWith('ni') && this.words.has(low.slice(0, -2))) { return true; }
        if (low.endsWith('je') && this.words.has(low.slice(0, -2))) { return true; }

        return this.isVerb(low);
    }

    isVerb(low) {
        // Every way of taking the beginning off is tried, as the same letters may be part of the verb itself.
        // Who does it comes first; only "hu" and the order without a person ("andika", "msiandike") stand alone.
        const starts = new Set();
        const take = (rest, parts, isOpen) => {
            if (isOpen) { starts.add(rest); }
            if (! parts.length) { return; }
            if (isOpen) { take(rest, parts.slice(1), true); }
            parts[0].split('|').forEach(part => { if (rest.startsWith(part) && rest.length - part.length > 1) { take(rest.slice(part.length), parts.slice(1), true); } });
        };
        take(low, [SUBJECTS, TENSES, RELATIVES, OBJECTS], false);
        const no = low.match(/^(ha|si|hu|hai|hazi|haku)(.{3,})$/);
        if (no) { take(no[2], [SUBJECTS, TENSES, RELATIVES, OBJECTS], true); take(no[2], [TENSES, RELATIVES, OBJECTS], true); }

        return [...starts].some(stem => this.isStem(stem)) || (low.length > 3 && this.isStem(low));
    }

    isStem(stem, deep = 0) {
        if (stem.length < (deep ? 3 : 2)) { return false; }
        if (this.verbs.has(stem)) { return true; }

        return deep < 2 && ENDINGS.some(([end, instead]) => end.test(stem) && this.isStem(stem.replace(end, instead), deep + 1));
    }

    /** The nearest words of the list: one letter more, less, other, or two that changed places. */
    near(word) {
        const low = word.toLowerCase();
        const found = new Set();
        const letters = 'abcdefghijklmnoprstuvwyz';
        for (let at = 0; at <= low.length; at++) {
            const [before, after] = [low.slice(0, at), low.slice(at)];
            if (after) { found.add(before + after.slice(1)); }
            if (after.length > 1) { found.add(before + after[1] + after[0] + after.slice(2)); }
            for (const letter of letters) { found.add(before + letter + after); if (after) { found.add(before + letter + after.slice(1)); } }
        }
        found.add(low.replace(/r/g, 'l')); found.add(low.replace(/l/g, 'r')); found.add(low.replace(/z/g, 'dh')); found.add(low.replace(/s/g, 'sh')); found.add(low.replace(/s/g, 'th'));
        const good = [...found].filter(one => one !== low && one.length > 1 && this.words.has(one));
        // A letter left out is the usual slip.
        const score = one => (one.length > low.length ? 0 : one.length === low.length ? .25 : 1) + (one[0] === low[0] ? 0 : 1) + (one.at(-1) === low.at(-1) ? 0 : .5);

        return good.sort((one, two) => score(one) - score(two)).slice(0, 4).map(one => sameCase(word, one));
    }

    /** @returns {{start: number, end: number, kind: string, message: string, fixes: string[]}[]} */
    check(text) {
        const found = [];
        const add = (start, end, kind, message, fixes) => { if (! found.some(one => start < one.end && end > one.start)) { found.push({ start, end, kind, message, fixes }); } };
        for (const [rule, right, why] of HABITS) {
            if (right === null || why === '') { continue; }
            for (const match of text.matchAll(rule)) {
                const fix = sameCase(match[0], typeof right === 'function' ? right(...match) : right);
                if (fix.toLowerCase() !== match[0].toLowerCase()) { add(match.index, match.index + match[0].length, 'grammar', why, [fix]); }
            }
        }
        common(text, 'sw').forEach(one => add(one.start, one.end, one.kind, one.message, one.fixes));
        for (const match of text.matchAll(/[A-Za-z][A-Za-z'’-]*[A-Za-z]/g)) {
            const word = match[0];
            const before = text.slice(0, match.index);
            // Names, short forms and codes are not spelling mistakes: a capital in the middle of a sentence, or all capitals.
            const isName = /^[A-Z]/.test(word) && ! /(^|[.!?:]\s+|\n\s*)$/.test(before);
            if (/^[A-Z]{2,}$/.test(word) || isName || /[0-9@/._]$/.test(before) || /^[@/_0-9]/.test(text.slice(match.index + word.length)) || this.knows(word)) { continue; }
            add(match.index, match.index + word.length, 'spelling', `“${word}” halipo kwenye orodha ya maneno. Hakiki tahajia.`, this.near(word));
        }

        return found.sort((one, two) => one.start - two.start);
    }

    /** How much of a text this list knows, to tell which language it is. */
    share(text) {
        const words = text.match(/[A-Za-z']{2,}/g) ?? [];

        return words.length ? words.filter(word => this.words.has(word.toLowerCase())).length / words.length : 0;
    }
}

const sameCase = (like, word) => /^[A-Z]{2,}/.test(like) && like === like.toUpperCase() ? word.toUpperCase() : /^[A-Z]/.test(like) ? word[0].toUpperCase() + word.slice(1) : word;

/** Mistakes that are the same in every language: spaces, doubled words, and a sentence without a capital. */
export function common(text, language = 'en') {
    const say = (en, sw) => language === 'sw' ? sw : en;
    const found = [];
    const each = (rule, kind, message, fix) => { for (const match of text.matchAll(rule)) { const at = match.index + (match[1]?.length ?? 0); const words = match[2] ?? match[0]; found.push({ start: at, end: at + words.length, kind, message, fixes: [fix(words)] }); } };
    each(/()(\b(\p{L}{2,})\s+\3\b)/giu, 'grammar', say('The word is there twice.', 'Neno limerudiwa.'), words => words.split(/\s+/)[0]);
    each(/(\S)( {2,})(?=\S)/gu, 'punctuation', say('More than one space.', 'Nafasi zimezidi.'), () => ' ');
    each(/(\S)(\s+)(?=[,;:!?](?:\s|$))/gu, 'punctuation', say('No space before this mark.', 'Hakuna nafasi kabla ya alama hii.'), () => '');
    each(/(\p{L})([,;])(?=\p{L})/gu, 'punctuation', say('A space comes after this mark.', 'Nafasi inahitajika baada ya alama hii.'), mark => `${mark} `);
    each(/(\p{Ll}{2,}[.!?]\s+)(\p{Ll})(?=\p{L})/gu, 'grammar', say('A sentence begins with a capital.', 'Sentensi huanza kwa herufi kubwa.'), letter => letter.toUpperCase());

    // Swahili doubles some words on purpose: polepole is one word, but sana sana and kila kila are not mistakes of the same kind.
    return language === 'sw' ? found.filter(one => ! /^(sana|haraka|mbalimbali|kidogo|pole|mara|hivyo|moja|mbili|tatu|hapo|huyo|huo|hiyo|yule|ile|hao)\s/i.test(text.slice(one.start, one.end))) : found;
}
