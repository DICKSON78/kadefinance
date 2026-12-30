// The installed app: the worker that serves its files, and the buttons that offer to install it.
export default function install() {
    // The website shares this script but is not the app; only pages of the app carry the manifest.
    if (! document.querySelector('link[rel="manifest"]')) { return; }

    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    }

    const isInstalled = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const isApple = /iphone|ipad/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const buttons = () => document.querySelectorAll('[data-install]');
    const show = (can) => buttons().forEach((button) => { button.hidden = ! can; });

    // The head of the page keeps the browser's offer, which may come before this script.
    const offer = () => show(! isInstalled && (Boolean(window.installOffer) || isApple));
    window.addEventListener('install-offer', offer);
    window.addEventListener('appinstalled', () => { window.installOffer = null; show(false); });
    offer();

    buttons().forEach((button) => button.addEventListener('click', async () => {
        if (window.installOffer) {
            const asked = window.installOffer;
            window.installOffer = null; // An offer can be used once.
            try {
                await asked.prompt();
                await asked.userChoice;
            } catch {
                window.installOffer = asked; // The browser did not ask, so the offer still stands.
            }
            offer();
        } else if (isApple) {
            const how = 'Tap the Share button of the browser, then “Add to Home Screen”.';
            window.kfAlert ? window.kfAlert(how) : window.alert(how);
        }
    }));
}
