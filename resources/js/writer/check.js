/** Spelling and grammar. Everything happens in this browser: the words of the office are sent to nobody. */
import { Swahili, common } from './swahili.js';

let english = null;
let swahili = null;

/** Harper is large, so it comes only when somebody asks for a check the first time. */
async function needEnglish() {
    if (! english) {
        const [{ LocalLinter, Dialect }, { slimBinary }] = await Promise.all([import('harper.js'), import('harper.js/slimBinary')]);
        const linter = new LocalLinter({ binary: slimBinary, dialect: Dialect.British });
        await linter.setup();
        await linter.importWords(['FedhaDesk', 'Tanzania', 'Dodoma', 'Arusha', 'Mwanza', 'Zanzibar', 'TZS', 'VICOBA', 'SACCOS', 'BRELA', 'NIDA', 'NSSF', 'PSSSF', 'WCF', 'HESLB', 'TRA', 'BoT', 'TIRA', 'Kiswahili', 'M-Pesa', 'Shilingi', 'Ndugu']);
        english = linter;
    }

    return english;
}

async function needSwahili() {
    swahili ??= new Swahili(await (await fetch(new URL('./sw.txt', import.meta.url))).text());

    return swahili;
}

const KINDS = { Spelling: 'spelling', Typo: 'spelling', Punctuation: 'punctuation', Formatting: 'punctuation', Style: 'style', Enhancement: 'style', Readability: 'style', WordChoice: 'style', Redundancy: 'style' };

async function inEnglish(text) {
    const linter = await needEnglish();
    const letters = [...text];
    // Harper counts whole signs, the browser counts halves of them.
    const place = at => letters.length === text.length ? at : letters.slice(0, at).join('').length;
    const found = (await linter.lint(text, { language: 'plaintext' })).map(one => {
        const span = one.span();
        const [start, end] = [place(span.start), place(span.end)];
        const words = text.slice(start, end);

        return { start, end, kind: KINDS[one.lint_kind()] ?? 'grammar', message: one.message(), fixes: one.suggestions().slice(0, 4).map(fix => fix.kind() === 1 ? '' : fix.kind() === 2 ? words + fix.get_replacement_text() : fix.get_replacement_text()) };
    });
    common(text).forEach(one => { if (! found.some(other => one.start < other.end && one.end > other.start)) { found.push(one); } });

    return found.sort((one, two) => one.start - two.start);
}

/**
 * @param {{text: string}[]} blocks
 * @param {'auto'|'en'|'sw'} language
 */
export async function check(blocks, language, said) {
    const words = language === 'en' ? null : await needSwahili();
    const all = [];
    for (const [at, block] of blocks.entries()) {
        if (! /\p{L}{2}/u.test(block.text)) { continue; }
        const tongue = language !== 'auto' ? language : words.share(block.text) >= .5 ? 'sw' : 'en';
        said?.(tongue, at, blocks.length);
        const found = tongue === 'sw' ? words.check(block.text) : await inEnglish(block.text);
        found.forEach(one => all.push({ ...one, block, tongue }));
        // The page stays alive while a long paper is read.
        if (at % 8 === 7) { await new Promise(go => setTimeout(go)); }
    }

    return all;
}
