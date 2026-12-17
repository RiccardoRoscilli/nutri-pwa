<script setup lang="ts">
import { computed, reactive, ref, watch, onBeforeUnmount } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import Field from '@/components/Field.vue';
import PeriodCard from '@/components/PeriodCard.vue';
import { fmtDate, fmtDelta, fmtNum, fmtQty, KIND_LABELS } from '@/lib/format';
import { online, dirtyForms } from '@/lib/online';

const props = defineProps<{ patient: any; timeline: any; menuVersions: any[]; foods: string[]; idempotencyKey: string }>();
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
    idempotency_key: props.idempotencyKey,
});
watch(() => form.isDirty, (d) => (d ? dirtyForms.add('visit') : dirtyForms.delete('visit')));
onBeforeUnmount(() => dirtyForms.delete('visit'));

const version = computed(() => props.menuVersions.find((v) => v.id === form.menu_version_id) ?? null);

// Personalizzazione per alimento e pasto: si applica a tutti i giorni in cui compare.
// Per ogni alimento: quantità, sostituzione del principale, alternative autorizzate (togliere/aggiungere).
type Alt = { food: string; quantity: string; unit: string; mode: string };
const plain = (q: string | null) => (q === null || q === '' ? '' : String(Number(String(q).replace(',', '.'))).replace('.', ','));
const num = (q: string | null) => (q === null || q === '' ? null : Number(String(q).replace(',', '.')));
const altSig = (alts: Alt[]) => JSON.stringify(alts.filter((a) => a.food.trim()).map((a) => [a.food.trim().toLowerCase(), a.mode, a.mode === 'fixed' ? num(a.quantity) : null, a.mode === 'fixed' ? a.unit : null]));
const groups = computed(() => {
    if (!version.value) return [];
    const map = new Map<string, any>();
    for (const it of version.value.items) {
        if (it.mode === 'text') continue;
        const alts: Alt[] = (it.alternatives ?? []).map((a: any) => ({ food: a.food, quantity: plain(a.quantity), unit: a.unit ?? 'g', mode: a.mode }));
        const key = `${it.meal_key}|${it.food}|${it.quantity}|${it.unit}|${it.mode}|${altSig(alts)}`;
        if (!map.has(key)) map.set(key, { key, meal_key: it.meal_key, food: it.food, quantity: it.quantity, unit: it.unit, mode: it.mode, alts, ids: [] as number[] });
        map.get(key).ids.push(it.id);
    }
    const order = ['colazione', 'spuntino', 'pranzo', 'merenda', 'cena'];
    return [...map.values()].sort((a, b) => order.indexOf(a.meal_key) - order.indexOf(b.meal_key));
});
const custom = reactive<Record<string, { quantity: string; food: string; alts: Alt[]; open: boolean }>>({});
const resetCustom = () => {
    Object.keys(custom).forEach((k) => delete custom[k]);
    for (const g of groups.value) custom[g.key] = { quantity: '', food: '', alts: g.alts.map((a: Alt) => ({ ...a })), open: false };
};
watch(() => form.menu_version_id, () => { if (version.value) form.kind = version.value.kind; resetCustom(); }, { immediate: true });
const addAlt = (g: any) => custom[g.key].alts.push({ food: '', quantity: g.mode === 'fixed' ? plain(g.quantity) : '', unit: g.unit ?? 'g', mode: g.mode === 'fixed' ? 'fixed' : 'free' });
const changes = (g: any) => {
    const c = custom[g.key];
    if (!c) return null;
    const qty = g.mode === 'fixed' && c.quantity !== '' && num(c.quantity) !== num(g.quantity) ? c.quantity : null;
    const food = c.food.trim() && c.food.trim().toLowerCase() !== String(g.food).toLowerCase() ? c.food.trim() : null;
    const altsChanged = altSig(c.alts) !== altSig(g.alts);
    return qty || food || altsChanged ? { qty, food, alts: altsChanged ? c.alts.filter((a) => a.food.trim()) : null } : null;
};
// Quote giornaliere (limite massimo): quantità e misure pratiche personalizzabili per il paziente.
const allowanceCustom = reactive<Record<number, { quantity: string; portions: string }>>({});
watch(() => form.menu_version_id, () => {
    Object.keys(allowanceCustom).forEach((k) => delete allowanceCustom[Number(k)]);
    for (const q of version.value?.allowances ?? []) allowanceCustom[q.id] = { quantity: '', portions: '' };
}, { immediate: true });
const allowanceChanges = computed(() => (version.value?.allowances ?? []).map((q: any) => {
    const c = allowanceCustom[q.id];
    if (!c) return null;
    const quantity = c.quantity !== '' && num(c.quantity) !== num(q.quantity) ? c.quantity : null;
    const portions = q.portion_label && c.portions !== '' && num(c.portions) !== num(q.portions) ? c.portions : null;
    return quantity || portions ? { q, quantity, portions } : null;
}).filter(Boolean) as { q: any; quantity: string | null; portions: string | null }[]);
const customized = computed(() => groups.value.map((g) => ({ g, c: changes(g) })).filter((x) => x.c));
const describe = ({ g, c }: any) => {
    const parts: string[] = [];
    if (c.food) parts.push(`${g.food} → ${c.food}`);
    if (c.qty) parts.push(`${fmtQty(g.quantity, g.unit)} → ${c.qty} ${g.unit ?? ''}`.trim());
    if (c.alts) parts.push(c.alts.length ? `alternative: ${c.alts.map((a: Alt) => `${a.food} ${fmtQty(a.quantity, a.unit, a.mode)}`.trim()).join(', ')}` : 'nessuna alternativa');
    return `${mealLabel[g.meal_key]}: ${[c.food ? null : g.food, ...parts].filter(Boolean).join(' · ')}`;
};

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
                overrides: customized.value.flatMap(({ g, c }: any) => g.ids.map((id: number) => ({
                    menu_item_id: id, quantity: c.qty, food: c.food,
                    alternatives: c.alts ? c.alts.map((a: Alt) => ({ food: a.food.trim(), mode: a.mode, quantity: a.mode === 'fixed' ? a.quantity : null, unit: a.mode === 'fixed' ? a.unit : null })) : null,
                }))),
                allowances: allowanceChanges.value.map((x) => ({ allowance_id: x.q.id, quantity: x.quantity, portions: x.portions })),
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
                        <h3 class="font-semibold">Personalizza menu</h3>
                        <p class="muted">Quantità, sostituzione dell'alimento e alternative autorizzate (es. togliere il pesce per un'allergia). La modifica vale per l'alimento in quel pasto in tutti i giorni del menu. Il catalogo non viene modificato.</p>
                        <datalist id="visit-foods"><option v-for="f in props.foods" :key="f" :value="f" /></datalist>
                        <div v-for="g in groups" :key="g.key" :class="['border-b border-slate-100 py-1', changes(g) && 'bg-amber-50']">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="w-24 shrink-0 text-sm text-slate-600">{{ mealLabel[g.meal_key] }}</span>
                                <label :for="`ov-${g.key}`" class="min-w-0 flex-1 basis-40">
                                    <span :class="custom[g.key]?.food && 'line-through'">{{ g.food }}</span>
                                    <strong v-if="custom[g.key]?.food"> {{ custom[g.key].food }}</strong>
                                    <span class="muted"> ({{ g.mode === 'fixed' ? `standard ${fmtQty(g.quantity, g.unit)}` : 'quantità libera' }})</span>
                                    <span v-if="custom[g.key]?.alts.length" class="block text-sm text-slate-700">oppure {{ custom[g.key].alts.filter((a) => a.food).map((a) => `${a.food} ${fmtQty(a.quantity, a.unit, a.mode)}`.trim()).join(' · ') }}</span>
                                </label>
                                <div class="ml-auto flex items-center gap-2">
                                    <template v-if="g.mode === 'fixed'">
                                        <input :id="`ov-${g.key}`" v-model="custom[g.key].quantity" inputmode="decimal" class="input !w-24" :placeholder="plain(g.quantity)" />
                                        <span class="w-8 text-sm">{{ g.unit }}</span>
                                    </template>
                                    <button type="button" class="btn-secondary !min-h-9 !px-2 !py-1 text-sm" :aria-expanded="custom[g.key]?.open" :aria-label="`Alternative e sostituzione: ${g.food}`" @click="custom[g.key].open = !custom[g.key].open">Alternative</button>
                                </div>
                            </div>
                            <div v-if="custom[g.key]?.open" class="mt-2 space-y-2 border-l-4 border-brand-100 pl-3">
                                <label class="flex flex-wrap items-center gap-2 text-sm">Sostituisci {{ g.food }} con
                                    <input v-model="custom[g.key].food" list="visit-foods" class="input !w-56" placeholder="(lascia vuoto per non cambiare)" :aria-label="`Sostituisci ${g.food} con`" />
                                </label>
                                <div v-for="(a, ai) in custom[g.key].alts" :key="ai" class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm text-slate-600">oppure</span>
                                    <input v-model="a.food" list="visit-foods" class="input !w-48" placeholder="Alimento alternativo" :aria-label="`Alternativa ${Number(ai) + 1} a ${g.food}`" />
                                    <template v-if="a.mode === 'fixed'">
                                        <input v-model="a.quantity" inputmode="decimal" class="input !w-20" aria-label="Quantità alternativa" />
                                        <input v-model="a.unit" class="input !w-16" aria-label="Unità alternativa" />
                                    </template>
                                    <span v-else class="text-sm">quantità libera</span>
                                    <button type="button" class="btn-danger !min-h-9 !px-2 !py-1" :aria-label="`Togli alternativa ${a.food || Number(ai) + 1}`" @click="custom[g.key].alts.splice(ai, 1)">✕</button>
                                </div>
                                <button type="button" class="btn-secondary !min-h-9 !py-1 text-sm" @click="addAlt(g)">+ Alternativa</button>
                            </div>
                        </div>
                        <div v-if="version.allowances?.length" class="space-y-2 pt-2">
                            <h3 class="font-semibold">Da distribuire nella giornata (limite massimo)</h3>
                            <div v-for="q in version.allowances" :key="q.id" :class="['flex flex-wrap items-center gap-2 border-b border-slate-100 py-1', allowanceChanges.some((x) => x.q.id === q.id) && 'bg-amber-50']">
                                <label :for="`aq-${q.id}`" class="min-w-0 flex-1 basis-40">{{ q.food }} <span class="muted">(standard max {{ fmtQty(q.quantity, q.unit) }}<template v-if="q.portion_label"> = {{ plain(q.portions) }} {{ q.portion_label }}</template>)</span></label>
                                <div class="ml-auto flex items-center gap-2">
                                    <input :id="`aq-${q.id}`" v-model="allowanceCustom[q.id].quantity" inputmode="decimal" class="input !w-20" :placeholder="plain(q.quantity)" />
                                    <span class="text-sm">{{ q.unit }}</span>
                                    <template v-if="q.portion_label">
                                        <span class="text-sm">=</span>
                                        <input v-model="allowanceCustom[q.id].portions" inputmode="decimal" class="input !w-16" :placeholder="plain(q.portions)" :aria-label="`${q.food}: numero di ${q.portion_label}`" />
                                        <span class="text-sm">{{ q.portion_label }}</span>
                                    </template>
                                </div>
                            </div>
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
                <template v-if="allowanceChanges.length"><dt class="muted">Quote giornaliere</dt><dd><span v-for="x in allowanceChanges" :key="x.q.id" class="block">{{ x.q.food }}: max {{ x.quantity ?? plain(x.q.quantity) }} {{ x.q.unit }}<template v-if="x.q.portion_label"> = {{ x.portions ?? plain(x.q.portions) }} {{ x.q.portion_label }}</template></span></dd></template>
                <template v-if="customized.length"><dt class="muted">Personalizzazioni</dt><dd><span v-for="x in customized" :key="x.g.key" class="block">{{ describe(x) }}</span></dd></template>
            </dl>
            <p v-for="(m, k) in form.errors" :key="k" class="error">{{ m }}</p>
            <div class="flex gap-2">
                <button type="button" class="btn-secondary" @click="step = 'edit'">Modifica</button>
                <button type="button" class="btn-primary" :disabled="form.processing || !online" @click="submit">{{ form.processing ? 'Salvataggio…' : 'Conferma e salva' }}</button>
            </div>
        </section>
    </ProLayout>
</template>
