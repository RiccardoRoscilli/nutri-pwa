<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import PatientCard from '@/components/PatientCard.vue';
import { fmtDate, EVENT_LABELS } from '@/lib/format';

const props = defineProps<{ recent: any[]; pendingEvents: any[] }>();
const q = ref('');
const search = () => router.get('/patients', { q: q.value });
</script>

<template>
    <ProLayout title="Home">
        <form role="search" class="flex gap-2" @submit.prevent="search">
            <label for="q" class="sr-only">Cerca paziente</label>
            <input id="q" v-model="q" type="search" class="input" placeholder="Cerca paziente per nome, CF o codice" />
            <button class="btn-primary">Cerca</button>
        </form>

        <section v-if="props.pendingEvents.length" class="space-y-2">
            <h2 class="font-semibold">Segnalazioni dei pazienti da prendere in carico</h2>
            <div v-for="e in props.pendingEvents" :key="e.id" class="card flex flex-wrap items-center justify-between gap-2">
                <div>
                    <Link :href="`/patients/${e.patient.id}?tab=portale`" class="font-medium underline">{{ e.patient.last_name }} {{ e.patient.first_name }}</Link>
                    <div class="muted">{{ EVENT_LABELS[e.kind] }} · {{ fmtDate(e.starts_on) }}<span v-if="e.ends_on"> → {{ fmtDate(e.ends_on) }}</span><span v-if="e.note"> · {{ e.note }}</span></div>
                </div>
                <button class="btn-secondary" @click="router.patch(`/patient-events/${e.id}/review`, {}, { preserveScroll: true })">Presa in carico</button>
            </div>
        </section>

        <section class="space-y-2">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Ultimi accessi</h2>
                <Link href="/patients/create" class="btn-secondary">+ Nuovo paziente</Link>
            </div>
            <p v-if="!props.recent.length" class="muted">Nessuna scheda aperta di recente.</p>
            <div class="grid gap-2 md:grid-cols-2">
                <PatientCard v-for="p in props.recent" :key="p.id" :p="p" />
            </div>
        </section>
        <p class="muted">I controlli previsti compariranno qui quando sarà attivata la pianificazione degli appuntamenti.</p>
    </ProLayout>
</template>
