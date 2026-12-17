<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import PatientForm from '@/components/PatientForm.vue';
import PeriodCard from '@/components/PeriodCard.vue';
import WeightChart from '@/components/WeightChart.vue';
import { fmtDate, fmtDelta, fmtNum, EVENT_LABELS } from '@/lib/format';
import { online } from '@/lib/online';

const props = defineProps<{ tab: string; patient: any; therapies: any[]; timeline: any; labReports: any[]; labTests: any[]; labImport: boolean; documents: any; portal: any }>();
const page = usePage<any>();
const tabs = [
    { key: 'controlli', label: 'Controlli' }, { key: 'profilo', label: 'Profilo' }, { key: 'esami', label: 'Esami' },
    { key: 'documenti', label: 'Documenti' }, { key: 'portale', label: 'Portale' },
];
const current = ref(tabs.some((t) => t.key === props.tab) ? props.tab : 'controlli');
const select = (k: string) => {
    current.value = k;
    history.replaceState(history.state, '', `?tab=${k}`);
};
const last = computed(() => props.timeline.visits[0] ?? null);
const result = computed(() => page.props.flash?.result);

// Correzione peso
const correcting = ref<number | null>(null);
const corr = useForm({ weight_kg: '', reason: '' });
const startCorrect = (v: any) => { correcting.value = v.id; corr.weight_kg = String(v.weight_kg).replace('.', ','); corr.reason = ''; };

// Terapie
const th = useForm({ name: '', dose: '', frequency: '', starts_on: '', ends_on: '', notes: '' });

// Esami
const lab = useForm({ collected_on: '', laboratory: '', notes: '', results: [] as any[] });
const resetLab = () => { lab.results = props.labTests.map((t) => ({ lab_test_id: t.id, value: '', unit: t.default_unit ?? '', reference_range: '' })); };
resetLab();
const testById = (id: number) => props.labTests.find((t) => t.id === id);

// Lettura automatica del referto: riempie il modulo, non salva. La professionista controlla e salva.
const reading = ref(false);
const readError = ref('');
const readInfo = ref<{ filled: number; unmatched: any[]; file: string } | null>(null);
const readMarks = ref<Record<number, { source: string; unitDiffers: boolean }>>({});
const labOpen = ref(false);
const readReport = async (ev: Event) => {
    const input = ev.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    reading.value = true; readError.value = ''; readInfo.value = null;
    const body = new FormData();
    body.append('file', file);
    try {
        const res = await fetch(`/patients/${props.patient.id}/lab-reports/read`, {
            method: 'POST', body,
            headers: { 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? ''), Accept: 'application/json' },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            readError.value = data.message ?? 'Non sono riuscito a leggere il referto.';
            return;
        }
        resetLab();
        readMarks.value = {};
        if (data.collected_on) lab.collected_on = data.collected_on;
        if (data.laboratory) lab.laboratory = data.laboratory;
        for (const r of data.results) {
            const row = lab.results.find((x: any) => x.lab_test_id === r.lab_test_id);
            if (!row) continue;
            row.value = r.value; row.unit = r.unit ?? row.unit; row.reference_range = r.reference_range ?? '';
            readMarks.value[r.lab_test_id] = { source: r.source_name, unitDiffers: r.unit_differs };
        }
        readInfo.value = { filled: data.results.length, unmatched: data.unmatched, file: file.name };
    } catch {
        readError.value = 'Connessione assente o servizio non raggiungibile.';
    } finally {
        reading.value = false;
        input.value = '';
    }
};
const clearRead = () => { readMarks.value = {}; readInfo.value = null; };
const compareCodes = computed(() => {
    const codes = new Set<string>();
    props.labReports.forEach((r) => r.results.forEach((x: any) => codes.add(x.test_code)));
    return [...codes];
});
const cell = (r: any, code: string) => r.results.find((x: any) => x.test_code === code);

