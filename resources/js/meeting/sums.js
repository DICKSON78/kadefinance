// The rules of a meeting, the same as App\Services\VicobaMeetings. Money changes hands before the server hears of it,
// so what it would refuse has to be refused here first.
const cents = (amount) => Math.round((Number(amount) || 0) * 100) / 100;
const money = (amount) => cents(amount).toLocaleString('en-US');
const days = (from, to) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000);
const owes = (member) => cents(member.loans.reduce((sum, loan) => sum + loan.balance, 0));

/** How much of the loans should already have been paid on that day and was not. */
export function late(member, day) {
    return cents(member.loans.reduce((sum, loan) => sum + Math.max(0, Math.min(loan.total, loan.weekly * Math.max(0, Math.floor(days(loan.from, day) / 7))) - loan.paid), 0));
}

/** What the member is expected to bring: what is late and this week's part. */
export function dueNow(member, day) {
    return cents(member.loans.reduce((sum, loan) => sum + Math.min(loan.balance, late({ loans: [loan] }, day) + loan.weekly), 0));
}

/** The part of a payment that goes back to the social fund: the oldest loans are paid first. */
function toSocial(member, paid) {
    let left = cents(paid), social = 0;
    member.loans.forEach((loan) => {
        const part = Math.min(left, loan.balance);
        social += loan.social ? part : 0;
        left = cents(left - part);
    });

    return cents(social);
}

export function totals(pack, rows) {
    const sum = (key) => cents(Object.values(rows).reduce((total, row) => total + cents(row[key]), 0));
    const shares = cents(sum('shares') * pack.rules.share_value), repaid = sum('loan_repayment'), fines = sum('fine'), social = sum('social_fund'), lent = sum('loan_disbursed');
    const backToSocial = pack.members.reduce((total, member) => total + toSocial(member, rows[member.id]?.loan_repayment), 0);
    const came = cents(shares + repaid + fines + social);

    return { shares, repaid, fines, social, lent, came, box: cents(pack.box + came - lent), fund: cents(pack.fund + shares + repaid - backToSocial + (pack.rules.fines_to === 'loan_fund' ? fines : 0) - lent) };
}

/** Everything that stops this meeting from being saved, in words. */
export function problems(pack, form, today) {
    const { rules } = pack, found = [], day = form.meeting_date;
    if (! /^\d{4}-\d{2}-\d{2}$/.test(day || '')) { return ['Write the date of the meeting.']; }
    if (day > today) { found.push('The meeting date cannot be after today.'); }
    if (day < pack.from) { found.push(`The meeting cannot be before ${pack.from}: the cycle began later, or a later meeting is already recorded.`); }

    pack.members.forEach((member) => {
        const row = form.items[member.id] ?? {}, shares = Number(row.shares) || 0, repaid = cents(row.loan_repayment), lent = cents(row.loan_disbursed), owed = owes(member);
        const say = (text) => found.push(`${member.name}: ${text}`);
        if (['shares', 'social_fund', 'fine', 'loan_repayment', 'loan_disbursed'].some((key) => Number(row[key]) < 0)) { say('amounts cannot be negative.'); }
        if (! Number.isInteger(shares)) { say('shares are whole numbers.'); }
        if (shares > 0 && rules.max_shares > 0 && shares > rules.max_shares) { say(`at most ${rules.max_shares} shares at one meeting.`); }
        if (shares > 0 && shares < rules.min_shares) { say(`at least ${rules.min_shares} shares at a meeting.`); }
        if (repaid > owed) { say(`repaid ${money(repaid)}, but owes ${money(owed)}.`); }
        if (lent <= 0) { return; }

        if (['Absent', 'Excused'].includes(row.attendance)) { say('was not at the meeting, so no loan can be given.'); }
        const behind = cents(late(member, day) - repaid);
        if (behind > 0) { say(`is late with ${money(behind)} of an earlier loan. That is paid before a new loan is given.`); }
        const weeks = Math.max(0, Math.floor(days(day, pack.ends) / 7));
        if ((member.request?.weeks ?? 1) > weeks) { say(`the cycle ends on ${pack.ends}, and every loan must be paid by then: at most ${weeks} weeks are left.`); }
        if (member.request && ! member.request.stands) { say('a guarantor is no longer an active member with shares. Record the request again with others.'); }
        if (rules.needs_request && ! member.request) { say('this group lends only on a loan request that was agreed to.'); }
        if (rules.needs_request && member.request && lent > member.request.amount) { say(`${money(lent)} is more than the ${money(member.request.amount)} that was agreed to.`); }
        const most = cents((member.shares + shares * rules.share_value) * rules.multiple), all = cents(owed - repaid + lent);
        if (rules.multiple > 0 && all > most) { say(`loans of ${money(all)} are more than ${rules.multiple} times the shares (${money(most)}).`); }
    });

    const sum = totals(pack, form.items);
    if (sum.lent > 0 && sum.fund < 0) { found.push(`The loan fund is short by ${money(-sum.fund)} for these loans.`); }
    if (sum.lent > 0 && sum.box < 0) { found.push(`The money box is short by ${money(-sum.box)}.`); }

    return found;
}

export { cents, money, owes };
