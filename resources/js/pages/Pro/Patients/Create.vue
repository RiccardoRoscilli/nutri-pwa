<script setup lang="ts">
import ProLayout from '@/layouts/ProLayout.vue';
import PatientForm from '@/components/PatientForm.vue';
</script>

<template>
    <ProLayout title="Nuovo paziente" back="/patients">
        <PatientForm action="/patients" method="post" submit-label="Crea paziente" />
    </ProLayout>
</template>
