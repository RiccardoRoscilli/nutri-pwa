import { ref } from 'vue';
import { dirtyForms } from './online';

export const updateReady = ref<ServiceWorker | null>(null);

export function registerServiceWorker(): void {
    if (!('serviceWorker' in navigator) || location.protocol === 'http:' && location.hostname !== 'localhost') return;
    navigator.serviceWorker.register('/sw.js', { scope: '/' }).then((reg) => {
        const check = (w: ServiceWorker | null) => {
            if (!w) return;
            w.addEventListener('statechange', () => {
                if (w.state === 'installed' && navigator.serviceWorker.controller) updateReady.value = w;
            });
        };
        if (reg.waiting && navigator.serviceWorker.controller) updateReady.value = reg.waiting;
        reg.addEventListener('updatefound', () => check(reg.installing));
    });
    let reloaded = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (!reloaded) {
            reloaded = true;
            location.reload();
        }
    });
}

/** Applica l'aggiornamento solo dopo conferma se ci sono modifiche non salvate. */
export function applyUpdate(): void {
    if (!updateReady.value) return;
    if (dirtyForms.size > 0 && !window.confirm('Ci sono modifiche non salvate che andranno perse. Aggiornare comunque?')) return;
    updateReady.value.postMessage({ type: 'SKIP_WAITING' });
}

// Installazione: Android (beforeinstallprompt) e istruzioni contestuali per iOS.
export const installPrompt = ref<any>(null);
if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        installPrompt.value = e;
    });
}
export const isIos = typeof navigator !== 'undefined' && /iphone|ipad|ipod/i.test(navigator.userAgent);
export const isStandalone = typeof window !== 'undefined' && (window.matchMedia('(display-mode: standalone)').matches || (navigator as any).standalone === true);
