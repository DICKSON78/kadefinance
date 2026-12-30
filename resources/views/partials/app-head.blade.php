{{-- What lets the browser install FedhaDesk as an app. The offer may come before the scripts are read, so it is caught here. --}}
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#1B3A39">
<link rel="apple-touch-icon" href="/images/app/icon-apple-180.png">
<script>
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        window.installOffer = event;
        window.dispatchEvent(new Event('install-offer'));
    });
</script>