// Documenti
const ack = useForm({ document_version_id: props.documents.versions[0]?.id ?? '', explained_at: new Date().toISOString().slice(0, 10), mode: 'consegna_spiegazione', file: null as File | null });
const ackFile = ref<HTMLInputElement | null>(null);
const formsMissing = computed(() => [...new Set([...props.documents.forms.privacy.missing, ...props.documents.forms.consenso.missing])]);
const missingConsents = computed(() => props.documents.consents.filter((c: any) => !c.signed_on));
// Informativa e consenso si registrano di norma come firma: la modalità si imposta da sola, resta modificabile.
const pickDocument = () => {
    const kind = props.documents.versions.find((d: any) => d.id === ack.document_version_id)?.kind;
    ack.mode = kind === 'privacy' || kind === 'consenso' ? 'firma' : 'consegna_spiegazione';
};
const signForm = (kind: string) => {
    const v = props.documents.versions.find((d: any) => d.kind === kind);
    if (v) { ack.document_version_id = v.id; ack.mode = 'firma'; }
    document.getElementById('ack-doc')?.focus();
};
const submitAck = () => ack.post(`/patients/${props.patient.id}/acknowledgements`, {
    preserveScroll: true, forceFormData: true,
    onSuccess: () => { ack.file = null; if (ackFile.value) ackFile.value.value = ''; },
});
const MODE_LABELS: Record<string, string> = { consegna_spiegazione: 'consegna e spiegazione', consegna: 'solo consegna', firma: 'firmato' };

// Portale
const goals = useForm({ hydration_target: props.portal.hydration_target ?? '', weigh_days: [...props.portal.weigh_days] as number[], effective_from: new Date().toISOString().slice(0, 10) });
const days = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
const copy = async (t: string) => { await navigator.clipboard?.writeText(t); };
const confirm = (msg: string) => window.confirm(msg);
</script>

