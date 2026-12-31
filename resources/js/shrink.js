// A photo from a phone is often too large to send. Pictures are made smaller here, before they leave.
const LONGEST = 2000;
const HEAVY = 700 * 1024;

export async function shrink(file) {
    if (! /^image\/(jpeg|png|webp)$/.test(file.type) || file.size < HEAVY) { return file; }
    try {
        const picture = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, LONGEST / Math.max(picture.width, picture.height));
        const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(picture.width * scale), height: Math.round(picture.height * scale) });
        const pen = canvas.getContext('2d');
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.drawImage(picture, 0, 0, canvas.width, canvas.height);
        const small = await new Promise(done => canvas.toBlob(done, 'image/jpeg', .85));

        return small && small.size < file.size ? new File([small], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch { return file; }
}

export function put(input, files) {
    const list = new DataTransfer();
    files.forEach(file => list.items.add(file));
    input.files = list.files;
}

export async function shrinkInput(input) {
    const files = [...input.files];
    const small = await Promise.all(files.map(shrink));
    if (small.some((file, i) => file !== files[i])) { put(input, small); }

    return small;
}

// Several papers at once: chosen, or dropped on the field (resources/views/components/paper-drop.blade.php).
export const paperDrop = () => ({
    files: [], over: false, busy: false,
    async chosen() {
        this.busy = true;
        this.show(await shrinkInput(this.$refs.file));
        this.busy = false;
    },
    show(files) {
        this.files.forEach(one => URL.revokeObjectURL(one.url));
        const most = Number(this.$root.dataset.most) * 1024;
        this.files = files.map(file => ({ name: file.name, isPicture: file.type.startsWith('image/'), look: file.type.startsWith('image/') ? 'image' : (file.type === 'application/pdf' ? 'pdf' : 'file'), url: URL.createObjectURL(file), big: most > 0 && file.size > most }));
        this.$refs.file.setCustomValidity(this.files.some(one => one.big) ? 'A file is too large.' : '');
    },
    remove(index) {
        const files = [...this.$refs.file.files].filter((_, i) => i !== index);
        put(this.$refs.file, files);
        this.show(files);
    },
    open(one) { if (one.look !== 'file') { window.lookAt(one.look, one.url, one.name); } },
});
