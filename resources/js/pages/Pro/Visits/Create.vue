<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import Field from '@/components/Field.vue';
import PeriodCard from '@/components/PeriodCard.vue';
import { fmtDate, fmtDelta, fmtNum, fmtQty, KIND_LABELS } from '@/lib/format';
import { online, dirtyForms } from '@/lib/online';

const props = defineProps<{ patient: any; timeline: any; menuVersions: any[]; idempotencyKey: string }>();
const last = props.timeline.visits[0] ?? null;
const current = props.timeline.current_period;
const isFirst = !last;
const initial = props.menuVersions.find((v) => v.is_initial);

const mode = ref<'menu' | 'off_program' | 'none'>('menu');
const form = useForm({
    visited_at: new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Rome' }),
    weight_kg: '',
    waist_cm: '',
    notes: '',
    events: [] as { kind: string; starts_on: string; ends_on: string; note: string }[],
    kind: 'module',
    module_number: (isFirst ? 1 : null) as number | null, // nessuna progressione automatica: lo decide la professionista
    menu_version_id: (isFirst ? initial?.id : null) as number | null,
    planned_days: 7,
    instructions: '',
    overrides: {} as Record<string, string>,
    idempotency_key: props.idempotencyKey,
});
watch(() => form.isDirty, (d) => (d ? dirtyForms.add('visit') : dirtyForms.delete('visit')));
onBeforeUnmount(() => dirtyForms.delete('visit'));

const version = computed(() => props.menuVersions.find((v) => v.id === form.menu_version_id) ?? null);
watch(() => form.menu_version_id, () => { form.overrides = {}; if (version.value) form.kind = version.value.kind; });

// Personalizzazione per alimento e pasto: si applica a tutti i giorni in cui compare.
const groups = computed(() => {
    if (!version.value) return [];
    const map = new Map<string, any>();
    for (const it of version.value.items) {
        if (it.mode !== 'fixed') continue;
        const key = `${it.meal_key}|${it.food}|${it.quantity}|${it.unit}`;
        if (!map.has(key)) map.set(key, { key, meal_key: it.meal_key, food: it.food, quantity: it.quantity, unit: it.unit, ids: [] as number[] });
        map.get(key).ids.push(it.id);
    }
    const order = ['colazione', 'spuntino', 'pranzo', 'merenda', 'cena'];
    return [...map.values()].sort((a, b) => order.indexOf(a.meal_key) - order.indexOf(b.meal_key));
});
const customized = computed(() => groups.value.filter((g) => form.overrides[g.key] && form.overrides[g.key] !== String(Number(g.quantity)).replace('.', ',')));

const preview = computed(() => {
    if (!current || !form.weight_kg) return null;
    const start = Number(props.timeline.visits.find((v: any) => v.opened_period?.id === current.id)?.weight_kg ?? 0);
    const now = Number(String(form.weight_kg).replace(',', '.'));
    if (!start || !now) return null;
    return { kg: (now - start).toFixed(2), pct: (((now - start) / start) * 100).toFixed(2) };
});

const errs = computed(() => form.errors as Record<string, string>);
const addEvent = () => form.events.push({ kind: 'pl', starts_on: '', ends_on: '', note: '' });
const step = ref<'edit' | 'review'>('edit');

const submit = () => {
    form.transform((d) => ({
        visited_at: d.visited_at,
        weight_kg: d.weight_kg,
        waist_cm: d.waist_cm || null,
        notes: d.notes || null,
        events: d.events.map((e) => ({ ...e, ends_on: e.ends_on || null })),
        next: mode.value === 'none' ? null : mode.value === 'off_program'
            ? { kind: 'off_program', module_number: null, menu_version_id: null }
            : {
                kind: d.kind, module_number: d.kind === 'module' ? d.module_number : null, menu_version_id: d.menu_version_id,
                planned_days: d.planned_days, instructions: d.instructions || null,
                overrides: customized.value.flatMap((g) => g.ids.map((id: number) => ({ menu_item_id: id, quantity: d.overrides[g.key] }))),
            },
        idempotency_key: d.idempotency_key,
    })).post(`/patients/${props.patient.id}/visits`, {
        onSuccess: () => dirtyForms.delete('visit'),
        onError: () => (step.value = 'edit'),
    });
};
const mealLabel: Record<string, string> = { colazione: 'Colazione', spuntino: 'Spuntino', pranzo: 'Pranzo', merenda: 'Merenda', cena: 'Cena' };
</script>

