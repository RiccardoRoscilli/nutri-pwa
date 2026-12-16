<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';

const props = defineProps<{ token: string; first_name: string }>();
const form = useForm({ email: '', password: '', password_confirmation: '' });
</script>

<template>
    <Head title="Attiva il tuo accesso" />
    <main id="main" class="mx-auto flex min-h-dvh max-w-sm flex-col justify-center gap-4 px-4">
        <h1 class="text-2xl font-bold">Ciao {{ props.first_name }}</h1>
        <p>Crea le credenziali per accedere al tuo piano alimentare. Il link è personale e utilizzabile una sola volta.</p>
        <form class="card space-y-4" @submit.prevent="form.post(`/invito/${props.token}`)" novalidate>
            <Field id="email" label="Email" :error="form.errors.email" v-slot="{ describedby, invalid }">
                <input id="email" v-model="form.email" type="email" autocomplete="username" class="input" :aria-describedby="describedby" :aria-invalid="invalid" />
            </Field>
            <Field id="password" label="Password" hint="Almeno 10 caratteri, con lettere e numeri." :error="form.errors.password" v-slot="{ describedby, invalid }">
                <input id="password" v-model="form.password" type="password" autocomplete="new-password" class="input" :aria-describedby="describedby" :aria-invalid="invalid" />
            </Field>
            <Field id="password_confirmation" label="Conferma password">
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" class="input" />
            </Field>
            <button class="btn-primary w-full" :disabled="form.processing">Attiva accesso</button>
        </form>
    </main>
</template>
