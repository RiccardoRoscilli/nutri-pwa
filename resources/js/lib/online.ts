import { ref } from 'vue';

// Stato di rete condiviso: senza rete si bloccano i salvataggi (nessun salvataggio offline simulato).
export const online = ref(typeof navigator === 'undefined' ? true : navigator.onLine);
if (typeof window !== 'undefined') {
    window.addEventListener('online', () => (online.value = true));
    window.addEventListener('offline', () => (online.value = false));
}

// Modifiche non salvate: usato dall'avviso di uscita e dall'aggiornamento del service worker.
export const dirtyForms = new Set<string>();
if (typeof window !== 'undefined') {
    window.addEventListener('beforeunload', (e) => {
        if (dirtyForms.size > 0) {
            e.preventDefault();
        }
    });
}
