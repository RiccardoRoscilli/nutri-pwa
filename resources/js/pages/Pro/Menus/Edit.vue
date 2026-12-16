<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import { fmtDate, fmtQty, KIND_LABELS } from '@/lib/format';
import { online, dirtyForms } from '@/lib/online';

const props = defineProps<{ version: any; mealKeys: { key: string; label: string }[]; foods: string[] }>();
const v = props.version;
const editable = v.status === 'draft';
const form = useForm({
    days: v.days as number,
    notes: v.notes ?? '',
    items: v.items.map((i: any) => ({ day: i.day, meal_key: i.meal_key, food: i.food ?? '', quantity: i.quantity ?? '', unit: i.unit ?? 'g', mode: i.mode, note: i.note ?? '' })),
});
watch(() => form.isDirty, (d) => (d ? dirtyForms.add('menu') : dirtyForms.delete('menu')));
onBeforeUnmount(() => dirtyForms.delete('menu'));

const day = ref(1);
const itemsFor = (meal: string) => form.items.map((it: any, idx: number) => ({ it, idx })).filter((x: any) => x.it.day === day.value && x.it.meal_key === meal);
const add = (meal: string) => form.items.push({ day: day.value, meal_key: meal, food: '', quantity: '', unit: 'g', mode: 'fixed', note: '' });
const copyDayToAll = () => {
    if (!confirm(`Copiare il giorno ${day.value} su tutti gli altri giorni? Gli altri giorni verranno sostituiti.`)) return;
    const src = form.items.filter((i: any) => i.day === day.value);
    form.items = [...src];
    for (let d = 1; d <= form.days; d++) if (d !== day.value) src.forEach((i: any) => form.items.push({ ...i, day: d }));
};
const save = () => form.put(`/menu-versions/${v.id}`, { preserveScroll: true, onSuccess: () => { dirtyForms.delete('menu'); form.defaults(); } });
const dup = useForm({ code: '', name: '' });
const showDup = ref(false);
const errorList = computed(() => Object.values(form.errors));
const confirm = (msg: string) => window.confirm(msg);
</script>

<template>
    <ProLayout :title="`${v.menu.code} · versione ${v.version}`" back="/menus">
        <section class="card flex flex-wrap items-center gap-2">
            <span class="font-semibold">{{ v.menu.name }}</span>
            <span class="chip bg-slate-100 text-slate-700">{{ KIND_LABELS[v.menu.kind] }}</span>
            <span :class="['chip', editable ? 'bg-amber-100 text-amber-900' : 'bg-green-100 text-green-900']">{{ editable ? 'Bozza' : v.status === 'published' ? `Pubblicata il ${fmtDate(v.published_at)}` : 'Archiviata' }}</span>
            <div class="ml-auto flex flex-wrap gap-2">
                <button v-if="editable" class="btn-primary" :disabled="form.processing || !online || form.isDirty" :title="form.isDirty ? 'Salva prima di pubblicare' : ''"
                    @click="confirm('Pubblicare la versione? Non sarà più modificabile.') && router.post(`/menu-versions/${v.id}/publish`)">Pubblica</button>
                <button class="btn-secondary" :aria-expanded="showDup" @click="showDup = !showDup">Duplica come nuovo schema</button>
            </div>
        </section>
        <form v-if="showDup" class="card grid gap-2 sm:grid-cols-3" @submit.prevent="dup.post(`/menu-versions/${v.id}/duplicate`)">
            <input v-model="dup.code" class="input font-mono" placeholder="Nuova sigla" aria-label="Nuova sigla" />
            <input v-model="dup.name" class="input" placeholder="Nome" aria-label="Nome" />
            <button class="btn-primary" :disabled="dup.processing || !online">Duplica</button>
            <p v-for="(m, k) in dup.errors" :key="k" class="error sm:col-span-3">{{ m }}</p>
        </form>
        <p v-if="!editable" class="card bg-slate-50">Versione non modificabile: le prescrizioni consegnate ne conservano una copia. Per cambiare il menu crea una <strong>nuova versione</strong> dal catalogo.</p>

        <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="Giorni">
            <button v-for="d in form.days" :key="d" role="tab" :aria-selected="day === d" :class="['btn !min-h-10 !px-3', day === d ? 'bg-brand-700 text-white' : 'border border-slate-300 bg-white']" @click="day = d">G{{ d }}</button>
            <template v-if="editable">
                <label class="ml-2 flex items-center gap-1 text-sm">Giorni <input v-model.number="form.days" type="number" min="1" max="14" class="input !w-20" /></label>
                <button type="button" class="btn-secondary !min-h-10" @click="copyDayToAll">Copia giorno su tutti</button>
            </template>
        </div>

        <datalist id="foods"><option v-for="f in props.foods" :key="f" :value="f" /></datalist>
        <section v-for="m in props.mealKeys" :key="m.key" class="card space-y-2">
            <h2 class="font-semibold">{{ m.label }}</h2>
            <template v-if="editable">
                <div v-for="{ it, idx } in itemsFor(m.key)" :key="idx" class="grid grid-cols-2 gap-2 border-b border-slate-100 pb-2 sm:grid-cols-[2fr_1fr_1fr_1fr_2fr_auto]">
                    <input v-model="it.food" list="foods" class="input col-span-2 sm:col-span-1" placeholder="Alimento" :aria-label="`Alimento ${m.label}`" />
                    <select v-model="it.mode" class="input" aria-label="Tipo quantità"><option value="fixed">Quantità</option><option value="free">Libera</option><option value="text">Solo testo</option></select>
                    <input v-model="it.quantity" :disabled="it.mode !== 'fixed'" inputmode="decimal" class="input" placeholder="Qtà" aria-label="Quantità" />
                    <input v-model="it.unit" :disabled="it.mode !== 'fixed'" class="input" placeholder="Unità" aria-label="Unità" />
                    <input v-model="it.note" class="input col-span-2 sm:col-span-1" placeholder="Preparazione / alternative autorizzate" aria-label="Note" />
                    <button type="button" class="btn-danger col-span-2 sm:col-span-1" :aria-label="`Rimuovi ${it.food || 'alimento'}`" @click="form.items.splice(idx, 1)">✕</button>
                </div>
                <button type="button" class="btn-secondary !min-h-10" @click="add(m.key)">+ Alimento</button>
            </template>
            <ul v-else class="space-y-1">
                <li v-for="{ it } in itemsFor(m.key)" :key="it.food + it.quantity">{{ it.food }} <strong>{{ fmtQty(it.quantity, it.unit, it.mode) }}</strong> <span v-if="it.note" class="muted">— {{ it.note }}</span></li>
                <li v-if="!itemsFor(m.key).length" class="muted">—</li>
            </ul>
        </section>

        <section class="card"><label for="vnotes" class="label">Note della versione</label><textarea id="vnotes" v-model="form.notes" :disabled="!editable" rows="2" class="input" /></section>
        <div v-if="errorList.length" role="alert" class="card border-red-300 text-red-800"><p v-for="(e, i) in errorList.slice(0, 5)" :key="i">{{ e }}</p></div>
        <div v-if="editable" class="pb-safe sticky bottom-14 z-10 md:bottom-0"><button class="btn-primary w-full shadow md:w-auto" :disabled="form.processing || !online" @click="save">Salva bozza</button></div>
    </ProLayout>
</template>
