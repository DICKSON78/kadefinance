// A picture of a person: chosen from a file, or taken with the camera (resources/views/components/photo-field.blade.php).
export default () => ({
    preview: null, kept: '', open: false, stream: null,
    hasCamera: Boolean(navigator.mediaDevices?.getUserMedia),
    get shown() { return this.preview ?? (this.kept || null); },
    init() {
        this.kept = this.$root.dataset.url ?? '';
        new MutationObserver(() => { this.kept = this.$root.dataset.url ?? ''; this.drop(); }).observe(this.$root, { attributes: true, attributeFilter: ['data-url'] });
    },
    chosen() { const file = this.$refs.file.files[0]; this.preview = file ? URL.createObjectURL(file) : null; },
    drop() { this.$refs.file.value = ''; this.preview = null; },
    async start() {
        try {
            this.stream = await navigator.mediaDevices.getUserMedia({ video: { width: 1280, height: 960 } });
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
            const files = new DataTransfer();
            files.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' }));
            this.$refs.file.files = files.files;
            this.$refs.file.dispatchEvent(new Event('change', { bubbles: true }));
            this.stop();
        }, 'image/jpeg', 0.9);
    },
});
