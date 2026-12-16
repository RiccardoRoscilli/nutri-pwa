<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ done: number; total: number; items: { key: string; label: string; done: boolean }[] }>();
const r = 34;
const c = 2 * Math.PI * r;
const frac = computed(() => (props.total ? props.done / props.total : 0));
</script>

<template>
    <section class="card flex items-center gap-4" aria-labelledby="goals-title">
        <svg viewBox="0 0 80 80" class="h-24 w-24 shrink-0" aria-hidden="true">
            <circle cx="40" cy="40" :r="r" fill="none" stroke="#e2e8f0" stroke-width="8" />
            <circle cx="40" cy="40" :r="r" fill="none" stroke="#17604a" stroke-width="8" stroke-linecap="round"
                :stroke-dasharray="c" :stroke-dashoffset="c * (1 - frac)" transform="rotate(-90 40 40)" />
            <text x="40" y="45" text-anchor="middle" class="fill-slate-900 text-[16px] font-bold">{{ props.done }}/{{ props.total }}</text>
        </svg>
        <div class="min-w-0">
            <h2 id="goals-title" class="font-semibold">Obiettivi di oggi</h2>
            <p v-if="props.total" aria-live="polite">{{ props.done }} di {{ props.total }} completati</p>
            <p v-else class="muted">Nessun obiettivo previsto oggi.</p>
            <details v-if="props.total" class="mt-1 text-sm">
                <summary class="cursor-pointer text-brand-700 underline">Dettaglio</summary>
                <ul class="mt-1 space-y-0.5">
                    <li v-for="g in props.items" :key="g.key">{{ g.done ? '✓' : '○' }} {{ g.label }} <span class="sr-only">{{ g.done ? 'completato' : 'da completare' }}</span></li>
                </ul>
            </details>
        </div>
    </section>
</template>
