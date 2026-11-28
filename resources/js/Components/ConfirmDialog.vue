<script setup>
defineProps({
    modelValue: { type: Boolean, required: true },
    title: { type: String, required: true },
    message: { type: String, required: true },
    confirmText: { type: String, default: 'Eliminar' },
    cancelText: { type: String, default: 'Cancelar' },
    color: { type: String, default: 'error' },
    loading: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'confirm']);
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="460"
        :persistent="loading"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card class="pa-2">
            <v-card-title class="text-headline-small font-weight-bold text-wrap">{{ title }}</v-card-title>
            <v-card-text class="text-body-large">{{ message }}</v-card-text>
            <v-card-actions class="px-4 pb-4 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="loading" @click="emit('update:modelValue', false)">
                    {{ cancelText }}
                </v-btn>
                <v-btn :color="color" variant="flat" size="large" :loading="loading" @click="emit('confirm')">
                    {{ confirmText }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
