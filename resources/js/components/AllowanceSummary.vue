<script setup lang="ts">
// Totale della giornata delle quote da distribuire (es. olio): limite massimo, non un obiettivo.
type Allowance = { ref: string; food: string; measure: string; max: string; quantity: string; unit: string; note: string | null; used: number; over: boolean; meals_expected: number; meals_declared: number };
const props = defineProps<{ allowances: Allowance[] }>();
const fmt = (n: number | string) => Number(n).toLocaleString('it-IT', { maximumFractionDigits: 2 });
const pct = (q: Allowance) => Math.min(100, Math.round((q.used / Number(q.max || 1)) * 100));
// Equivalente nell'unità della quota (es. grammi) quando si conta in misure pratiche.
const grams = (q: Allowance) => (q.measure !== q.unit && Number(q.max) > 0 ? (q.used * Number(q.quantity)) / Number(q.max) : null);
</script>

<template>
    <section v-if="props.allowances.length" class="card space-y-3" aria-labelledby="allow-title">
        <h2 id="allow-title" class="font-semibold">Da distribuire nella giornata</h2>
        <div v-for="q in props.allowances" :key="q.ref" class="space-y-1">
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-medium">{{ q.food }}</span>
                <span :class="['font-semibold', q.over ? 'text-amber-800' : '']">{{ fmt(q.used) }} di max {{ fmt(q.max) }} {{ q.measure }}</span>
            </div>
            <div class="h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" :aria-valuenow="q.used" aria-valuemin="0" :aria-valuemax="Number(q.max)" :aria-label="`${q.food}: ${fmt(q.used)} di massimo ${fmt(q.max)} ${q.measure}`">
                <div :class="['h-full', q.over ? 'bg-amber-600' : 'bg-brand-600']" :style="{ width: pct(q) + '%' }" />
            </div>
            <p class="muted text-sm">
                <template v-if="grams(q) !== null">≈ {{ fmt(grams(q)!) }} {{ q.unit }} · </template>
                Indicato in {{ q.meals_declared }} di {{ q.meals_expected }} pasti<span v-if="q.note"> · {{ q.note }}</span>
            </p>
            <p v-if="q.over" class="text-sm text-amber-800" role="status">Hai superato la quota giornaliera.</p>
        </div>
    </section>
</template>
