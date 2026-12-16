<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { fmtNum, fmtTime, uuid } from '@/lib/format';
import { online } from '@/lib/online';

const props = defineProps<{ hydration: { total_ml: number; target_ml: number | null; logs: { id: number; amount_ml: number; consumed_at: string }[] }; date: string; editable: boolean }>();
const emit = defineEmits<{ (e: 'announce', msg: string): void }>();
const busy = ref(false);
const custom = ref('');
const glasses = computed(() => Math.max(props.hydration.target_ml ? Math.ceil(props.hydration.target_ml / 250) : 8, Math.ceil(props.hydration.total_ml / 250)));
const filled = computed(() => Math.floor(props.hydration.total_ml / 250));

const add = (ml: number) => {
    if (!ml || busy.value) return;
    busy.value = true;
    router.post('/me/hydration', { amount_ml: ml, date: props.date, idempotency_key: uuid() }, {
        preserveScroll: true, preserveState: true,
        onSuccess: () => { emit('announce', `Aggiunti ${ml} ml di acqua`); custom.value = ''; },
        onError: () => emit('announce', 'Registrazione non riuscita, riprova'),
        onFinish: () => (busy.value = false),
    });
};
const undo = (id: number, ml: number) => router.delete(`/me/hydration/${id}`, { preserveScroll: true, onSuccess: () => emit('announce', `Annullata registrazione di ${ml} ml`) });
</script>

<template>
    <section class="card space-y-3" aria-labelledby="hyd-title">
        <div class="flex items-baseline justify-between">
            <h2 id="hyd-title" class="font-semibold">Idratazione</h2>
            <p class="text-lg font-semibold">
                {{ fmtNum(props.hydration.total_ml / 1000, 2) }} L<span v-if="props.hydration.target_ml" class="text-base font-normal text-slate-600"> / {{ fmtNum(props.hydration.target_ml / 1000, 1) }} L</span>
            </p>
        </div>
        <div class="flex flex-wrap gap-1" aria-hidden="true">
            <svg v-for="i in glasses" :key="i" viewBox="0 0 20 26" class="h-7 w-6">
                <path d="M2 2h16l-2 22H4z" :fill="i <= filled ? '#3b82f6' : 'none'" stroke="#1e40af" stroke-width="1.5" />
            </svg>
        </div>
        <p v-if="props.hydration.target_ml && props.hydration.total_ml >= props.hydration.target_ml" class="text-green-800">✓ Obiettivo raggiunto</p>
        <div v-if="props.editable" class="flex flex-wrap gap-2">
            <button class="btn-secondary" :disabled="busy || !online" @click="add(250)">+250 ml</button>
            <button class="btn-secondary" :disabled="busy || !online" @click="add(500)">+500 ml</button>
            <form class="flex gap-2" @submit.prevent="add(Number(custom))">
                <label for="hyd-custom" class="sr-only">Quantità personalizzata in ml</label>
                <input id="hyd-custom" v-model="custom" inputmode="numeric" placeholder="ml" class="input !w-24" />
                <button class="btn-secondary" :disabled="busy || !online || !custom">Aggiungi</button>
            </form>
        </div>
        <details v-if="props.hydration.logs.length" class="text-sm">
            <summary class="min-h-11 cursor-pointer content-center text-brand-700 underline">Registrazioni ({{ props.hydration.logs.length }})</summary>
            <ul class="space-y-1">
                <li v-for="l in props.hydration.logs" :key="l.id" class="flex items-center justify-between">
                    <span>{{ fmtTime(l.consumed_at) }} · {{ l.amount_ml }} ml</span>
                    <button v-if="props.editable" class="btn-secondary !min-h-9 !py-1" :disabled="!online" @click="undo(l.id, l.amount_ml)">Annulla</button>
                </li>
            </ul>
        </details>
    </section>
</template>
