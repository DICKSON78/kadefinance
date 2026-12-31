// A picture of a person: chosen from a file, or taken with the camera (resources/views/components/photo-field.blade.php).
import { put, shrinkInput } from './shrink';

export default () => ({
    preview: null, kept: '', file: null, open: false, stream: null,
    hasCamera: Boolean(navigator.mediaDevices?.getUserMedia),
    get shown() { return this.preview ?? (this.kept || null); },
    init() {
        this.kept = this.$root.dataset.url ?? '';
        new MutationObserver(() => { this.kept = this.$root.dataset.url ?? ''; this.drop(); }).observe(this.$root, { attributes: true, attributeFilter: ['data-url'] });
    },
    async chosen() {
        const [file] = await shrinkInput(this.$refs.file);
        this.preview = file?.type.startsWith('image/') ? URL.createObjectURL(file) : null;
        this.file = file ? { name: file.name, url: this.preview ?? URL.createObjectURL(file), look: this.preview ? 'image' : (file.type === 'application/pdf' ? 'pdf' : 'file') } : null;
    },
    drop() { this.$refs.file.value = ''; this.preview = null; this.file = null; },
    async start() {
        try {
            this.stream = await navigator.mediaDevices.getUserMedia({ video: { width: 1920, height: 1440, facingMode: 'paper' in this.$root.dataset ? 'environment' : 'user' } });
            this.open = true;
            this.$refs.video.srcObject = this.stream;
        } catch { window.showToast('The camera could not be opened. Allow it in the browser, or choose a picture.', 'error'); }
    },
    stop() { this.stream?.getTracks().forEach(track => track.stop()); this.stream = null; this.open = false; },
    take() {
        const video = this.$refs.video;
        const canvas = Object.assign(document.createElement('canvas'), { width: video.videoWidth, height: video.videoHeight });
        canvas.getContext('2d').drawImage(video, 0, 0);
        canvas.toBlob((blob) => {
            put(this.$refs.file, [new File([blob], 'photo.jpg', { type: 'image/jpeg' })]);
            this.$refs.file.dispatchEvent(new Event('change', { bubbles: true }));
            this.stop();
        }, 'image/jpeg', 0.9);
    },
});