<template>
    <ProLayout :title="`Nuovo controllo · ${props.patient.last_name} ${props.patient.first_name}`" :back="`/patients/${props.patient.id}`">
        <section class="card flex flex-wrap gap-x-6 gap-y-1">
            <div><span class="muted">Ultimo peso</span><div class="font-semibold">{{ last ? `${fmtNum(last.weight_kg)} kg · ${fmtDate(last.visited_at)}` : 'Prima visita' }}</div></div>
            <div v-if="last?.delta_from_previous"><span class="muted">Variazione precedente</span><div class="font-semibold">{{ fmtDelta(last.delta_from_previous.delta_kg) }}</div></div>
        </section>

        <form v-show="step === 'edit'" class="space-y-4" novalidate @submit.prevent="step = 'review'">
            <section class="card grid gap-4 sm:grid-cols-3">
                <Field id="visited_at" label="Data controllo" :error="form.errors.visited_at" v-slot="s"><input id="visited_at" v-model="form.visited_at" type="date" class="input" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field>
                <Field id="weight_kg" label="Peso (kg) *" :error="form.errors.weight_kg" v-slot="s"><input id="weight_kg" v-model="form.weight_kg" inputmode="decimal" placeholder="es. 79,2" class="input text-lg" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field>
                <Field id="waist_cm" label="Circonferenza vita (cm)" :error="form.errors.waist_cm" v-slot="s"><input id="waist_cm" v-model="form.waist_cm" inputmode="decimal" class="input" :aria-describedby="s.describedby" /></Field>
            </section>

            <section v-if="current" class="card space-y-2">
                <h2 class="font-semibold">Menu appena concluso</h2>
                <PeriodCard :period="current" compact />
                <p v-if="preview" class="font-medium" aria-live="polite">Anteprima risultato: {{ fmtDelta(preview.kg) }} ({{ fmtNum(preview.pct, 2) }}%) — calcolo definitivo sul server.</p>
                <h3 class="pt-2 font-semibold">Eventi del periodo</h3>
                <div v-for="(e, i) in form.events" :key="i" class="grid gap-2 rounded-lg border border-slate-200 p-2 sm:grid-cols-5">
                    <select v-model="e.kind" class="input" :aria-label="`Tipo evento ${i + 1}`"><option value="pl">PL (pasto libero)</option><option value="gita">Gita</option><option value="altro">Altro</option></select>
                    <input v-model="e.starts_on" type="date" class="input" :aria-label="`Inizio evento ${i + 1}`" />
                    <input v-model="e.ends_on" type="date" class="input" :aria-label="`Fine evento ${i + 1} (facoltativa)`" />
                    <input v-model="e.note" class="input" placeholder="Nota" :aria-label="`Nota evento ${i + 1}`" />
                    <button type="button" class="btn-danger" @click="form.events.splice(i, 1)">Rimuovi</button>
                </div>
                <button type="button" class="btn-secondary" @click="addEvent">+ Aggiungi evento (PL, gita…)</button>
                <p v-for="(m, k) in Object.fromEntries(Object.entries(form.errors).filter(([k]) => k.startsWith('events')))" :key="k" class="error">{{ m }}</p>
            </section>

            <section class="card space-y-3">
                <h2 class="font-semibold">Cosa consegnare</h2>
                <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Tipo di consegna">
                    <label class="flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3"><input v-model="mode" type="radio" value="menu" class="h-5 w-5" /> Nuovo menu</label>
                    <label class="flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3"><input v-model="mode" type="radio" value="off_program" class="h-5 w-5" /> Periodo fuori programma</label>
                    <label v-if="!isFirst" class="flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-3"><input v-model="mode" type="radio" value="none" class="h-5 w-5" /> Controllo finale (nessun menu)</label>
                </div>
                <template v-if="mode === 'menu'">
                    <div class="grid gap-3 sm:grid-cols-4">
                        <Field id="menu" label="Menu (sigla)" :error="errs['next.menu_version_id']" v-slot="s">
                            <select id="menu" v-model="form.menu_version_id" class="input" :aria-describedby="s.describedby">
                                <option :value="null">Seleziona…</option>
                                <option v-for="v in props.menuVersions" :key="v.id" :value="v.id">{{ v.code }} v{{ v.version }} — {{ v.name }}{{ v.is_initial ? ' (comune)' : '' }}</option>
                            </select>
                        </Field>
                        <Field id="kind" label="Tipo periodo" v-slot="s">
                            <select id="kind" v-model="form.kind" class="input" :aria-describedby="s.describedby"><option value="module">Modulo</option><option value="subsequent">Programma successivo</option></select>
                        </Field>
                        <Field v-if="form.kind === 'module'" id="module_number" label="N. modulo (1–6)" hint="Deciso dalla professionista" :error="errs['next.module_number']" v-slot="s">
                            <input id="module_number" v-model.number="form.module_number" type="number" min="1" max="6" class="input" :aria-describedby="s.describedby" />
                        </Field>
                        <Field id="planned_days" label="Durata (giorni)" :error="errs['next.planned_days']" v-slot="s">
                            <input id="planned_days" v-model.number="form.planned_days" type="number" min="1" max="31" class="input" :aria-describedby="s.describedby" />
                        </Field>
                    </div>
                    <div v-if="version" class="space-y-2">
                        <h3 class="font-semibold">Personalizza grammature</h3>
                        <p class="muted">La modifica vale per l'alimento in quel pasto in tutti i giorni del menu. Il catalogo non viene modificato.</p>
                        <div v-for="g in groups" :key="g.key" class="flex items-center gap-2 border-b border-slate-100 py-1">
                            <span class="w-24 shrink-0 text-sm text-slate-600">{{ mealLabel[g.meal_key] }}</span>
                            <label :for="`ov-${g.key}`" class="flex-1">{{ g.food }} <span class="muted">(standard {{ fmtQty(g.quantity, g.unit) }})</span></label>
                            <input :id="`ov-${g.key}`" v-model="form.overrides[g.key]" inputmode="decimal" class="input !w-24" :placeholder="String(Number(g.quantity)).replace('.', ',')" />
                            <span class="w-8 text-sm">{{ g.unit }}</span>
                        </div>
                        <Field id="instructions" label="Istruzioni per il paziente" v-slot="s"><textarea id="instructions" v-model="form.instructions" rows="2" class="input" :aria-describedby="s.describedby" /></Field>
                    </div>
                </template>
                <p v-else-if="mode === 'off_program'" class="muted">Si apre un periodo fuori programma senza menu: il diario resta disponibile al paziente.</p>
                <p v-else class="muted">Il periodo in corso viene chiuso e non se ne apre uno nuovo.</p>
            </section>

            <section class="card"><Field id="notes" label="Note del controllo" v-slot="s"><textarea id="notes" v-model="form.notes" rows="3" class="input" :aria-describedby="s.describedby" /></Field></section>

            <div class="pb-safe fixed inset-x-0 bottom-14 z-30 border-t border-slate-200 bg-white p-3 md:static md:border-0 md:bg-transparent md:p-0">
                <button class="btn-primary w-full md:w-auto" :disabled="!form.weight_kg || (mode === 'menu' && !form.menu_version_id)">Rivedi e salva</button>
            </div>
        </form>

        <section v-if="step === 'review'" class="card space-y-3" aria-labelledby="review-title">
            <h2 id="review-title" class="text-lg font-semibold">Riepilogo</h2>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                <dt class="muted">Data</dt><dd>{{ fmtDate(form.visited_at) }}</dd>
                <dt class="muted">Peso</dt><dd class="font-semibold">{{ form.weight_kg }} kg</dd>
                <template v-if="current"><dt class="muted">Chiude</dt><dd>{{ current.menu_code ?? KIND_LABELS[current.kind] }}<span v-if="preview"> · {{ fmtDelta(preview.kg) }}</span></dd></template>
                <dt class="muted">Eventi</dt><dd>{{ form.events.length || 'nessuno' }}</dd>
                <dt class="muted">Consegna</dt>
                <dd>
                    <template v-if="mode === 'menu' && version">{{ version.code }} v{{ version.version }} · {{ KIND_LABELS[form.kind] }} {{ form.kind === 'module' ? form.module_number : '' }} · {{ form.planned_days }} giorni</template>
                    <template v-else-if="mode === 'off_program'">Periodo fuori programma</template>
                    <template v-else>Nessun nuovo menu (controllo finale)</template>
                </dd>
                <template v-if="customized.length"><dt class="muted">Personalizzazioni</dt><dd><span v-for="g in customized" :key="g.key" class="block">{{ mealLabel[g.meal_key] }}: {{ g.food }} {{ fmtQty(g.quantity, g.unit) }} → {{ form.overrides[g.key] }} {{ g.unit }}</span></dd></template>
            </dl>
            <p v-for="(m, k) in form.errors" :key="k" class="error">{{ m }}</p>
            <div class="flex gap-2">
                <button type="button" class="btn-secondary" @click="step = 'edit'">Modifica</button>
                <button type="button" class="btn-primary" :disabled="form.processing || !online" @click="submit">{{ form.processing ? 'Salvataggio…' : 'Conferma e salva' }}</button>
            </div>
        </section>
    </ProLayout>
</template>
