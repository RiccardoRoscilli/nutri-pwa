<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';

const form = useForm({ code: '' });
</script>

<template>
    <Head title="Verifica in due passaggi" />
    <main id="main" class="mx-auto flex min-h-dvh max-w-sm flex-col justify-center gap-4 px-4">
        <h1 class="text-2xl font-bold">Verifica in due passaggi</h1>
        <form class="card space-y-4" @submit.prevent="form.post('/mfa')">
            <Field id="code" label="Codice dell'app di autenticazione" :error="form.errors.code" v-slot="{ describedby, invalid }">
                <input id="code" v-model="form.code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="input text-center text-2xl tracking-widest" :aria-describedby="describedby" :aria-invalid="invalid" />
            </Field>
            <button class="btn-primary w-full" :disabled="form.processing">Verifica</button>
        </form>
    </main>
</template>
