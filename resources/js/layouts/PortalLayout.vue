<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import StatusBanners from '@/components/StatusBanners.vue';

const props = defineProps<{ title: string }>();
const page = usePage<any>();
const url = computed(() => page.url as string);
const nav = [
    { href: '/me/today', label: 'Oggi', icon: 'M12 3v2m0 14v2M5 12H3m18 0h-2M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10z' },
    { href: '/me/diet', label: 'Dieta', icon: 'M4 4h16v16H4zM4 9h16M9 4v5' },
    { href: '/me/progress', label: 'Progressi', icon: 'M3 20h18M6 16l4-5 4 3 5-7' },
    { href: '/me/profile', label: 'Profilo', icon: 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM4 21a8 8 0 0 1 16 0' },
];
const active = (href: string) => url.value.startsWith(href);
</script>

<template>
    <Head :title="props.title" />
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:p-2">Vai al contenuto</a>
    <div class="mx-auto min-h-dvh max-w-xl">
        <slot name="header" />
        <main id="main" class="space-y-4 px-4 pb-28 pt-2">
            <StatusBanners />
            <slot />
        </main>
        <nav aria-label="Navigazione" class="pb-safe fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white">
            <div class="mx-auto grid max-w-xl grid-cols-4">
                <Link v-for="n in nav" :key="n.href" :href="n.href"
                    :class="['flex min-h-14 flex-col items-center justify-center text-xs', active(n.href) ? 'font-semibold text-brand-700' : 'text-slate-600']"
                    :aria-current="active(n.href) ? 'page' : undefined">
                    <svg aria-hidden="true" class="mb-0.5 h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path :d="n.icon" /></svg>
                    {{ n.label }}
                </Link>
            </div>
        </nav>
    </div>
</template>
