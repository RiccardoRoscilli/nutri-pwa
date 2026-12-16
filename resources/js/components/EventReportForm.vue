<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { online } from '@/lib/online';

// Segnalazione anticipata o a posteriori: decide la professionista, nessuna modifica automatica della dieta.
const props = defineProps<{ today: string }>();
const open = ref(false);
const form = useForm({ kind: 'pl', starts_on: props.today, ends_on: '', note: '' });
</script>

<template>
    <section class="card">
        <button type="button" class="flex min-h-11 w-full items-center justify-between font-semibold" :aria-expanded="open" aria-controls="evt-form" @click="open = !open">
            Segnala pasto libero, gita o ricorrenza <span aria-hidden="true">{{ open ? '−' : '+' }}</span>
        </button>
        <form v-show="open" id="evt-form" class="mt-2 grid gap-2" @submit.prevent="form.post('/me/events', { preserveScroll: true, onSuccess: () => { form.reset(); open = false; } })">
            <label class="label" for="evt-kind">Tipo</label>
            <select id="evt-kind" v-model="form.kind" class="input"><option value="pl">Pasto libero (PL)</option><option value="gita">Gita</option><option value="ricorrenza">Ricorrenza</option><option value="altro">Altro</option></select>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label" for="evt-from">Dal</label><input id="evt-from" v-model="form.starts_on" type="date" class="input" /></div>
                <div><label class="label" for="evt-to">Al (facoltativo)</label><input id="evt-to" v-model="form.ends_on" type="date" class="input" /></div>
            </div>
            <p v-if="form.errors.ends_on" class="error">{{ form.errors.ends_on }}</p>
            <label class="label" for="evt-note">Nota</label>
            <input id="evt-note" v-model="form.note" class="input" />
            <p class="muted">La professionista valuterà la segnalazione. Il programma non cambia automaticamente.</p>
            <button class="btn-primary" :disabled="form.processing || !online">Invia segnalazione</button>
        </form>
    </section>
</template>
