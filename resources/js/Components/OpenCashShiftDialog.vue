<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
});

const emit = defineEmits(['update:modelValue', 'success']);

const { smAndUp } = useDisplay();

const form = useForm({
    opening_cash: '',
});

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.reset();
        form.opening_cash = '';
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.post('/app/cash-shifts/open', {
        preserveScroll: true,
        onSuccess: () => {
            close();
            emit('success');
        },
    });
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="520"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                Abrir turno de caja
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Registra el fondo inicial en efectivo para abrir un nuevo turno.
            </v-card-subtitle>

            <v-card-text class="px-6 pt-4">
                <v-form id="open-shift-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.opening_cash"
                        label="Fondo inicial en efectivo"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        step="0.01"
                        prefix="$"
                        suffix="MXN"
                        autofocus
                        required
                        :error-messages="form.errors.opening_cash"
                        hint="Cantidad en pesos mexicanos, sin decimales o con dos decimales."
                        persistent-hint
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="open-shift-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    Abrir turno
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
