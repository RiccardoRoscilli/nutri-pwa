<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import StatusBanners from '@/components/StatusBanners.vue';
import { online } from '@/lib/online';

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Accedi" />
    <main id="main" class="mx-auto flex min-h-dvh max-w-sm flex-col justify-center gap-4 px-4">
        <div class="text-center">
            <h1 class="text-2xl font-bold text-brand-700">Dott.ssa Patrizia Roscilli</h1>
            <p class="text-slate-500">Biologa Nutrizionista</p>
        </div>
        <StatusBanners />
        <form class="card space-y-4" @submit.prevent="submit" novalidate>
            <Field id="email" label="Email" :error="form.errors.email" v-slot="{ describedby, invalid }">
                <input id="email" v-model="form.email" type="email" autocomplete="username" class="input" :aria-describedby="describedby" :aria-invalid="invalid" required />
            </Field>
            <Field id="password" label="Password" :error="form.errors.password" v-slot="{ describedby, invalid }">
                <input id="password" v-model="form.password" type="password" autocomplete="current-password" class="input" :aria-describedby="describedby" :aria-invalid="invalid" required />
            </Field>
            <label class="flex min-h-11 items-center gap-2"><input v-model="form.remember" type="checkbox" class="h-5 w-5" /> Ricordami su questo dispositivo</label>
            <button class="btn-primary w-full" :disabled="form.processing || !online">Accedi</button>
        </form>
        <p class="muted text-center">I pazienti accedono tramite l'invito ricevuto dalla professionista.</p>
    </main>
</template>
