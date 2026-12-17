<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import Field from '@/components/Field.vue';
import { online } from '@/lib/online';

type Food = { id: number; name: string; default_unit: string; uses: number; versions: number; in_published: boolean };
const props = defineProps<{ foods: Food[]; filters: { q: string } }>();
const page = usePage();
const q = ref(props.filters.q);
const search = () => router.get('/foods', { q: q.value || undefined }, { preserveState: true, replace: true });

const showNew = ref(false);
const create = useForm({ name: '', default_unit: 'g' });
const submitNew = () => create.post('/foods', { preserveScroll: true, onSuccess: () => { create.reset(); showNew.value = false; } });

// Una sola riga alla volta in modifica o in unione.
const editing = ref<number | null>(null);
const edit = useForm({ name: '', default_unit: '' });
const startEdit = (f: Food) => { merging.value = null; editing.value = f.id; edit.name = f.name; edit.default_unit = f.default_unit; edit.clearErrors(); };
const saveEdit = (f: Food) => edit.patch(`/foods/${f.id}`, { preserveScroll: true, onSuccess: () => (editing.value = null) });

const merging = ref<number | null>(null);
const merge = useForm({ into_id: null as number | null });
const startMerge = (f: Food) => { editing.value = null; merging.value = f.id; merge.into_id = null; merge.clearErrors(); };
const others = (f: Food) => allFoods.value.filter((o) => o.id !== f.id);
const allFoods = computed(() => props.foods);
const doMerge = (f: Food) => {
    const into = props.foods.find((o) => o.id === merge.into_id);
    if (!into || !window.confirm(`Unire «${f.name}» in «${into.name}»? I menu che usano «${f.name}» useranno «${into.name}» e «${f.name}» sparirà dall'elenco.`)) return;
    merge.post(`/foods/${f.id}/merge`, { preserveScroll: true, onSuccess: () => (merging.value = null) });
};
const remove = (f: Food) => window.confirm(`Eliminare «${f.name}»?`) && router.delete(`/foods/${f.id}`, { preserveScroll: true });

const usage = (f: Food) => (f.uses ? `Usato ${f.uses} ${f.uses === 1 ? 'volta' : 'volte'} in ${f.versions} ${f.versions === 1 ? 'versione' : 'versioni'} di menu` : 'Non usato');
const pageError = computed(() => (page.props.errors as Record<string, string>)?.food);
</script>

<template>
    <ProLayout title="Alimenti" back="/menus">
        <template #actions><button class="btn-primary" :aria-expanded="showNew" @click="showNew = !showNew">+ Nuovo alimento</button></template>

        <p class="muted">Gli alimenti compaiono come suggerimenti nell'editor dei menu. Nascono anche scrivendo un nome nuovo nell'editor. Rinominare o unire non cambia le prescrizioni già consegnate.</p>

        <form v-if="showNew" class="card grid gap-3 sm:grid-cols-[2fr_1fr_auto] sm:items-end" @submit.prevent="submitNew">
            <Field id="fname" label="Nome *" :error="create.errors.name" v-slot="s"><input id="fname" v-model="create.name" class="input" :aria-describedby="s.describedby" /></Field>
            <Field id="funit" label="Unità predefinita" :error="create.errors.default_unit" v-slot="s"><input id="funit" v-model="create.default_unit" class="input" :aria-describedby="s.describedby" /></Field>
            <button class="btn-primary" :disabled="create.processing || !online">Aggiungi</button>
        </form>

        <form role="search" class="flex gap-2" @submit.prevent="search">
            <label for="fq" class="sr-only">Cerca alimento</label>
            <input id="fq" v-model="q" type="search" class="input flex-1" placeholder="Cerca alimento" />
            <button class="btn-secondary">Cerca</button>
        </form>

        <p v-if="pageError" role="alert" class="card border-red-300 text-red-800">{{ pageError }}</p>

        <ul class="space-y-2">
            <li v-for="f in props.foods" :key="f.id" class="card space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="min-w-0 flex-1 basis-48">
                        <span class="font-semibold">{{ f.name }}</span> <span class="chip bg-slate-100 text-slate-700">{{ f.default_unit }}</span>
                        <span class="muted block text-sm">{{ usage(f) }}</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary !min-h-9 !py-1" :aria-expanded="editing === f.id" :aria-label="`Modifica ${f.name}`" @click="editing === f.id ? (editing = null) : startEdit(f)">Modifica</button>
                        <button v-if="props.foods.length > 1" type="button" class="btn-secondary !min-h-9 !py-1" :aria-expanded="merging === f.id" :aria-label="`Unisci ${f.name} a un altro alimento`" @click="merging === f.id ? (merging = null) : startMerge(f)">Unisci…</button>
                        <button v-if="!f.uses" type="button" class="btn-danger !min-h-9 !py-1" :aria-label="`Elimina ${f.name}`" :disabled="!online" @click="remove(f)">Elimina</button>
                    </div>
                </div>

                <form v-if="editing === f.id" class="grid gap-2 border-t border-slate-100 pt-2 sm:grid-cols-[2fr_1fr_auto] sm:items-end" @submit.prevent="saveEdit(f)">
                    <Field :id="`en-${f.id}`" label="Nome" :error="edit.errors.name" v-slot="s"><input :id="`en-${f.id}`" v-model="edit.name" class="input" :aria-describedby="s.describedby" /></Field>
                    <Field :id="`eu-${f.id}`" label="Unità predefinita" :error="edit.errors.default_unit" v-slot="s"><input :id="`eu-${f.id}`" v-model="edit.default_unit" class="input" :aria-describedby="s.describedby" /></Field>
                    <button class="btn-primary" :disabled="edit.processing || !online">Salva</button>
                    <p v-if="f.in_published" class="text-sm text-amber-800 sm:col-span-3">Il nuovo nome compare anche nelle versioni di menu già pubblicate. Le prescrizioni consegnate ai pazienti restano con il nome di allora.</p>
                </form>

                <form v-if="merging === f.id" class="grid gap-2 border-t border-slate-100 pt-2 sm:grid-cols-[2fr_auto] sm:items-end" @submit.prevent="doMerge(f)">
                    <Field :id="`m-${f.id}`" :label="`Unisci «${f.name}» in`" :error="merge.errors.into_id" hint="Per i doppioni (es. «pesce» e «Pesce»): resta l'alimento scelto." v-slot="s">
                        <select :id="`m-${f.id}`" v-model="merge.into_id" class="input" :aria-describedby="s.describedby">
                            <option :value="null">Seleziona…</option>
                            <option v-for="o in others(f)" :key="o.id" :value="o.id">{{ o.name }}</option>
                        </select>
                    </Field>
                    <button class="btn-primary" :disabled="!merge.into_id || merge.processing || !online">Unisci</button>
                </form>
            </li>
            <li v-if="!props.foods.length" class="card muted">Nessun alimento{{ props.filters.q ? ' trovato' : '' }}.</li>
        </ul>
    </ProLayout>
</template>
