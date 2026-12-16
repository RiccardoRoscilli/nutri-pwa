<script setup lang="ts">
// Variazioni strutturate: aggiunto, omesso, sostituito, quantità diversa, PL, altro.
const props = defineProps<{ modelValue: any[]; items: { food: string }[]; uid: string }>();
const emit = defineEmits<{ (e: 'update:modelValue', v: any[]): void }>();
const kinds: Record<string, string> = { substituted: 'Sostituito', quantity: 'Quantità diversa', omitted: 'Omesso', added: 'Aggiunto', pl: 'Pasto libero', other: 'Altro' };
const add = () => emit('update:modelValue', [...props.modelValue, { kind: 'substituted', item_ref: props.items[0]?.food ?? '', actual_food: '', quantity: '', unit: 'g', note: '' }]);
const remove = (i: number) => emit('update:modelValue', props.modelValue.filter((_, j) => j !== i));
</script>

<template>
    <div class="space-y-2">
        <fieldset v-for="(d, i) in props.modelValue" :key="i" class="space-y-2 rounded-lg border border-slate-300 p-2">
            <legend class="px-1 text-sm font-medium">Variazione {{ i + 1 }}</legend>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label" :for="`${uid}-k-${i}`">Tipo</label>
                    <select :id="`${uid}-k-${i}`" v-model="d.kind" class="input"><option v-for="(l, k) in kinds" :key="k" :value="k">{{ l }}</option></select></div>
                <div v-if="['substituted', 'quantity', 'omitted'].includes(d.kind)"><label class="label" :for="`${uid}-r-${i}`">Alimento prescritto</label>
                    <select :id="`${uid}-r-${i}`" v-model="d.item_ref" class="input"><option v-for="it in props.items" :key="it.food" :value="it.food">{{ it.food }}</option></select></div>
                <div v-if="['substituted', 'added', 'other', 'pl'].includes(d.kind)"><label class="label" :for="`${uid}-a-${i}`">Cosa hai mangiato</label>
                    <input :id="`${uid}-a-${i}`" v-model="d.actual_food" class="input" /></div>
                <div v-if="['substituted', 'added', 'quantity'].includes(d.kind)" class="flex gap-2">
                    <div class="flex-1"><label class="label" :for="`${uid}-q-${i}`">Quantità</label><input :id="`${uid}-q-${i}`" v-model="d.quantity" inputmode="decimal" class="input" /></div>
                    <div class="w-20"><label class="label" :for="`${uid}-u-${i}`">Unità</label><input :id="`${uid}-u-${i}`" v-model="d.unit" class="input" /></div>
                </div>
            </div>
            <button type="button" class="btn-danger !min-h-9 !py-1" @click="remove(i)">Rimuovi variazione</button>
        </fieldset>
        <button type="button" class="btn-secondary" @click="add">+ Aggiungi variazione</button>
    </div>
</template>