<template>
    <ProLayout :title="`${props.patient.last_name} ${props.patient.first_name}`" back="/patients" :new-visit-href="`/patients/${props.patient.id}/visits/create`">
        <section class="card flex flex-wrap items-center gap-x-6 gap-y-2">
            <div><span class="muted">Età</span><div class="font-semibold">{{ props.patient.age ?? '—' }}</div></div>
            <div><span class="muted">Ultimo peso</span><div class="font-semibold">{{ last ? `${fmtNum(last.weight_kg)} kg` : '—' }}</div></div>
            <div><span class="muted">Ultimo controllo</span><div class="font-semibold">{{ last ? fmtDate(last.visited_at) : '—' }}</div></div>
            <div><span class="muted">Variazione complessiva</span><div class="font-semibold">{{ props.timeline.overall ? `${fmtDelta(props.timeline.overall.delta_kg)} (${fmtNum(props.timeline.overall.delta_pct, 2)}%)` : '—' }}</div></div>
            <div><span class="muted">Periodo in corso</span><div class="font-semibold">{{ props.timeline.current_period?.menu_code ?? (props.timeline.current_period ? 'Fuori programma' : 'Nessuno') }}</div></div>
            <button v-if="missingConsents.length" type="button" class="basis-full rounded-lg bg-amber-50 px-3 py-2 text-left text-sm text-amber-900 ring-1 ring-amber-300" @click="select('documenti')">
                Manca la firma: {{ missingConsents.map((c: any) => c.label.toLowerCase()).join(' e ') }} →
            </button>
        </section>

        <div v-if="result && result.visit_id" class="card border-brand-600" role="status">
            Controllo registrato.
            <span v-if="result.delta_kg !== null">Variazione attribuita al periodo concluso: <strong>{{ fmtDelta(result.delta_kg) }} ({{ fmtNum(result.delta_pct, 2) }}%)</strong>.</span>
        </div>
        <div v-if="result && result.invite_url" class="card border-blue-400" role="status">
            <p class="font-medium">Link d'invito (mostrato una sola volta, valido 7 giorni):</p>
            <p class="break-all font-mono text-sm">{{ result.invite_url }}</p>
            <button class="btn-secondary mt-2" @click="copy(result.invite_url)">Copia link</button>
        </div>

        <div role="tablist" aria-label="Sezioni scheda" class="flex gap-1 overflow-x-auto border-b border-slate-200">
            <button v-for="t in tabs" :key="t.key" role="tab" :id="`tab-${t.key}`" :aria-selected="current === t.key" :aria-controls="`panel-${t.key}`"
                :class="['min-h-11 whitespace-nowrap border-b-2 px-3', current === t.key ? 'border-brand-700 font-semibold text-brand-800' : 'border-transparent text-slate-600']"
                @click="select(t.key)">{{ t.label }}</button>
        </div>

        <!-- CONTROLLI -->
        <section v-show="current === 'controlli'" id="panel-controlli" role="tabpanel" aria-labelledby="tab-controlli" class="space-y-4">
            <div class="card"><h2 class="mb-2 font-semibold">Andamento peso (controlli in studio)</h2><WeightChart :points="props.timeline.chart" /></div>
            <p v-if="!props.timeline.visits.length" class="card">Nessun controllo. Usa <strong>Nuovo controllo</strong> per registrare la prima visita e consegnare il primo menu.</p>
            <article v-for="v in props.timeline.visits" :key="v.id" class="card space-y-2">
                <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                    <h3 class="font-semibold">{{ fmtDate(v.visited_at) }}</h3>
                    <span class="text-lg font-semibold">{{ fmtNum(v.weight_kg) }} kg</span>
                    <span v-if="v.delta_from_previous" class="text-slate-700">{{ fmtDelta(v.delta_from_previous.delta_kg) }} dal precedente</span>
                    <span v-if="v.delta_from_start" class="muted">{{ fmtDelta(v.delta_from_start.delta_kg) }} dall'inizio</span>
                    <button class="btn-secondary ml-auto !min-h-9 !py-1" @click="startCorrect(v)">Correggi peso</button>
                </div>
                <form v-if="correcting === v.id" class="grid gap-2 sm:grid-cols-4" @submit.prevent="corr.patch(`/visits/${v.id}/weight`, { preserveScroll: true, onSuccess: () => (correcting = null) })">
                    <input v-model="corr.weight_kg" inputmode="decimal" class="input" aria-label="Peso corretto (kg)" />
                    <input v-model="corr.reason" class="input sm:col-span-2" placeholder="Motivo della correzione" aria-label="Motivo" />
                    <button class="btn-primary" :disabled="corr.processing || !online">Salva</button>
                    <p v-for="(m, k) in corr.errors" :key="k" class="error sm:col-span-4">{{ m }}</p>
                </form>
                <p v-if="v.notes" class="text-slate-700">{{ v.notes }}</p>
                <div v-if="v.closed_period"><div class="muted mb-1">Periodo concluso con questo controllo</div><PeriodCard :period="v.closed_period" /></div>
                <div v-if="v.opened_period"><div class="muted mb-1">Consegnato a questo controllo</div><PeriodCard :period="v.opened_period" :compact="v.opened_period.status === 'closed'" /></div>
                <p v-else class="muted">Nessun nuovo periodo aperto (controllo finale).</p>
            </article>
        </section>

        <!-- PROFILO -->
        <section v-show="current === 'profilo'" id="panel-profilo" role="tabpanel" aria-labelledby="tab-profilo" class="space-y-4">
            <PatientForm :initial="props.patient" :action="`/patients/${props.patient.id}`" method="patch" submit-label="Salva profilo" />
            <div class="card space-y-3">
                <h2 class="font-semibold">Terapie e integratori</h2>
                <ul class="space-y-1">
                    <li v-for="t in props.therapies" :key="t.id"><strong>{{ t.name }}</strong> {{ t.dose }} {{ t.frequency }} <span class="muted">{{ t.starts_on ? fmtDate(t.starts_on) : '' }}{{ t.ends_on ? ' → ' + fmtDate(t.ends_on) : '' }}</span></li>
                    <li v-if="!props.therapies.length" class="muted">Nessuna terapia registrata.</li>
                </ul>
                <form class="grid gap-2 sm:grid-cols-3" @submit.prevent="th.post(`/patients/${props.patient.id}/therapies`, { preserveScroll: true, onSuccess: () => th.reset() })">
                    <input v-model="th.name" class="input" placeholder="Farmaco / integratore" aria-label="Farmaco o integratore" />
                    <input v-model="th.dose" class="input" placeholder="Dose" aria-label="Dose" />
                    <input v-model="th.frequency" class="input" placeholder="Frequenza" aria-label="Frequenza" />
                    <input v-model="th.starts_on" type="date" class="input" aria-label="Inizio" />
                    <input v-model="th.ends_on" type="date" class="input" aria-label="Fine" />
                    <button class="btn-secondary" :disabled="th.processing || !online">Aggiungi terapia</button>
                    <p v-for="(m, k) in th.errors" :key="k" class="error sm:col-span-3">{{ m }}</p>
                </form>
            </div>
        </section>

        <!-- ESAMI -->
        <section v-show="current === 'esami'" id="panel-esami" role="tabpanel" aria-labelledby="tab-esami" class="space-y-4">
            <div v-if="props.labReports.length" class="card overflow-x-auto">
                <h2 class="mb-2 font-semibold">Confronto referti</h2>
                <table class="w-full min-w-max text-sm">
                    <caption class="sr-only">Valori per esame e data di prelievo</caption>
                    <thead><tr><th scope="col" class="p-2 text-left">Esame</th><th v-for="r in props.labReports" :key="r.id" scope="col" class="p-2 text-right">{{ fmtDate(r.collected_on) }}</th></tr></thead>
                    <tbody>
                        <tr v-for="c in compareCodes" :key="c" class="border-t border-slate-200">
                            <th scope="row" class="p-2 text-left font-medium">{{ props.labReports.flatMap((r) => r.results).find((x: any) => x.test_code === c)?.test }}</th>
                            <td v-for="r in props.labReports" :key="r.id" class="p-2 text-right">
                                <template v-if="cell(r, c)">{{ cell(r, c).value }} <span class="muted">{{ cell(r, c).unit }}</span></template>
                                <span v-else class="muted" title="Non rilevato">n.r.</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <details class="card" :open="labOpen" @toggle="labOpen = ($event.target as HTMLDetailsElement).open">
                <summary class="min-h-11 cursor-pointer font-semibold">+ Nuovo referto</summary>
                <div v-if="props.labImport" class="mt-3 rounded-lg border border-dashed border-slate-300 p-3">
                    <label for="lab-file" class="label">Leggi i valori dal referto (PDF o foto)</label>
                    <input id="lab-file" type="file" accept="application/pdf,image/*" class="block w-full text-sm" :disabled="reading || !online" @change="readReport" />
                    <p v-if="reading" class="muted mt-2" role="status">Lettura del referto in corso, può richiedere fino a un minuto…</p>
                    <p v-if="readError" class="error mt-2" role="alert">{{ readError }}</p>
                    <div v-if="readInfo" class="mt-2 space-y-1 text-sm" role="status">
                        <p><strong>{{ readInfo.filled }}</strong> valori letti da «{{ readInfo.file }}». Controllali uno per uno prima di salvare: quelli letti sono evidenziati.</p>
                        <p v-if="Object.values(readMarks).some((m) => m.unitDiffers)" class="text-amber-800">In ambra: unità diversa da quella abituale. Il valore non è stato convertito.</p>
                        <div v-if="readInfo.unmatched.length">
                            <p class="font-medium">Nel referto ma non nel tuo elenco esami (non verranno salvati):</p>
                            <ul class="muted list-inside list-disc">
                                <li v-for="(u, k) in readInfo.unmatched" :key="k">{{ u.name }}: {{ u.value }} {{ u.unit ?? '' }}</li>
                            </ul>
                        </div>
                        <button type="button" class="text-sm underline" @click="resetLab(); clearRead(); lab.collected_on = ''; lab.laboratory = ''">Svuota il modulo</button>
                    </div>
                    <p class="muted mt-2 text-xs">Il file viene inviato a Google Gemini per la lettura e non viene conservato nell'app.</p>
                </div>
                <form class="mt-3 space-y-3" @submit.prevent="lab.transform((d) => ({ ...d, results: d.results.filter((r: any) => r.value !== '') })).post(`/patients/${props.patient.id}/lab-reports`, { preserveScroll: true, onSuccess: () => { lab.reset(); resetLab(); clearRead(); } })">
                    <div class="grid gap-2 sm:grid-cols-3">
                        <div><label class="label" for="lab-date">Data prelievo</label><input id="lab-date" v-model="lab.collected_on" type="date" class="input" /></div>
                        <div><label class="label" for="lab-name">Laboratorio</label><input id="lab-name" v-model="lab.laboratory" class="input" /></div>
                    </div>
                    <p class="muted">Lascia vuoti gli esami non eseguiti: non verranno salvati come zero. Le unità sono modificabili.</p>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="(r, i) in lab.results" :key="r.lab_test_id" :class="['rounded-lg', readMarks[r.lab_test_id] ? (readMarks[r.lab_test_id].unitDiffers ? 'bg-amber-50 p-2 ring-1 ring-amber-300' : 'bg-emerald-50 p-2 ring-1 ring-emerald-200') : '']">
                            <div class="flex items-end gap-2">
                                <div class="flex-1"><label class="label" :for="`v-${i}`">{{ testById(r.lab_test_id)?.name }}</label><input :id="`v-${i}`" v-model="r.value" inputmode="decimal" class="input" /></div>
                                <div class="w-28"><label class="label" :for="`u-${i}`">Unità</label><input :id="`u-${i}`" v-model="r.unit" class="input" /></div>
                            </div>
                            <p v-if="readMarks[r.lab_test_id]" class="muted mt-1 text-xs">
                                Letto come «{{ readMarks[r.lab_test_id].source }}»<template v-if="r.reference_range"> · rif. {{ r.reference_range }}</template><template v-if="readMarks[r.lab_test_id].unitDiffers"> · unità abituale {{ testById(r.lab_test_id)?.default_unit }}</template>
                            </p>
                        </div>
                    </div>
                    <p v-for="(m, k) in lab.errors" :key="k" class="error">{{ m }}</p>
                    <button class="btn-primary" :disabled="lab.processing || !online">Salva referto</button>
                </form>
            </details>
            <p class="muted">Curve glicemiche/insulinemiche e allegati: previsti nella fase successiva.</p>
        </section>

        <!-- DOCUMENTI -->
        <section v-show="current === 'documenti'" id="panel-documenti" role="tabpanel" aria-labelledby="tab-documenti" class="space-y-4">
            <div class="card">
                <h2 class="mb-2 font-semibold">Menu consegnati</h2>
                <ul class="space-y-2">
                    <li v-for="p in props.documents.prescriptions" :key="p.id" class="flex flex-wrap items-center gap-2">
                        <span class="font-mono font-semibold">{{ p.code }} v{{ p.version }}</span>
                        <span class="muted">dal {{ fmtDate(p.starts_on) }} · {{ p.planned_days }} giorni</span>
                        <a :href="`/prescrizioni/${p.id}/stampa`" target="_blank" rel="noopener" class="underline">Stampa / PDF</a>
                    </li>
                    <li v-if="!props.documents.prescriptions.length" class="muted">Nessun menu consegnato.</li>
                </ul>
            </div>
            <div class="card space-y-2">
                <h2 class="font-semibold">Privacy e consenso informato</h2>
                <ul class="space-y-2">
                    <li v-for="c in props.documents.consents" :key="c.kind" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span :class="['inline-flex h-6 w-6 items-center justify-center rounded-full text-sm', c.signed_on ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800']" aria-hidden="true">{{ c.signed_on ? '✓' : '!' }}</span>
                        <span class="font-medium">{{ c.label }}</span>
                        <a v-if="props.documents.forms[c.kind]" :href="props.documents.forms[c.kind].url" class="text-sm underline">Scarica PDF da firmare<template v-if="props.documents.forms[c.kind].draft"> (bozza)</template></a>
                        <template v-if="c.signed_on">
                            <span class="muted">firmato il {{ fmtDate(c.signed_on) }}</span>
                            <a v-if="c.url" :href="c.url" target="_blank" rel="noopener" class="underline">Vedi copia firmata</a>
                            <span v-else class="text-sm text-amber-800">copia firmata non caricata</span>
                        </template>
                        <template v-else>
                            <span class="text-amber-800">manca la firma</span>
                            <button type="button" class="text-sm underline" @click="signForm(c.kind)">Registra la firma</button>
                        </template>
                    </li>
                </ul>
                <p v-if="props.documents.forms.consenso.draft" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-300">
                    Il testo del consenso informato è una bozza da validare: il PDF lo riporta finché non lo approvi in
                    <Link href="/studio" class="underline">Altro → Dati dello studio</Link>.
                </p>
                <div v-if="formsMissing.length" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-300">
                    Nei PDF da firmare restano righe da compilare a mano perché mancano:
                    <ul class="ml-5 list-disc"><li v-for="m in formsMissing" :key="m">{{ m }}</li></ul>
                </div>
            </div>
            <div class="card space-y-3">
                <h2 class="font-semibold">Vademecum e informative</h2>
                <ul class="space-y-1">
                    <li v-for="a in props.documents.acknowledgements" :key="a.id">
                        {{ a.title }} v{{ a.version }} — {{ fmtDate(a.explained_at) }} ({{ MODE_LABELS[a.mode] ?? a.mode }})
                        <a v-if="a.attachment" :href="a.attachment.url" target="_blank" rel="noopener" class="ml-1 underline">{{ a.attachment.mime === 'application/pdf' ? 'PDF' : 'Foto' }}</a>
                    </li>
                    <li v-if="!props.documents.acknowledgements.length" class="muted">Nessuna consegna registrata.</li>
                </ul>
                <form class="grid gap-2 sm:grid-cols-4" @submit.prevent="submitAck">
                    <select id="ack-doc" v-model="ack.document_version_id" class="input sm:col-span-2" aria-label="Documento" @change="pickDocument"><option v-for="d in props.documents.versions" :key="d.id" :value="d.id">{{ d.title }} v{{ d.version }}</option></select>
                    <input v-model="ack.explained_at" type="date" class="input" aria-label="Data" />
                    <select v-model="ack.mode" class="input" aria-label="Modalità"><option value="consegna_spiegazione">Consegna e spiegazione</option><option value="consegna">Solo consegna</option><option value="firma">Firma</option></select>
                    <div class="sm:col-span-4">
                        <label for="ack-file" class="label">Copia firmata (PDF o foto, facoltativa)</label>
                        <input id="ack-file" ref="ackFile" type="file" accept="application/pdf,image/*" class="block w-full text-sm" @change="ack.file = ($event.target as HTMLInputElement).files?.[0] ?? null" />
                        <p class="muted mt-1 text-xs">Dal telefono puoi scegliere un PDF o scattare una foto del foglio firmato. Il file resta nell'archivio privato dell'app.</p>
                    </div>
                    <p v-if="ack.progress" class="muted sm:col-span-4">Caricamento {{ ack.progress.percentage }}%</p>
                    <p v-for="(m, k) in ack.errors" :key="k" class="error sm:col-span-4">{{ m }}</p>
                    <button class="btn-secondary sm:col-span-4 sm:w-fit" :disabled="ack.processing || !online">Registra consegna</button>
                </form>
            </div>
        </section>

        <!-- PORTALE -->
        <section v-show="current === 'portale'" id="panel-portale" role="tabpanel" aria-labelledby="tab-portale" class="space-y-4">
            <div class="card space-y-2">
                <h2 class="font-semibold">Accesso del paziente</h2>
                <p v-if="props.portal.account">Account: <strong>{{ props.portal.account.email }}</strong> — {{ props.portal.account.status === 'active' ? 'attivo' : 'revocato' }}</p>
                <p v-else-if="props.portal.pending_invitation">Invito in attesa, scade il {{ fmtDate(props.portal.pending_invitation.expires_at) }}.</p>
                <p v-else class="muted">Nessun accesso attivo.</p>
                <div class="flex flex-wrap gap-2">
                    <button v-if="!props.portal.account || props.portal.account.status !== 'active'" class="btn-primary" :disabled="!online" @click="router.post(`/patients/${props.patient.id}/invitations`, {}, { preserveScroll: true })">Genera invito</button>
                    <button v-if="props.portal.account?.status === 'active'" class="btn-danger" :disabled="!online" @click="confirm('Revocare l\'accesso e chiudere tutte le sessioni del paziente?') && router.delete(`/patients/${props.patient.id}/account`, { preserveScroll: true })">Revoca accesso</button>
                </div>
            </div>
            <form class="card space-y-3" @submit.prevent="goals.post(`/patients/${props.patient.id}/goals`, { preserveScroll: true })">
                <h2 class="font-semibold">Obiettivi giornalieri</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="hyd">Obiettivo idrico (ml/giorno)</label><input id="hyd" v-model="goals.hydration_target" inputmode="numeric" class="input" placeholder="Nessun obiettivo" />
                        <p class="muted mt-1">Da assegnare solo se appropriato al paziente.</p><p v-if="goals.errors.hydration_target" class="error">{{ goals.errors.hydration_target }}</p></div>
                    <div><label class="label" for="eff">In vigore dal</label><input id="eff" v-model="goals.effective_from" type="date" class="input" /></div>
                </div>
                <fieldset><legend class="label">Giorni di pesata domiciliare</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="(d, i) in days" :key="d" class="flex min-h-11 items-center gap-1 rounded-lg border border-slate-300 px-3"><input v-model="goals.weigh_days" type="checkbox" :value="i + 1" class="h-5 w-5" />{{ d }}</label>
                    </div>
                </fieldset>
                <button class="btn-secondary" :disabled="goals.processing || !online">Salva obiettivi</button>
            </form>
            <div class="card">
                <h2 class="mb-2 font-semibold">Segnalazioni del paziente</h2>
                <ul class="space-y-2">
                    <li v-for="e in props.portal.events" :key="e.id" class="flex flex-wrap items-center gap-2">
                        <span :class="['chip', e.review_status === 'pending' ? 'bg-amber-100 text-amber-900' : 'bg-slate-200 text-slate-800']">{{ e.review_status === 'pending' ? 'Da vedere' : 'Presa in carico' }}</span>
                        <strong>{{ EVENT_LABELS[e.kind] }}</strong> {{ fmtDate(e.starts_on) }}<span v-if="e.ends_on"> → {{ fmtDate(e.ends_on) }}</span><span v-if="e.note" class="text-slate-700"> — {{ e.note }}</span>
                        <button v-if="e.review_status === 'pending'" class="btn-secondary !min-h-9 !py-1" @click="router.patch(`/patient-events/${e.id}/review`, {}, { preserveScroll: true })">Presa in carico</button>
                    </li>
                    <li v-if="!props.portal.events.length" class="muted">Nessuna segnalazione.</li>
                </ul>
            </div>
        </section>
    </ProLayout>
</template>
