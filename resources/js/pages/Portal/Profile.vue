<script setup lang="ts">
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import PortalLayout from '@/layouts/PortalLayout.vue';
import { fmtDate, fmtTime } from '@/lib/format';
import { online } from '@/lib/online';
import { installPrompt, isIos, isStandalone } from '@/lib/pwa';

const props = defineProps<{ patient: any; preferences: any[]; mealTimes: any[]; device: any; withingsConfigured: boolean; vapidPublicKey: string | null; notifications: any[]; prescriptions: any[] }>();
const catLabels: Record<string, string> = { meals: 'Promemoria pasti', water: 'Promemoria acqua', weigh: 'Pesata programmata', menu: 'Nuovo menu disponibile', summary: 'Riepilogo e visite' };
const form = useForm({ timezone: props.patient.timezone, preferences: props.preferences.map((p) => ({ ...p })), meal_times: props.mealTimes.map((m) => ({ meal_key: m.meal_key, time: m.time })) });
const pushState = ref<string>(typeof Notification === 'undefined' ? 'unsupported' : Notification.permission);

// Il permesso del browser si chiede solo su gesto esplicito dell'utente.
const enablePush = async () => {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || typeof Notification === 'undefined') { pushState.value = 'unsupported'; return; }
    const perm = await Notification.requestPermission();
    pushState.value = perm;
    if (perm !== 'granted' || !props.vapidPublicKey) return;
    const reg = await navigator.serviceWorker.ready;
    const key = Uint8Array.from(atob(props.vapidPublicKey.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
    await fetch('/me/push-subscriptions', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? ''), Accept: 'application/json' }, body: JSON.stringify(sub.toJSON()) });
};
const install = async () => { await installPrompt.value?.prompt(); installPrompt.value = null; };
const confirm = (msg: string) => window.confirm(msg);
</script>

<template>
    <PortalLayout title="Profilo">
        <template #header><header class="px-4 pb-2 pt-4"><h1 class="text-2xl font-bold">{{ props.patient.first_name }} {{ props.patient.last_name }}</h1><p class="muted">{{ props.patient.email }}</p></header></template>

        <section v-if="!isStandalone" class="card space-y-2">
            <h2 class="font-semibold">Installa l'app</h2>
            <button v-if="installPrompt" class="btn-primary" @click="install">Aggiungi alla schermata Home</button>
            <p v-else-if="isIos">Su iPhone: tocca <strong>Condividi</strong> in Safari e poi <strong>Aggiungi alla schermata Home</strong>. È necessario anche per ricevere le notifiche.</p>
            <p v-else class="muted">Dal menu del browser scegli "Installa app" o "Aggiungi a schermata Home".</p>
        </section>

        <section id="notifiche" class="card space-y-2">
            <div class="flex items-center justify-between"><h2 class="font-semibold">Notifiche</h2>
                <button v-if="props.notifications.some((n) => !n.read_at)" class="btn-secondary !min-h-9 !py-1" @click="router.post('/me/notifications/read', {}, { preserveScroll: true })">Segna come lette</button></div>
            <ul class="space-y-1">
                <li v-for="n in props.notifications" :key="n.id" :class="!n.read_at && 'font-semibold'">{{ n.title }} <span class="muted">· {{ fmtDate(n.created_at) }} {{ fmtTime(n.created_at) }}</span></li>
                <li v-if="!props.notifications.length" class="muted">Nessuna notifica.</li>
            </ul>
        </section>

        <form class="card space-y-3" @submit.prevent="form.put('/me/notification-preferences', { preserveScroll: true })">
            <h2 class="font-semibold">Promemoria</h2>
            <p class="muted">Le notifiche push sul telefono non contengono dati sanitari e la consegna non è garantita.
                Stato permesso: <strong>{{ pushState === 'granted' ? 'concesso' : pushState === 'denied' ? 'negato' : pushState === 'unsupported' ? 'non supportato (usa il centro notifiche qui sopra)' : 'non richiesto' }}</strong></p>
            <button v-if="pushState === 'default'" type="button" class="btn-secondary" @click="enablePush">Attiva le notifiche su questo dispositivo</button>
            <div v-for="p in form.preferences" :key="p.category" class="rounded-lg border border-slate-200 p-3">
                <label class="flex min-h-11 items-center gap-2 font-medium"><input v-model="p.enabled" type="checkbox" class="h-5 w-5" /> {{ catLabels[p.category] }}</label>
                <div v-if="p.enabled" class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <div><label class="label" :for="`qs-${p.category}`">Silenzio dalle</label><input :id="`qs-${p.category}`" v-model="p.quiet_start" type="time" class="input" /></div>
                    <div><label class="label" :for="`qe-${p.category}`">alle</label><input :id="`qe-${p.category}`" v-model="p.quiet_end" type="time" class="input" /></div>
                    <div v-if="p.category === 'water'"><label class="label" :for="`iv-${p.category}`">Ogni</label>
                        <select :id="`iv-${p.category}`" v-model.number="p.interval_min" class="input"><option :value="60">60 min</option><option :value="90">90 min</option><option :value="120">120 min</option><option :value="180">180 min</option></select></div>
                </div>
            </div>
            <h3 class="font-semibold">Orari dei pasti</h3>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                <div v-for="m in form.meal_times" :key="m.meal_key"><label class="label" :for="`mt-${m.meal_key}`">{{ props.mealTimes.find((x) => x.meal_key === m.meal_key)?.label }}</label><input :id="`mt-${m.meal_key}`" v-model="m.time" type="time" class="input" /></div>
            </div>
            <p class="muted">Gli orari valgono per i menu consegnati da ora in poi.</p>
            <div><label class="label" for="tz">Fuso orario</label><input id="tz" v-model="form.timezone" class="input" /></div>
            <p v-for="(m, k) in form.errors" :key="k" class="error">{{ m }}</p>
            <button class="btn-primary" :disabled="form.processing || !online">Salva preferenze</button>
        </form>

        <section class="card space-y-2">
            <h2 class="font-semibold">Bilancia connessa</h2>
            <template v-if="props.device">
                <p>Withings · stato: <strong>{{ props.device.status }}</strong><span v-if="props.device.last_success_at"> · ultima sincronizzazione {{ fmtDate(props.device.last_success_at) }}</span></p>
                <button class="btn-danger" :disabled="!online" @click="confirm('Scollegare la bilancia?') && router.delete(`/me/devices/${props.device.id}`, { preserveScroll: true })">Scollega</button>
            </template>
            <template v-else>
                <p class="muted">Configura prima la bilancia nell'app del produttore, poi collegala qui. Non ti chiederemo mai la password Withings.</p>
                <button class="btn-secondary" :disabled="!props.withingsConfigured || !online" @click="router.post('/me/devices/withings/connect')">Collega bilancia Withings</button>
                <p v-if="!props.withingsConfigured" class="muted">Integrazione non ancora attiva in questo ambiente.</p>
            </template>
        </section>

        <section class="card">
            <h2 class="mb-2 font-semibold">Menu consegnati</h2>
            <ul><li v-for="p in props.prescriptions" :key="p.id"><a :href="`/prescrizioni/${p.id}/stampa`" target="_blank" rel="noopener" class="underline">{{ p.code }}</a> · dal {{ fmtDate(p.starts_on) }} ({{ p.planned_days }} giorni)</li></ul>
        </section>

        <button class="btn-secondary w-full" @click="router.post('/logout')">Esci</button>
    </PortalLayout>
</template>
