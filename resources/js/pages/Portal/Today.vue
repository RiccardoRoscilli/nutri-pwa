<script setup lang="ts">
import { ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import PortalLayout from '@/layouts/PortalLayout.vue';
import GoalRing from '@/components/GoalRing.vue';
import HydrationTracker from '@/components/HydrationTracker.vue';
import AllowanceSummary from '@/components/AllowanceSummary.vue';
import MealCard from '@/components/MealCard.vue';
import WeightSyncCard from '@/components/WeightSyncCard.vue';
import EventReportForm from '@/components/EventReportForm.vue';
import { fmtLongDate, KIND_LABELS } from '@/lib/format';

const props = defineProps<{ firstName: string; plan: any; isToday: boolean; today: string }>();
const page = usePage<any>();
const live = ref('');
const announce = (msg: string) => { live.value = ''; setTimeout(() => (live.value = msg), 50); };
</script>

<template>
    <PortalLayout title="Oggi">
        <template #header>
            <header class="flex items-center justify-between px-4 pb-2 pt-4">
                <div>
                    <p class="text-sm capitalize text-slate-600">{{ fmtLongDate(props.plan.date) }}</p>
                    <h1 class="text-2xl font-bold">Ciao {{ props.firstName }}</h1>
                    <p v-if="props.plan.program" class="text-sm text-slate-700">
                        {{ props.plan.program.kind === 'module' && props.plan.program.module_number ? `Modulo ${props.plan.program.module_number}` : KIND_LABELS[props.plan.program.kind] ?? 'Programma' }}
                        · giorno {{ props.plan.program.day }} <span class="font-mono">({{ props.plan.program.menu_code }})</span>
                    </p>
                </div>
                <Link href="/me/profile#notifiche" class="relative flex h-11 w-11 items-center justify-center rounded-full border border-slate-300 bg-white" :aria-label="`Notifiche${page.props.unread ? ', ' + page.props.unread + ' non lette' : ''}`">
                    <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0" /></svg>
                    <span v-if="page.props.unread" class="absolute -right-1 -top-1 rounded-full bg-red-700 px-1.5 text-xs text-white">{{ page.props.unread }}</span>
                </Link>
            </header>
        </template>

        <div class="sr-only" aria-live="polite" role="status">{{ live }}</div>

        <GoalRing :done="props.plan.goals.done" :total="props.plan.goals.total" :items="props.plan.goals.items" />
        <HydrationTracker :hydration="props.plan.hydration" :date="props.plan.date" :editable="true" @announce="announce" />
        <AllowanceSummary :allowances="props.plan.allowances ?? []" />

        <section class="space-y-2" aria-labelledby="meals-title">
            <h2 id="meals-title" class="font-semibold">Pasti di oggi</h2>
            <p v-if="!props.plan.meals.length" class="card">Nessuna dieta prescritta per oggi. Il diario resta disponibile per le segnalazioni.</p>
            <MealCard v-for="m in props.plan.meals" :key="m.id" :meal="m" :editable="true" @announce="announce" />
        </section>

        <WeightSyncCard :weigh="props.plan.weigh" />
        <EventReportForm :today="props.today" />
    </PortalLayout>
</template>
