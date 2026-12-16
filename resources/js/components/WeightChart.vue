<script setup lang="ts">
import { computed } from 'vue';
import { fmtDate, fmtNum, SOURCE_LABELS } from '@/lib/format';

// Grafico cronologico dei pesi con fonte distinta (forma + colore + legenda testuale).
const props = defineProps<{ points: { date: string; weight: number | string; source?: string }[]; height?: number }>();
const W = 600;
const H = computed(() => props.height ?? 200);
const pad = { l: 44, r: 12, t: 12, b: 28 };

const data = computed(() => props.points.map((p) => ({ ...p, w: Number(p.weight), t: new Date(p.date + 'T12:00:00').getTime() })).sort((a, b) => a.t - b.t));
const scales = computed(() => {
    const d = data.value;
    if (!d.length) return null;
    const minT = d[0].t, maxT = d[d.length - 1].t || minT + 1;
    let minW = Math.min(...d.map((p) => p.w)), maxW = Math.max(...d.map((p) => p.w));
    if (maxW - minW < 2) { minW -= 1; maxW += 1; }
    const x = (t: number) => pad.l + ((t - minT) / (maxT - minT || 1)) * (W - pad.l - pad.r);
    const y = (w: number) => pad.t + (1 - (w - minW) / (maxW - minW)) * (H.value - pad.t - pad.b);
    return { x, y, minW, maxW, minT, maxT };
});
const series = computed(() => {
    const s = scales.value;
    if (!s) return [];
    const groups: Record<string, typeof data.value> = {};
    for (const p of data.value) (groups[p.source ?? 'studio'] ??= []).push(p);
    return Object.entries(groups).map(([src, pts]) => ({
        src, pts, path: pts.map((p, i) => `${i ? 'L' : 'M'}${s.x(p.t).toFixed(1)},${s.y(p.w).toFixed(1)}`).join(' '),
    }));
});
const colors: Record<string, string> = { studio: '#17604a', home_manual: '#1d4ed8', home_device: '#9333ea' };
const summary = computed(() => data.value.map((p) => `${fmtDate(p.date)} ${fmtNum(p.w)} kg (${SOURCE_LABELS[p.source ?? 'studio']})`).join('; '));
</script>

<template>
    <figure>
        <p v-if="!data.length" class="muted">Nessun peso registrato.</p>
        <template v-else>
            <svg :viewBox="`0 0 ${W} ${H}`" class="h-auto w-full" role="img" :aria-label="`Andamento del peso: ${summary}`">
                <g v-if="scales" class="text-[11px]" fill="#475569">
                    <text :x="4" :y="scales.y(scales.maxW) + 4">{{ fmtNum(scales.maxW) }}</text>
                    <text :x="4" :y="scales.y(scales.minW) + 4">{{ fmtNum(scales.minW) }}</text>
                    <line :x1="pad.l" :x2="W - pad.r" :y1="scales.y(scales.minW)" :y2="scales.y(scales.minW)" stroke="#e2e8f0" />
                    <line :x1="pad.l" :x2="W - pad.r" :y1="scales.y(scales.maxW)" :y2="scales.y(scales.maxW)" stroke="#e2e8f0" />
                    <text :x="pad.l" :y="H - 6">{{ fmtDate(data[0].date, { day: '2-digit', month: '2-digit' }) }}</text>
                    <text :x="W - pad.r" :y="H - 6" text-anchor="end">{{ fmtDate(data[data.length - 1].date, { day: '2-digit', month: '2-digit' }) }}</text>
                </g>
                <g v-for="s in series" :key="s.src">
                    <path :d="s.path" fill="none" :stroke="colors[s.src]" stroke-width="2" :stroke-dasharray="s.src === 'studio' ? '' : '5 4'" />
                    <template v-for="p in s.pts" :key="p.t + s.src">
                        <circle v-if="s.src === 'studio'" :cx="scales!.x(p.t)" :cy="scales!.y(p.w)" r="4.5" :fill="colors[s.src]" />
                        <rect v-else :x="scales!.x(p.t) - 4" :y="scales!.y(p.w) - 4" width="8" height="8" :fill="colors[s.src]" />
                    </template>
                </g>
            </svg>
            <figcaption class="mt-2 flex flex-wrap gap-4 text-sm text-slate-700">
                <span v-for="s in series" :key="s.src" class="inline-flex items-center gap-1">
                    <span aria-hidden="true" :style="{ background: colors[s.src] }" :class="s.src === 'studio' ? 'h-3 w-3 rounded-full' : 'h-3 w-3'" />
                    {{ SOURCE_LABELS[s.src] }}
                </span>
            </figcaption>
        </template>
    </figure>
</template>
