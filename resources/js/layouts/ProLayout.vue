<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import StatusBanners from '@/components/StatusBanners.vue';

const props = defineProps<{ title: string; newVisitHref?: string | null; back?: string | null }>();
const page = usePage<any>();
const url = computed(() => page.url as string);

const nav = [
    { href: '/home', label: 'Home', icon: 'M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z' },
    { href: '/patients', label: 'Pazienti', icon: 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21a8 8 0 0 1 16 0' },
    { href: '/menus', label: 'Menu', icon: 'M4 6h16M4 12h16M4 18h10' },
    { href: '/studio', label: 'Altro', icon: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zm0-6v3m0 14v3M2 12h3m14 0h3' },
];
const active = (href: string) => url.value.startsWith(href) || (href === '/menus' && url.value.startsWith('/foods')) || (href === '/studio' && url.value.startsWith('/mfa'));
const logout = () => router.post('/logout');
</script>

<template>
    <Head :title="props.title" />
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:p-2">Vai al contenuto</a>
    <div class="min-h-dvh md:flex">
        <aside class="hidden w-60 shrink-0 border-r border-slate-200 bg-white md:block">
            <div class="sticky top-0 flex h-dvh flex-col p-4">
                <div class="mb-6 leading-tight"><div class="text-lg font-bold text-brand-700">Dott.ssa Patrizia Roscilli</div><div class="text-sm text-slate-500">Biologa Nutrizionista</div></div>
                <nav aria-label="Navigazione principale" class="flex-1 space-y-1">
                    <Link v-for="n in nav" :key="n.href" :href="n.href"
                        :class="['flex min-h-11 items-center gap-3 rounded-lg px-3', active(n.href) ? 'bg-brand-50 font-semibold text-brand-800' : 'text-slate-700 hover:bg-slate-100']"
                        :aria-current="active(n.href) ? 'page' : undefined">
                        <svg aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path :d="n.icon" /></svg>
                        {{ n.label === 'Altro' ? 'Studio e sicurezza' : n.label }}
                    </Link>
                </nav>
                <div class="border-t border-slate-200 pt-3 text-sm">
                    <div class="mb-2 text-slate-700">{{ page.props.auth?.user?.name }}</div>
                    <button class="btn-secondary w-full" @click="logout">Esci</button>
                </div>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-20 flex items-center gap-2 border-b border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
                <Link v-if="props.back" :href="props.back" class="btn-secondary !min-h-10 !px-3" aria-label="Indietro">←</Link>
                <h1 class="truncate text-lg font-semibold">{{ props.title }}</h1>
                <div class="ml-auto flex items-center gap-2">
                    <slot name="actions" />
                    <Link v-if="props.newVisitHref" :href="props.newVisitHref" class="btn-primary hidden md:inline-flex">+ Nuovo controllo</Link>
                </div>
            </header>
            <main id="main" class="mx-auto w-full max-w-6xl flex-1 space-y-4 px-4 pb-32 pt-4 md:pb-8">
                <StatusBanners />
                <slot />
            </main>
        </div>

        <Link v-if="props.newVisitHref" :href="props.newVisitHref"
            class="btn-primary fixed right-4 z-30 shadow-lg md:hidden" style="bottom: calc(4.5rem + env(safe-area-inset-bottom))">
            + Nuovo controllo
        </Link>

        <nav aria-label="Navigazione principale" class="pb-safe fixed inset-x-0 bottom-0 z-20 grid grid-cols-4 border-t border-slate-200 bg-white md:hidden">
            <Link v-for="n in nav" :key="n.href" :href="n.href"
                :class="['flex min-h-14 flex-col items-center justify-center text-xs', active(n.href) ? 'font-semibold text-brand-700' : 'text-slate-600']"
                :aria-current="active(n.href) ? 'page' : undefined">
                <svg aria-hidden="true" class="mb-0.5 h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path :d="n.icon" /></svg>
                {{ n.label }}
            </Link>
        </nav>
    </div>
</template>
