<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    reservation: { type: Object, default: null },
    categories: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    category: null,
    description: '',
    quantity: 1,
    unit_price: '',
    notes: '',
});

// Live preview. The server calculates the real subtotal again.
const subtotal = computed(() => {
    const quantity = Number(form.quantity) || 0;
    const unitPrice = Number(form.unit_price) || 0;

    return Math.round(quantity * unitPrice * 100) / 100;
});

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({ category: null, description: '', quantity: 1, unit_price: '', notes: '' });
        form.reset();
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.post(`/app/reservations/${props.reservation.id}/charges`, {
        preserveScroll: true,
        onSuccess: close,
    });
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="560"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card v-if="reservation">
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">Agregar cargo a la cuenta</v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Reserva {{ reservation.code }} · {{ reservation.guest?.full_name }} · Habitación {{ reservation.room?.name }}
            </v-card-subtitle>
            <v-card-text class="px-6 pt-4">
                <v-alert v-if="form.errors.reservation" type="error" variant="tonal" class="mb-4">
                    {{ form.errors.reservation }}
                </v-alert>
                <v-form id="charge-form" @submit.prevent="submit">
                    <v-select
                        v-model="form.category"
                        :items="categories"
                        item-title="label"
                        item-value="value"
                        label="Tipo de cargo"
                        :error-messages="form.errors.category"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :prepend-icon="item.icon" />
                        </template>
                    </v-select>
                    <v-text-field
                        v-model="form.description"
                        label="¿Qué se consumió?"
                        placeholder="Por ejemplo: 2 chilaquiles y 2 cafés"
                        maxlength="150"
                        :error-messages="form.errors.description"
                        autocomplete="off"
                        class="mb-2"
                    />
                    <v-row>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.quantity"
                                label="Cantidad"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                max="99"
                                :error-messages="form.errors.quantity"
                            />
                        </v-col>
                        <v-col cols="12" sm="7">
                            <v-text-field
                                v-model="form.unit_price"
                                label="Precio de cada uno"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.01"
                                prefix="$"
                                suffix="MXN"
                                :error-messages="form.errors.unit_price"
                            />
                        </v-col>
                    </v-row>
                    <v-card variant="tonal" color="secondary" class="pa-4 mb-4" aria-live="polite">
                        <div class="d-flex justify-space-between align-center text-title-medium font-weight-bold">
                            <span>Subtotal del cargo</span>
                            <span>{{ formatMoney(subtotal) }}</span>
                        </div>
                    </v-card>
                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        rows="2"
                        auto-grow
                        maxlength="500"
                        :error-messages="form.errors.notes"
                    />
                </v-form>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="charge-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    Agregar cargo
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
