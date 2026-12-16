<script setup lang="ts">
import { useForm, router } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import Field from '@/components/Field.vue';

const props = defineProps<{ secret: string; uri: string; enabled: boolean }>();
const form = useForm({ code: '' });
</script>

<template>
    <ProLayout title="Sicurezza e account">
        <section class="card space-y-3">
            <h2 class="text-lg font-semibold">Autenticazione a due fattori (MFA)</h2>
            <p v-if="props.enabled" class="rounded-lg bg-green-50 p-3 text-green-900">✓ MFA attiva su questo account.</p>
            <template v-else>
                <p>Aggiungi questo account alla tua app di autenticazione (es. un'app TOTP) inserendo la chiave manualmente, poi digita il codice a 6 cifre.</p>
                <p class="break-all rounded-lg bg-slate-100 p-3 font-mono text-sm" aria-label="Chiave segreta">{{ props.secret }}</p>
                <p class="muted break-all">URI: {{ props.uri }}</p>
                <form class="space-y-3" @submit.prevent="form.post('/mfa/setup')">
                    <Field id="code" label="Codice di verifica" :error="form.errors.code" v-slot="{ describedby, invalid }">
                        <input id="code" v-model="form.code" inputmode="numeric" maxlength="6" class="input max-w-40" :aria-describedby="describedby" :aria-invalid="invalid" />
                    </Field>
                    <button class="btn-primary" :disabled="form.processing">Attiva MFA</button>
                </form>
            </template>
        </section>
        <section class="card md:hidden">
            <button class="btn-secondary w-full" @click="router.post('/logout')">Esci</button>
        </section>
    </ProLayout>
</template>
