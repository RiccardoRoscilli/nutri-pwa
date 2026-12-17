<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { fmtDate, fmtDelta, fmtNum, fmtQty, KIND_LABELS, EVENT_LABELS, COMPARISON_LABELS, MEAL_LABELS } from '@/lib/format';
import { online } from '@/lib/online';

const props = defineProps<{ period: any; compact?: boolean }>();
const p = props.period;
const showEvent = ref(false);
const showComparison = ref(false);
const ev = useForm({ kind: 'pl', starts_on: '', ends_on: '', note: '' });
const cmp = useForm({ comparison_status: p.comparison_status, comparison_reason: p.comparison_reason ?? '' });
const label = () => p.kind === 'module' ? `${KIND_LABELS.module} ${p.module_number ?? ''}`.trim() : KIND_LABELS[p.kind];
const pct = (r: { pct: number | null; num: number; den: number }) => (r.pct === null ? 'N/D' : `${r.pct}%`) + ` (${r.num}/${r.den})`;
</script>

<template>
    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
        <div class="flex flex-wrap items-center gap-2">
            <span class="chip bg-brand-100 text-brand-800">{{ label() }}</span>
            <span v-if="p.menu_code" class="font-mono font-semibold">{{ p.menu_code }} v{{ p.menu_version }}</span>
            <span class="text-slate-700">{{ fmtDate(p.starts_on) }} → {{ p.ends_on ? fmtDate(p.ends_on) : 'in corso' }}</span>
            <span v-if="p.delta" class="font-semibold">Risultato: {{ fmtDelta(p.delta.delta_kg) }} ({{ fmtNum(p.delta.delta_pct, 2) }}%)</span>
            <a v-if="p.prescription_id" :href="`/prescrizioni/${p.prescription_id}/stampa`" target="_blank" rel="noopener" class="underline">Stampa menu</a>
        </div>
        <ul v-if="p.events.length" class="mt-2 space-y-1">
            <li v-for="e in p.events" :key="e.id">• <strong>{{ EVENT_LABELS[e.kind] }}</strong> {{ fmtDate(e.starts_on) }}<span v-if="e.ends_on"> → {{ fmtDate(e.ends_on) }}</span><span v-if="e.note"> — {{ e.note }}</span></li>
        </ul>
        <div v-if="p.adherence && !compact" class="mt-2 text-slate-700">
            Diario: {{ p.adherence.expected }} pasti previsti · {{ p.adherence.followed }} rispettati · {{ p.adherence.modified }} modificati · {{ p.adherence.skipped }} saltati · {{ p.adherence.not_recorded }} non registrati.
            Copertura {{ pct(p.adherence.coverage) }} · aderenza dichiarata {{ pct(p.adherence.declared_adherence) }} · rispettati/previsti {{ pct(p.adherence.followed_over_expected) }}
            <ul v-if="p.adherence.alternatives?.length" class="mt-1" aria-label="Scelte tra alternative">
                <li v-for="a in p.adherence.alternatives" :key="a.meal_key + a.food">
                    Alternative · {{ MEAL_LABELS[a.meal_key] ?? a.meal_key }} {{ a.food }}:
                    {{ Object.entries(a.choices).map(([f, n]) => `${f} ${n}`).join(', ') }} su {{ a.total }} pasti dichiarati
                </li>
            </ul>
            <ul v-if="p.adherence.allowances?.length" class="mt-1" aria-label="Quote giornaliere">
                <li v-for="q in p.adherence.allowances" :key="q.food">
                    Quota giornaliera · {{ q.food }} (max {{ fmtQty(String(q.max), null) }} {{ q.measure }}): entro il limite {{ q.days.within }} giorni su {{ q.days.complete }}<span v-if="q.days.over" class="font-semibold text-amber-800">, superata {{ q.days.over }}</span><span v-if="q.days.incomplete"> · {{ q.days.incomplete }} giorni con dati incompleti</span><span v-if="q.average !== null"> · media {{ fmtQty(String(q.average), null) }} {{ q.measure }}/giorno<template v-if="q.average_unit !== null"> (≈ {{ fmtQty(String(q.average_unit), q.unit) }})</template></span>
                </li>
            </ul>
        </div>
        <div v-if="!compact" class="mt-2 flex flex-wrap items-center gap-2">
            <span class="muted">Confronto: <strong>{{ COMPARISON_LABELS[p.comparison_status] }}</strong><span v-if="p.comparison_reason"> — {{ p.comparison_reason }}</span></span>
            <button type="button" class="btn-secondary !min-h-9 !py-1" :aria-expanded="showComparison" @click="showComparison = !showComparison">Valuta</button>
            <button type="button" class="btn-secondary !min-h-9 !py-1" :aria-expanded="showEvent" @click="showEvent = !showEvent">+ Evento</button>
        </div>
        <form v-if="showComparison" class="mt-2 grid gap-2 sm:grid-cols-3" @submit.prevent="cmp.patch(`/periods/${p.id}/comparison`, { preserveScroll: true, onSuccess: () => (showComparison = false) })">
            <label class="sr-only" :for="`cmp-${p.id}`">Idoneità al confronto</label>
            <select :id="`cmp-${p.id}`" v-model="cmp.comparison_status" class="input">
                <option v-for="(l, k) in COMPARISON_LABELS" :key="k" :value="k">{{ l }}</option>
            </select>
            <label class="sr-only" :for="`cmpr-${p.id}`">Motivazione</label>
            <input :id="`cmpr-${p.id}`" v-model="cmp.comparison_reason" class="input" placeholder="Motivazione" />
            <button class="btn-primary" :disabled="cmp.processing || !online">Salva</button>
            <p v-if="cmp.errors.comparison_reason" class="error sm:col-span-3">{{ cmp.errors.comparison_reason }}</p>
        </form>
        <form v-if="showEvent" class="mt-2 grid gap-2 sm:grid-cols-5" @submit.prevent="ev.post(`/periods/${p.id}/events`, { preserveScroll: true, onSuccess: () => { ev.reset(); showEvent = false; } })">
            <select v-model="ev.kind" class="input" aria-label="Tipo evento"><option value="pl">PL</option><option value="gita">Gita</option><option value="altro">Altro</option></select>
            <input v-model="ev.starts_on" type="date" class="input" aria-label="Dal" />
            <input v-model="ev.ends_on" type="date" class="input" aria-label="Al (facoltativo)" />
            <input v-model="ev.note" class="input" placeholder="Nota" aria-label="Nota" />
            <button class="btn-primary" :disabled="ev.processing || !online">Aggiungi</button>
            <p v-for="(m, k) in ev.errors" :key="k" class="error sm:col-span-5">{{ m }}</p>
        </form>
    </div>
</template>
