<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { online } from '@/lib/online';
import { updateReady, applyUpdate } from '@/lib/pwa';

const page = usePage<any>();
const flash = computed(() => page.props.flash ?? {});
</script>

<template>
    <div class="space-y-2">
        <div v-if="!online" role="alert" class="rounded-lg border border-amber-400 bg-amber-50 px-4 py-3 text-amber-900">
            <strong>Sei offline.</strong> I salvataggi sono bloccati finché la connessione non torna.
        </div>
        <div v-if="updateReady" class="flex items-center justify-between gap-3 rounded-lg border border-blue-300 bg-blue-50 px-4 py-2 text-blue-900">
            <span>È disponibile una nuova versione dell'app.</span>
            <button class="btn-secondary" type="button" @click="applyUpdate">Aggiorna</button>
        </div>
        <div aria-live="polite" aria-atomic="true">
            <div v-if="flash.success" class="rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-green-900">✓ {{ flash.success }}</div>
            <div v-if="flash.error" role="alert" class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900">{{ flash.error }}</div>
        </div>
    </div>
</template>
