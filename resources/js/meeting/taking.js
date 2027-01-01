import { all, canKeep, daysLeft, find, keepPage, PAGE, take } from './store';

/** Keeps the page and one group on this device. @throws with words for whoever pressed the button */
export async function takeGroup(url, token, pin, again) {
    if (pin.length < 6) { throw new Error('The PIN has at least 6 letters or numbers.'); }
    if (pin !== again) { throw new Error('The two PINs are not the same.'); }
    try {
        await keepPage();
        const answer = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
        if (! answer.ok || ! answer.headers.get('content-type')?.includes('json')) { throw new Error((await answer.json().catch(() => ({}))).message || 'The server did not give the group. Open this page again.'); }
        await take(await answer.json(), pin);
    } catch (error) {
        throw error instanceof TypeError ? new Error('There is no internet now. Do this before you leave.') : error;
    }
}

/** The button on the meeting page that takes the group to a place without internet. */
export const takeAway = (url, group) => ({
    pin: '', again: '', isBusy: false, isReady: false, problem: '', waiting: null,

    init() {
        this.waiting = find(group);
        if (! canKeep()) { this.problem = 'This browser cannot keep a meeting. Use a recent Chrome, Edge, Firefox or Safari over a secure address.'; }
    },
    get isWritten() { return ['draft', 'saved'].includes(this.waiting?.state); },

    async go() {
        this.problem = '';
        this.isBusy = true;
        try {
            await takeGroup(url, document.querySelector('meta[name="csrf-token"]').content, this.pin, this.again);
            this.waiting = find(group);
            this.isReady = true;
        } catch (error) {
            this.problem = error.message;
        } finally {
            this.isBusy = false;
        }
    },
});

/** The meetings of this institution that this device has not sent yet. */
export const keptMeetings = (institution) => ({
    page: PAGE, rows: [],
    init() { this.rows = all().filter((entry) => entry.institution === institution).map((entry) => ({ ...entry, left: daysLeft(entry) })); },
    say(row) { return { taken: `Ready to use without internet, for ${row.left} more ${row.left === 1 ? 'day' : 'days'}`, draft: 'Being written, not finished', saved: 'Recorded, not yet sent' }[row.state]; },
});
