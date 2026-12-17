<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import ProLayout from '@/layouts/ProLayout.vue';
import Field from '@/components/Field.vue';
import { online } from '@/lib/online';

const props = defineProps<{ studio: Record<string, any>; ownerName: string }>();
const form = useForm({
    titolare: props.studio.titolare ?? '', citta: props.studio.citta ?? '', via: props.studio.via ?? '',
    civico: props.studio.civico ?? '', finalita: props.studio.finalita ?? '', tessera_sanitaria: !!props.studio.tessera_sanitaria,
});
const submit = () => form.patch('/studio', { preserveScroll: true });
</script>

<template>
    <ProLayout title="Dati dello studio">
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <fieldset class="card grid gap-4 sm:grid-cols-2">
                <legend class="px-1 font-semibold">Titolare del trattamento</legend>
                <p class="muted sm:col-span-2">Questi dati compaiono nell'informativa privacy che fai firmare ai pazienti.</p>
                <div class="sm:col-span-2">
                    <Field id="titolare" label="Titolare *" :error="form.errors.titolare" v-slot="s">
                        <input id="titolare" v-model="form.titolare" class="input" :placeholder="`es. la ${props.ownerName}`" :aria-describedby="s.describedby" :aria-invalid="s.invalid" />
                    </Field>
                    <p class="muted mt-1 text-xs">Scrivilo con l'articolo, come si legge nella frase «Il titolare del trattamento è …» (es. «la Dott.ssa Maria Rossi»).</p>
                </div>
                <Field id="citta" label="Città dello studio *" :error="form.errors.citta" v-slot="s"><input id="citta" v-model="form.citta" class="input" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field>
                <div class="flex gap-2">
                    <div class="flex-1"><Field id="via" label="Via *" :error="form.errors.via" v-slot="s"><input id="via" v-model="form.via" class="input" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field></div>
                    <div class="w-24"><Field id="civico" label="N." :error="form.errors.civico" v-slot="s"><input id="civico" v-model="form.civico" class="input" :aria-describedby="s.describedby" /></Field></div>
                </div>
                <div class="sm:col-span-2">
                    <Field id="finalita" label="Finalità del trattamento *" :error="form.errors.finalita" v-slot="s"><input id="finalita" v-model="form.finalita" class="input" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field>
                    <p class="muted mt-1 text-xs">Punto 1 dell'informativa (es. «consulenza e valutazione nutrizionale»).</p>
                </div>
                <label class="flex items-start gap-3 sm:col-span-2">
                    <input v-model="form.tessera_sanitaria" type="checkbox" class="mt-1 h-5 w-5" />
                    <span>Includi il punto sull'invio delle fatture al Sistema Tessera Sanitaria<br /><span class="muted text-sm">Togli la spunta se non sei soggetta a quest'obbligo.</span></span>
                </label>
            </fieldset>
            <button class="btn-primary w-full sm:w-auto" :disabled="form.processing || !online">Salva dati dello studio</button>
        </form>
        <div class="card mt-4"><Link href="/mfa/setup" class="underline">Sicurezza dell'accesso (MFA)</Link></div>
    </ProLayout>
</template>
