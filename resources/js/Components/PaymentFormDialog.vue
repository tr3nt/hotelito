<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    reservation: { type: Object, default: null },
    methods: { type: Array, required: true },
    types: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    type: 'payment',
    method: 'cash',
    amount: '',
    reference: '',
    notes: '',
});

const isRefund = computed(() => form.type === 'refund');

// A payment suggests what is still owed; a refund suggests everything that was paid.
function suggestedAmount(type) {
    if (!props.reservation) {
        return '';
    }

    const amount = type === 'refund' ? props.reservation.paid_amount : props.reservation.balance_due;

    return amount > 0 ? String(amount) : '';
}

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            type: 'payment',
            method: 'cash',
            amount: suggestedAmount('payment'),
            reference: '',
            notes: '',
        });
        form.reset();
    },
    { immediate: true },
);

watch(
    () => form.type,
    (type) => {
        form.amount = suggestedAmount(type);
        form.clearErrors();
    },
);

const referenceLabel = computed(
    () =>
        ({
            card: 'Últimos 4 dígitos de la tarjeta (opcional)',
            transfer: 'Folio SPEI (opcional)',
        })[form.method] ?? 'Referencia (opcional)',
);

const remainingAfter = computed(() => {
    const amount = Number(form.amount) || 0;
    const balance = props.reservation?.balance_due ?? 0;

    return Math.round((isRefund.value ? balance + amount : balance - amount) * 100) / 100;
});

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.post(`/app/reservations/${props.reservation.id}/payments`, {
        preserveScroll: true,
        onSuccess: close,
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
        <v-card v-if="reservation">
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                Registrar pago / devolución
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Reserva {{ reservation.code }} · {{ reservation.guest?.full_name }}
            </v-card-subtitle>

            <v-card-text class="px-6 pt-4">
                <v-card variant="tonal" color="secondary" class="pa-3 mb-4" aria-live="polite">
                    <div class="d-flex justify-space-between text-body-large">
                        <span>Total</span>
                        <strong>{{ formatMoney(reservation.total_amount) }}</strong>
                    </div>
                    <div class="d-flex justify-space-between text-body-large">
                        <span>Pagado</span>
                        <span>{{ formatMoney(reservation.paid_amount) }}</span>
                    </div>
                    <div class="d-flex justify-space-between text-body-large font-weight-bold">
                        <span>Saldo pendiente</span>
                        <span>{{ formatMoney(reservation.balance_due) }}</span>
                    </div>
                </v-card>

                <v-form id="payment-form" @submit.prevent="submit">
                    <v-btn-toggle
                        v-model="form.type"
                        mandatory
                        divided
                        variant="outlined"
                        color="primary"
                        class="mb-4 w-100"
                        aria-label="Tipo de movimiento"
                    >
                        <v-btn
                            v-for="type in types"
                            :key="type.value"
                            :value="type.value"
                            class="flex-grow-1"
                            :prepend-icon="type.value === 'refund' ? 'mdi-cash-refund' : 'mdi-cash-plus'"
                        >
                            {{ type.label }}
                        </v-btn>
                    </v-btn-toggle>

                    <v-text-field
                        v-model="form.amount"
                        label="Monto"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        step="0.01"
                        prefix="$"
                        suffix="MXN"
                        autofocus
                        :error-messages="form.errors.amount"
                        :hint="isRefund
                            ? `Máximo que puedes devolver: ${formatMoney(reservation.paid_amount)}`
                            : `Saldo después de este pago: ${formatMoney(remainingAfter)}`"
                        persistent-hint
                        class="mb-2"
                    />

                    <v-select
                        v-model="form.method"
                        :items="methods"
                        item-title="label"
                        item-value="value"
                        label="Forma de pago"
                        :error-messages="form.errors.method"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :prepend-icon="item.icon" />
                        </template>
                    </v-select>

                    <v-text-field
                        v-model="form.reference"
                        :label="referenceLabel"
                        autocomplete="off"
                        :error-messages="form.errors.reference"
                        class="mb-2"
                    />
                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        rows="2"
                        auto-grow
                        :error-messages="form.errors.notes"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="payment-form"
                    :color="isRefund ? 'error' : 'primary'"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isRefund ? 'Registrar devolución' : 'Registrar pago' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
