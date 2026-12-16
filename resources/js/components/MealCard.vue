<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import DeviationEditor from '@/components/DeviationEditor.vue';
import { fmtQty, MEAL_STATUS_LABELS } from '@/lib/format';
import { online } from '@/lib/online';

const props = defineProps<{ meal: any; editable: boolean; readonly?: boolean }>();
const emit = defineEmits<{ (e: 'announce', msg: string): void }>();
const open = ref(false);
const mode = ref<'none' | 'modified' | 'skipped'>('none');
const note = ref('');
const deviations = ref<any[]>([]);
const busy = ref(false);
const error = ref('');
const m = () => props.meal;

const send = (status: string, extra: Record<string, unknown> = {}, quick = false) => {
    if (busy.value) return; // prevenzione doppio invio
    busy.value = true;
    error.value = '';
    router.put(`/me/meals/${m().id}/log`, { status, quick, version: m().log?.version ?? null, ...extra }, {
        preserveScroll: true, preserveState: true,
        onSuccess: () => {
            emit('announce', `${m().label}: ${MEAL_STATUS_LABELS[status].toLowerCase()}`);
            mode.value = 'none';
            if (!quick) open.value = false;
        },
        onError: (errs) => (error.value = Object.values(errs)[0] as string ?? 'Salvataggio non riuscito, riprova.'),
        onFinish: () => (busy.value = false),
    });
};
const quickCheck = () => {
    if (m().status === 'pending') send('followed', {}, true);
    else open.value = true;
};
const startModified = () => {
    mode.value = 'modified';
    note.value = m().log?.note ?? '';
    deviations.value = m().log?.deviations?.map((d: any) => ({ ...d, quantity: d.quantity ?? '' })) ?? [];
};
const saveModified = () => send('modified', { note: note.value, deviations: deviations.value.map((d) => ({ ...d, quantity: d.quantity === '' ? null : d.quantity })) });
const undo = () => router.delete(`/me/meals/${m().id}/log`, { preserveScroll: true, onSuccess: () => emit('announce', `${m().label}: registrazione annullata`) });

const statusStyle: Record<string, string> = {
    pending: 'bg-slate-100 text-slate-700', followed: 'bg-green-100 text-green-900', modified: 'bg-amber-100 text-amber-900', skipped: 'bg-slate-200 text-slate-800',
};
</script>

<template>
    <article class="card !p-0">
        <div class="flex items-stretch">
            <button type="button" class="flex min-h-16 flex-1 items-center gap-3 px-4 py-3 text-left" :aria-expanded="open" :aria-controls="`meal-${m().id}`" @click="open = !open">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold">{{ m().label }}</span>
                        <span v-if="m().time" class="text-slate-600">{{ m().time }}</span>
                    </div>
                    <span :class="['chip mt-1', statusStyle[m().status]]">{{ MEAL_STATUS_LABELS[m().status] }}</span>
                </div>
                <svg aria-hidden="true" :class="['h-5 w-5 shrink-0 transition', open && 'rotate-180']" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6" /></svg>
            </button>
            <button v-if="!props.readonly" type="button" class="flex w-16 shrink-0 items-center justify-center border-l border-slate-200 disabled:opacity-50"
                :aria-label="m().status === 'pending' ? `Segna ${m().label} come rispettato` : `${m().label}: ${MEAL_STATUS_LABELS[m().status]}. Apri per modificare`"
                :aria-pressed="m().status !== 'pending'" :disabled="!props.editable || busy || !online" @click="quickCheck">
                <span :class="['flex h-10 w-10 items-center justify-center rounded-full border-2', m().status === 'followed' ? 'border-green-700 bg-green-700 text-white' : m().status === 'pending' ? 'border-slate-400 text-transparent' : 'border-amber-600 text-amber-700']" aria-hidden="true">
                    {{ m().status === 'skipped' ? '–' : m().status === 'modified' ? '~' : '✓' }}
                </span>
            </button>
        </div>

        <div v-show="open" :id="`meal-${m().id}`" class="space-y-3 border-t border-slate-200 px-4 py-3">
            <ul class="space-y-1">
                <li v-for="(it, i) in m().items" :key="i">
                    <span class="font-medium">{{ it.food }}</span> <span class="text-slate-700">{{ fmtQty(it.quantity, it.unit, it.mode) }}</span>
                    <div v-if="it.note" class="muted">{{ it.note }}</div>
                </li>
            </ul>
            <div v-if="m().log && (m().log.note || m().log.deviations.length)" class="rounded-lg bg-amber-50 p-2 text-sm">
                <div v-for="(d, i) in m().log.deviations" :key="i">• {{ d.item_ref }} {{ d.actual_food ? '→ ' + d.actual_food : '' }} {{ d.quantity ? fmtQty(d.quantity, d.unit) : '' }}</div>
                <div v-if="m().log.note">{{ m().log.note }}</div>
            </div>

            <template v-if="props.editable && !props.readonly">
                <div v-if="mode === 'none'" class="grid gap-2 sm:grid-cols-3">
                    <button type="button" class="btn-primary" :disabled="busy || !online" @click="send('followed')">Ho mangiato come prescritto</button>
                    <button type="button" class="btn-secondary" :disabled="busy || !online" @click="startModified">Ho mangiato diversamente</button>
                    <button type="button" class="btn-secondary" :disabled="busy || !online" @click="mode = 'skipped'; note = ''">Ho saltato il pasto</button>
                </div>
                <form v-if="mode === 'modified'" class="space-y-2" @submit.prevent="saveModified">
                    <DeviationEditor v-model="deviations" :items="m().items" :uid="`dev-${m().id}`" />
                    <label class="label" :for="`note-${m().id}`">Descrizione</label>
                    <textarea :id="`note-${m().id}`" v-model="note" rows="2" class="input" placeholder="Cosa hai mangiato diversamente?" />
                    <div class="flex gap-2"><button class="btn-primary" :disabled="busy || !online">Salva</button><button type="button" class="btn-secondary" @click="mode = 'none'">Annulla</button></div>
                </form>
                <form v-if="mode === 'skipped'" class="space-y-2" @submit.prevent="send('skipped', { note })">
                    <label class="label" :for="`skip-${m().id}`">Motivo (facoltativo)</label>
                    <input :id="`skip-${m().id}`" v-model="note" class="input" />
                    <div class="flex gap-2"><button class="btn-primary" :disabled="busy || !online">Conferma</button><button type="button" class="btn-secondary" @click="mode = 'none'">Annulla</button></div>
                </form>
                <button v-if="m().status !== 'pending' && mode === 'none'" type="button" class="btn-danger" :disabled="busy || !online" @click="undo">Annulla registrazione</button>
                <p v-if="error" role="alert" class="error">{{ error }}</p>
            </template>
        </div>
    </article>
</template>
