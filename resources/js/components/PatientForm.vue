<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import { online, dirtyForms } from '@/lib/online';

const props = defineProps<{ initial?: Record<string, any>; action: string; method: 'post' | 'patch'; submitLabel: string }>();
const i = props.initial ?? {};
const form = useForm({
    first_name: i.first_name ?? '', last_name: i.last_name ?? '', birth_date: i.birth_date ?? '', birth_place: i.birth_place ?? '', sex: i.sex ?? '',
    tax_code: i.tax_code ?? '', email: i.email ?? '', phone: i.phone ?? '', address: i.address ?? '',
    guardians: [0, 1].map((k) => ({ name: i.guardians?.[k]?.name ?? '', birth_place: i.guardians?.[k]?.birth_place ?? '', birth_date: i.guardians?.[k]?.birth_date ?? '' })),
    height_cm: i.profile?.height_cm ?? '', activity_level: i.profile?.activity_level ?? '',
    anamnesis: i.profile?.anamnesis ?? '', weight_history: i.profile?.weight_history ?? '', notes: i.profile?.notes ?? '',
});
watch(() => form.isDirty, (d) => (d ? dirtyForms.add('patient') : dirtyForms.delete('patient')));
// Minorenne: l'informativa la firmano i genitori o tutori, quindi servono i loro dati.
const isMinor = computed(() => {
    if (!form.birth_date) return false;
    const b = new Date(form.birth_date), t = new Date();
    const age = t.getFullYear() - b.getFullYear() - (t < new Date(t.getFullYear(), b.getMonth(), b.getDate()) ? 1 : 0);
    return age >= 0 && age < 18;
});
const submit = () => form[props.method](props.action, { preserveScroll: true, onSuccess: () => { dirtyForms.delete('patient'); form.defaults(); } });
</script>

<template>
    <form class="space-y-4" @submit.prevent="submit" novalidate>
        <fieldset class="card grid gap-4 sm:grid-cols-2">
            <legend class="px-1 font-semibold">Anagrafica</legend>
            <Field id="first_name" label="Nome *" :error="form.errors.first_name" v-slot="s"><input id="first_name" v-model="form.first_name" class="input" autocomplete="off" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field>
            <Field id="last_name" label="Cognome *" :error="form.errors.last_name" v-slot="s"><input id="last_name" v-model="form.last_name" class="input" autocomplete="off" :aria-describedby="s.describedby" :aria-invalid="s.invalid" /></Field>
            <Field id="birth_date" label="Data di nascita" :error="form.errors.birth_date" v-slot="s"><input id="birth_date" v-model="form.birth_date" type="date" class="input" :aria-describedby="s.describedby" /></Field>
            <Field id="birth_place" label="Luogo di nascita" :error="form.errors.birth_place" v-slot="s"><input id="birth_place" v-model="form.birth_place" class="input" autocomplete="off" :aria-describedby="s.describedby" /></Field>
            <Field id="sex" label="Sesso" :error="form.errors.sex" v-slot="s">
                <select id="sex" v-model="form.sex" class="input" :aria-describedby="s.describedby"><option value="">—</option><option value="F">Femmina</option><option value="M">Maschio</option><option value="X">Altro / non indicato</option></select>
            </Field>
            <Field id="tax_code" label="Codice fiscale" :error="form.errors.tax_code" v-slot="s"><input id="tax_code" v-model="form.tax_code" maxlength="16" class="input uppercase" autocomplete="off" :aria-describedby="s.describedby" /></Field>
            <Field id="email" label="Email" :error="form.errors.email" v-slot="s"><input id="email" v-model="form.email" type="email" class="input" autocomplete="off" :aria-describedby="s.describedby" /></Field>
            <Field id="phone" label="Telefono" :error="form.errors.phone" v-slot="s"><input id="phone" v-model="form.phone" type="tel" class="input" autocomplete="off" :aria-describedby="s.describedby" /></Field>
            <Field id="address" label="Indirizzo" :error="form.errors.address" v-slot="s"><input id="address" v-model="form.address" class="input" autocomplete="off" :aria-describedby="s.describedby" /></Field>
        </fieldset>
        <fieldset v-if="isMinor" class="card space-y-4">
            <legend class="px-1 font-semibold">Genitori o tutori</legend>
            <p class="muted">Il paziente è minorenne: l'informativa privacy la firmano i genitori o chi ne esercita la responsabilità.</p>
            <div v-for="(g, k) in form.guardians" :key="k" class="grid gap-4 sm:grid-cols-3">
                <Field :id="`g-name-${k}`" :label="`${k === 0 ? 'Primo' : 'Secondo'} genitore o tutore (nome e cognome)`" :error="(form.errors as any)[`guardians.${k}.name`]" v-slot="s"><input :id="`g-name-${k}`" v-model="g.name" class="input" autocomplete="off" :aria-describedby="s.describedby" /></Field>
                <Field :id="`g-place-${k}`" label="Luogo di nascita" :error="(form.errors as any)[`guardians.${k}.birth_place`]" v-slot="s"><input :id="`g-place-${k}`" v-model="g.birth_place" class="input" autocomplete="off" :aria-describedby="s.describedby" /></Field>
                <Field :id="`g-date-${k}`" label="Data di nascita" :error="(form.errors as any)[`guardians.${k}.birth_date`]" v-slot="s"><input :id="`g-date-${k}`" v-model="g.birth_date" type="date" class="input" :aria-describedby="s.describedby" /></Field>
            </div>
        </fieldset>
        <fieldset class="card grid gap-4 sm:grid-cols-2">
            <legend class="px-1 font-semibold">Profilo clinico</legend>
            <Field id="height_cm" label="Altezza (cm)" :error="form.errors.height_cm" v-slot="s"><input id="height_cm" v-model="form.height_cm" inputmode="decimal" class="input" :aria-describedby="s.describedby" /></Field>
            <Field id="activity_level" label="Attività fisica" :error="form.errors.activity_level" v-slot="s"><input id="activity_level" v-model="form.activity_level" class="input" :aria-describedby="s.describedby" /></Field>
            <Field id="anamnesis" label="Anamnesi" :error="form.errors.anamnesis" v-slot="s"><textarea id="anamnesis" v-model="form.anamnesis" rows="4" class="input" :aria-describedby="s.describedby" /></Field>
            <Field id="weight_history" label="Storia ponderale" :error="form.errors.weight_history" v-slot="s"><textarea id="weight_history" v-model="form.weight_history" rows="4" class="input" :aria-describedby="s.describedby" /></Field>
            <div class="sm:col-span-2">
                <Field id="notes" label="Note interne (non visibili al paziente)" :error="form.errors.notes" v-slot="s"><textarea id="notes" v-model="form.notes" rows="3" class="input" :aria-describedby="s.describedby" /></Field>
            </div>
        </fieldset>
        <button class="btn-primary w-full sm:w-auto" :disabled="form.processing || !online">{{ props.submitLabel }}</button>
    </form>
</template>
