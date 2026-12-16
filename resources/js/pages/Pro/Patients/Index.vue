<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import PatientCard from '@/components/PatientCard.vue';

const props = defineProps<{ patients: { data: any[]; links: { url: string | null; label: string; active: boolean }[]; total: number }; q: string }>();
const q = ref(props.q);
const search = () => router.get('/patients', { q: q.value }, { preserveState: true, replace: true });
</script>

<template>
    <ProLayout title="Pazienti">
        <template #actions><Link href="/patients/create" class="btn-primary">+ Nuovo</Link></template>
        <form role="search" class="flex gap-2" @submit.prevent="search">
            <label for="q" class="sr-only">Cerca</label>
            <input id="q" v-model="q" type="search" class="input" placeholder="Nome, cognome, CF o codice" />
            <button class="btn-secondary">Cerca</button>
        </form>
        <p class="muted" aria-live="polite">{{ props.patients.total }} pazienti</p>
        <div class="grid gap-2 md:grid-cols-2">
            <PatientCard v-for="p in props.patients.data" :key="p.id" :p="p" />
        </div>
        <nav v-if="props.patients.links.length > 3" aria-label="Paginazione" class="flex flex-wrap gap-1">
            <template v-for="l in props.patients.links" :key="l.label">
                <Link v-if="l.url" :href="l.url" :class="['btn-secondary !min-h-10 !px-3', l.active && '!bg-brand-700 !text-white']" :aria-current="l.active ? 'page' : undefined"><span v-html="l.label" /></Link>
            </template>
        </nav>
    </ProLayout>
</template>
