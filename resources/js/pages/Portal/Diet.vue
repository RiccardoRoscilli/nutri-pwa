<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import PortalLayout from '@/layouts/PortalLayout.vue';
import MealCard from '@/components/MealCard.vue';
import { addDays, fmtLongDate } from '@/lib/format';

const props = defineProps<{ date: string; today: string; meals: any[]; prescriptionId: string | null; range: { min: string | null; max: string | null } }>();
const isFuture = computed(() => props.date > props.today);
const live = ref('');
const goTo = (e: Event) => {
    const v = (e.target as HTMLInputElement).value;
    if (v) router.get('/me/diet', { date: v });
};
</script>

<template>
    <PortalLayout title="Dieta">
        <template #header>
            <header class="px-4 pb-2 pt-4"><h1 class="text-2xl font-bold">La mia dieta</h1></header>
        </template>
        <nav class="flex items-center justify-between gap-2" aria-label="Navigazione per giorno">
            <Link :href="`/me/diet?date=${addDays(props.date, -1)}`" class="btn-secondary" aria-label="Giorno precedente" preserve-scroll>←</Link>
            <div class="text-center">
                <div class="font-semibold capitalize">{{ fmtLongDate(props.date) }}</div>
                <Link v-if="props.date !== props.today" :href="`/me/diet`" class="text-sm text-brand-700 underline">Torna a oggi</Link>
                <span v-else class="text-sm text-slate-600">Oggi</span>
            </div>
            <Link :href="`/me/diet?date=${addDays(props.date, 1)}`" class="btn-secondary" aria-label="Giorno successivo" preserve-scroll>→</Link>
        </nav>
        <label class="flex items-center gap-2 text-sm"><span>Vai al giorno</span>
            <input type="date" :value="props.date" :min="props.range.min ?? undefined" :max="props.range.max ?? undefined" class="input !w-auto" @change="goTo" />
        </label>
        <div class="sr-only" aria-live="polite">{{ live }}</div>
        <p v-if="!props.meals.length" class="card">Nessuna dieta prescritta per questo giorno.</p>
        <template v-else>
            <p v-if="isFuture" class="muted">Anteprima: potrai registrare i pasti nel giorno stesso.</p>
            <MealCard v-for="m in props.meals" :key="m.id" :meal="m" :editable="!isFuture" @announce="(m: string) => (live = m)" />
            <a v-if="props.prescriptionId" :href="`/prescrizioni/${props.prescriptionId}/stampa`" target="_blank" rel="noopener" class="btn-secondary w-full">Stampa / salva il menu in PDF</a>
        </template>
    </PortalLayout>
</template>
