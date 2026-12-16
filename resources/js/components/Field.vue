<script setup lang="ts">
// Campo con label esplicita ed errore associato (aria-describedby).
const props = defineProps<{ id: string; label: string; error?: string; hint?: string }>();
</script>

<template>
    <div>
        <label :for="props.id" class="label">{{ props.label }}</label>
        <slot :describedby="props.error ? `${props.id}-err` : props.hint ? `${props.id}-hint` : undefined" :invalid="!!props.error" />
        <p v-if="props.hint && !props.error" :id="`${props.id}-hint`" class="muted mt-1">{{ props.hint }}</p>
        <p v-if="props.error" :id="`${props.id}-err`" class="error">{{ props.error }}</p>
    </div>
</template>
