<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { fmtDate, fmtNum } from '@/lib/format';

defineProps<{ p: { id: string; first_name: string; last_name: string; age: number | null; sex: string | null; last_visit: { visited_at: string; weight_kg: string } | null } }>();
</script>

<template>
    <Link :href="`/patients/${p.id}`" class="card flex min-h-16 items-center justify-between gap-3 hover:border-brand-600">
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ p.last_name }} {{ p.first_name }}</div>
            <div class="muted">{{ p.age !== null ? `${p.age} anni` : 'Età n.d.' }}<span v-if="p.sex"> · {{ p.sex }}</span></div>
        </div>
        <div class="text-right text-sm">
            <template v-if="p.last_visit">
                <div class="font-medium">{{ fmtNum(p.last_visit.weight_kg) }} kg</div>
                <div class="muted">{{ fmtDate(p.last_visit.visited_at) }}</div>
            </template>
            <span v-else class="muted">Nessun controllo</span>
        </div>
    </Link>
</template>
