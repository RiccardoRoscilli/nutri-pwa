<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { fmtDate, fmtNum, fmtTime, SOURCE_LABELS } from '@/lib/format';
import { online } from '@/lib/online';

const props = defineProps<{ weigh: any }>();
const show = ref(false);
const form = useForm({ weight_kg: '' });
const deviceStatus: Record<string, string> = { active: 'Sincronizzata', pending: 'In attesa', expired: 'Autorizzazione scaduta', error: 'Errore di sincronizzazione' };
</script>

<template>
    <section class="card space-y-2" aria-labelledby="weigh-title">
        <div class="flex items-baseline justify-between">
            <h2 id="weigh-title" class="font-semibold">Bilancia</h2>
            <span v-if="props.weigh.scheduled" :class="['chip', props.weigh.done ? 'bg-green-100 text-green-900' : 'bg-amber-100 text-amber-900']">{{ props.weigh.done ? 'Pesata di oggi registrata' : 'Pesata prevista oggi' }}</span>
        </div>
        <p v-if="props.weigh.last">
            <span class="text-xl font-semibold">{{ fmtNum(props.weigh.last.weight_kg) }} kg</span>
            <span class="muted"> · {{ SOURCE_LABELS[props.weigh.last.source] }} · {{ fmtDate(props.weigh.last.measured_at) }} {{ fmtTime(props.weigh.last.measured_at) }}</span>
        </p>
        <p v-else class="muted">Nessuna pesata domiciliare.</p>
        <p v-if="props.weigh.studio" class="muted">Ultimo peso in studio: {{ fmtNum(props.weigh.studio.weight_kg) }} kg ({{ fmtDate(props.weigh.studio.date) }})</p>
        <p class="text-sm">Bilancia connessa: <strong>{{ props.weigh.device ? deviceStatus[props.weigh.device.status] ?? props.weigh.device.status : 'non collegata' }}</strong></p>
        <button v-if="!show" type="button" class="btn-secondary" @click="show = true">Inserisci peso manualmente</button>
        <form v-else class="flex gap-2" @submit.prevent="form.post('/me/weights', { preserveScroll: true, onSuccess: () => { form.reset(); show = false; } })">
            <label for="w-manual" class="sr-only">Peso in kg</label>
            <input id="w-manual" v-model="form.weight_kg" inputmode="decimal" placeholder="kg, es. 78,4" class="input" :aria-invalid="!!form.errors.weight_kg" aria-describedby="w-manual-err" />
            <button class="btn-primary" :disabled="form.processing || !online || !form.weight_kg">Salva</button>
        </form>
        <p v-if="form.errors.weight_kg" id="w-manual-err" class="error">Inserisci un peso valido (es. 78,4).</p>
    </section>
</template>
