<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    openShift: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue', 'success']);

const { smAndUp } = useDisplay();

const form = useForm({
    counted_cash: '',
    notes: '',
});

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.reset();
        form.counted_cash = '';
        form.notes = '';
    },
    { immediate: true },
);

const difference = computed(() => {
    if (!props.openShift || !form.counted_cash) {
        return null;
    }
    return Number(form.counted_cash) - props.openShift.expected_cash;
});

const differenceStatus = computed(() => {
    if (difference.value === null) return null;
    if (difference.value === 0) return 'success';
    if (difference.value < 0) return 'error';
    return 'warning';
});

const differenceLabel = computed(() => {
    if (difference.value === null) return '';
    if (difference.value === 0) return 'Cuadrado';
    if (difference.value < 0) return 'Faltante';
    return 'Sobrante';
});

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.post(`/app/cash-shifts/${props.openShift.id}/close`, {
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
        <v-card v-if="openShift">
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                Cerrar turno de caja
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Registra el efectivo contado y verifica la diferencia antes de cerrar.
            </v-card-subtitle>

            <v-card-text class="px-6 pt-4">
                <v-card variant="tonal" color="secondary" class="pa-3 mb-4">
                    <div class="d-flex justify-space-between text-body-large mb-2">
                        <span>Fondo inicial</span>
                        <strong>{{ formatMoney(openShift.opening_cash) }}</strong>
                    </div>
                    <div class="d-flex justify-space-between text-body-large font-weight-bold border-t pt-2">
                        <span>Efectivo esperado</span>
                        <span class="text-primary">{{ formatMoney(openShift.expected_cash) }}</span>
                    </div>
                </v-card>

                <v-form id="close-shift-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.counted_cash"
                        label="Efectivo contado físicamente"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        step="0.01"
                        prefix="$"
                        suffix="MXN"
                        autofocus
                        required
                        :error-messages="form.errors.counted_cash"
                        hint="Cantidad en pesos mexicanos que contaste en la caja."
                        persistent-hint
                        class="mb-3"
                    />

                    <!-- Live difference display -->
                    <v-card v-if="difference !== null" variant="flat" border class="pa-3 mb-4" aria-live="polite">
                        <div class="d-flex justify-space-between align-center">
                            <span class="text-body-large">Diferencia</span>
                            <v-chip
                                :color="differenceStatus"
                                variant="flat"
                                size="large"
                                class="font-weight-bold"
                            >
                                {{ differenceLabel }} {{ formatMoney(Math.abs(difference)) }}
                            </v-chip>
                        </div>
                    </v-card>

                    <v-textarea
                        v-model="form.notes"
                        label="Notas del cierre (opcional)"
                        rows="3"
                        auto-grow
                        placeholder="Ejemplo: Faltan $50 por un error en el cambio de cliente."
                        :error-messages="form.errors.notes"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="close-shift-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    Cerrar turno
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
