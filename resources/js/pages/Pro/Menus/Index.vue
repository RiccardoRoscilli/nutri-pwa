<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import Field from '@/components/Field.vue';
import { KIND_LABELS } from '@/lib/format';
import { online } from '@/lib/online';

const props = defineProps<{ menus: any[]; filters: { q: string; kind: string | null } }>();
const q = ref(props.filters.q);
const kind = ref(props.filters.kind ?? '');
const search = () => router.get('/menus', { q: q.value, kind: kind.value || undefined }, { preserveState: true, replace: true });
const showNew = ref(false);
const form = useForm({ code: '', name: '', kind: 'module', is_initial: false, description: '', days: 7 });
const statusLabel: Record<string, string> = { draft: 'Bozza', published: 'Pubblicato', archived: 'Archiviato' };
const statusClass: Record<string, string> = { draft: 'bg-amber-100 text-amber-900', published: 'bg-green-100 text-green-900', archived: 'bg-slate-200 text-slate-700' };
const confirm = (msg: string) => window.confirm(msg);
</script>

<template>
    <ProLayout title="Catalogo menu">
        <template #actions>
            <Link href="/foods" class="btn-secondary">Alimenti</Link>
            <button class="btn-primary" :aria-expanded="showNew" @click="showNew = !showNew">+ Nuovo menu</button>
        </template>
        <form v-if="showNew" class="card grid gap-3 sm:grid-cols-3" @submit.prevent="form.post('/menus')">
            <Field id="code" label="Sigla *" :error="form.errors.code" v-slot="s"><input id="code" v-model="form.code" class="input font-mono uppercase" :aria-describedby="s.describedby" /></Field>
            <Field id="name" label="Nome *" :error="form.errors.name" v-slot="s"><input id="name" v-model="form.name" class="input" :aria-describedby="s.describedby" /></Field>
            <Field id="kind" label="Categoria" v-slot="s"><select id="kind" v-model="form.kind" class="input" :aria-describedby="s.describedby"><option v-for="(l, k) in KIND_LABELS" :key="k" :value="k">{{ l }}</option></select></Field>
            <Field id="days" label="Giorni dello schema" :error="form.errors.days" v-slot="s"><input id="days" v-model.number="form.days" type="number" min="1" max="14" class="input" :aria-describedby="s.describedby" /></Field>
            <label class="flex min-h-11 items-center gap-2 self-end"><input v-model="form.is_initial" type="checkbox" class="h-5 w-5" /> Primo modulo comune</label>
            <Field id="desc" label="Descrizione" v-slot="s"><input id="desc" v-model="form.description" class="input" :aria-describedby="s.describedby" /></Field>
            <button class="btn-primary sm:col-span-3 sm:w-fit" :disabled="form.processing || !online">Crea e compila</button>
        </form>

        <form role="search" class="flex flex-wrap gap-2" @submit.prevent="search">
            <label for="mq" class="sr-only">Cerca per sigla</label>
            <input id="mq" v-model="q" type="search" class="input flex-1" placeholder="Cerca per sigla o nome" />
            <label for="mk" class="sr-only">Categoria</label>
            <select id="mk" v-model="kind" class="input !w-auto" @change="search"><option value="">Tutte le categorie</option><option v-for="(l, k) in KIND_LABELS" :key="k" :value="k">{{ l }}</option></select>
            <button class="btn-secondary">Cerca</button>
        </form>

        <div class="grid gap-2 md:grid-cols-2">
            <article v-for="m in props.menus" :key="m.id" class="card space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-lg font-bold">{{ m.code }}</span>
                    <span :class="['chip', statusClass[m.status]]">{{ statusLabel[m.status] }}</span>
                    <span v-if="m.is_initial" class="chip bg-brand-100 text-brand-800">Comune</span>
                    <span class="chip bg-slate-100 text-slate-700">{{ KIND_LABELS[m.kind] }}</span>
                </div>
                <div>{{ m.name }}</div>
                <ul class="text-sm">
                    <li v-for="v in m.versions" :key="v.id"><Link :href="`/menu-versions/${v.id}`" class="underline">Versione {{ v.version }}</Link> — {{ statusLabel[v.status] }}</li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <button class="btn-secondary !min-h-9 !py-1" :disabled="!online" @click="router.post(`/menus/${m.id}/versions`)">Nuova versione</button>
                    <button v-if="m.status !== 'archived'" class="btn-danger !min-h-9 !py-1" :disabled="!online" @click="confirm('Archiviare il menu? Le prescrizioni già consegnate restano invariate.') && router.post(`/menus/${m.id}/archive`, {}, { preserveScroll: true })">Archivia</button>
                </div>
            </article>
        </div>
        <p v-if="!props.menus.length" class="muted">Nessun menu trovato.</p>
    </ProLayout>
</template>
