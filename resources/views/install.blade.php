<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#17604a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <title>Installa {{ config('app.name') }}</title>
    <style>
        body { font-family: system-ui, -apple-system, Arial, sans-serif; color: #0f172a; background: #f8fafc; margin: 0; padding: 24px 16px; line-height: 1.5; }
        main { max-width: 28rem; margin: 0 auto; }
        .logo { width: 72px; height: 72px; border-radius: 16px; display: block; margin: 0 auto 12px; }
        h1 { font-size: 1.5rem; text-align: center; margin: 0 0 4px; }
        .lead { text-align: center; color: #334155; margin: 0 0 20px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; margin-bottom: 12px; }
        .card h2 { font-size: 1.05rem; margin: 0 0 8px; }
        ol { margin: 0; padding-left: 1.25rem; }
        .btn { display: block; width: 100%; min-height: 48px; border: 0; border-radius: 10px; font-size: 1.05rem; font-weight: 600; text-align: center; text-decoration: none; line-height: 48px; cursor: pointer; }
        .btn-primary { background: #17604a; color: #fff; margin-bottom: 12px; }
        .btn-secondary { background: #fff; color: #17604a; border: 1px solid #cbd5e1; }
        .ok { background: #f0fdf4; border-color: #bbf7d0; color: #14532d; text-align: center; font-weight: 600; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
<main>
    <img class="logo" src="/icons/icon-192.png" alt="">
    <h1>{{ config('app.name') }}</h1>
    <p class="lead">Installa l'app sul telefono per avere il tuo menu, il diario dei pasti e l'idratazione sempre a portata di mano.</p>

    <div id="installed" class="card ok" hidden>✓ L'app è già installata su questo dispositivo.</div>
    <button id="install" class="btn btn-primary" type="button" hidden>Installa l'app</button>

    <section id="ios" class="card" hidden>
        <h2>iPhone e iPad (Safari)</h2>
        <ol>
            <li>Tocca il pulsante <strong>Condividi</strong> (il quadrato con la freccia verso l'alto).</li>
            <li>Scegli <strong>Aggiungi alla schermata Home</strong>.</li>
            <li>Tocca <strong>Aggiungi</strong>.</li>
        </ol>
        <p>Se hai aperto il link da un'altra app, aprilo prima in Safari.</p>
    </section>

    <section id="android" class="card">
        <h2>Android (Chrome)</h2>
        <ol>
            <li>Tocca <strong>Installa l'app</strong> qui sopra, se compare.</li>
            <li>Altrimenti apri il menu <strong>⋮</strong> in alto a destra e scegli <strong>Installa app</strong> o <strong>Aggiungi a schermata Home</strong>.</li>
        </ol>
    </section>

    <a class="btn btn-secondary" href="/login">Accedi</a>
    <p class="lead" style="margin-top:12px;font-size:.9rem">Al primo accesso usa il link di invito ricevuto dalla tua nutrizionista.</p>
</main>
<script>
    (function () {
        var ua = navigator.userAgent;
        var isIos = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        var $ = function (id) { return document.getElementById(id); };
        if (standalone) { $('installed').hidden = false; $('android').hidden = true; return; }
        if (isIos) { $('ios').hidden = false; $('android').hidden = true; }
        // Il service worker è necessario perché il browser proponga l'installazione.
        if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});
        var deferred = null;
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferred = e;
            $('install').hidden = false;
        });
        $('install').addEventListener('click', function () {
            if (!deferred) return;
            deferred.prompt();
            deferred.userChoice.finally(function () { deferred = null; $('install').hidden = true; });
        });
        window.addEventListener('appinstalled', function () { $('install').hidden = true; $('installed').hidden = false; });
    })();
</script>
</body>
</html>
