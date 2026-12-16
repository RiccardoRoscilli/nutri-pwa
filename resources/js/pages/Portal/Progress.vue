<script setup lang="ts">
import { computed } from 'vue';
import PortalLayout from '@/layouts/PortalLayout.vue';
import WeightChart from '@/components/WeightChart.vue';
import { fmtDate, fmtNum, SOURCE_LABELS } from '@/lib/format';

const props = defineProps<{ studio: any[]; home: any[]; week: any[] }>();
const points = computed(() => [...props.studio, ...props.home]);
const recent = computed(() => [...points.value].sort((a, b) => (a.date < b.date ? 1 : -1)).slice(0, 10));
</script>

<template>
    <PortalLayout title="Progressi">
        <template #header><header class="px-4 pb-2 pt-4"><h1 class="text-2xl font-bold">Progressi</h1></header></template>
        <section class="card"><h2 class="mb-2 font-semibold">Peso</h2><WeightChart :points="points" /></section>
        <section class="card">
            <h2 class="mb-2 font-semibold">Ultime pesate</h2>
            <ul class="divide-y divide-slate-100">
                <li v-for="(p, i) in recent" :key="i" class="flex justify-between py-2"><span>{{ fmtDate(p.date) }} <span class="muted">· {{ SOURCE_LABELS[p.source] }}</span></span><strong>{{ fmtNum(p.weight) }} kg</strong></li>
                <li v-if="!recent.length" class="muted">Nessuna pesata.</li>
            </ul>
        </section>
        <section class="card">
            <h2 class="mb-2 font-semibold">Ultimi 7 giorni</h2>
            <ul class="space-y-2">
                <li v-for="d in props.week" :key="d.date" class="flex flex-wrap justify-between gap-2 border-b border-slate-100 pb-2">
                    <span class="capitalize">{{ fmtDate(d.date, { weekday: 'short', day: 'numeric', month: 'short' }) }}</span>
                    <span v-if="d.goals_total === 0 && d.water_ml === 0" class="muted">Nessun dato</span>
                    <span v-else class="text-sm">
                        Obiettivi {{ d.goals_done }}/{{ d.goals_total }} · pasti registrati {{ d.meals_declared }}/{{ d.meals_expected }} · acqua {{ fmtNum(d.water_ml / 1000, 2) }} L
                    </span>
                </li>
            </ul>
            <p class="muted mt-2">I conteggi riguardano le registrazioni, non il peso: dichiarare un pasto diverso o saltato conta come registrato.</p>
        </section>
    </PortalLayout>
</template>
