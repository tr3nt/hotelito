<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    booking: { type: Object, default: null },
    methods: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);
const { smAndUp } = useDisplay();

const form = useForm({
    method: 'cash',
    amount: '',
    paid_at: '',
    notes: '',
});

// What would still be owed once this payment is recorded.
const remainingAfter = computed(() => {
    const amount = Number(form.amount);

    if (!props.booking || !Number.isFinite(amount) || amount <= 0) {
        return null;
    }

    return Math.max(0, Math.round((props.booking.balance_due - amount) * 100) / 100);
});

// Reload the form every time the dialog opens: it suggests the whole balance.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            method: 'cash',
            amount: props.booking?.balance_due ?? '',
            paid_at: '',
            notes: '',
        });
        form.reset();
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.post(`/app/space-bookings/${props.booking.id}/payments`, { preserveScroll: true, onSuccess: close });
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
        <v-card v-if="booking">
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">Registrar pago o anticipo</v-card-title>
            <v-card-subtitle class="px-6 text-wrap">{{ booking.event_name }} · {{ booking.client_name }}</v-card-subtitle>
            <v-card-text class="px-6 pt-4">
                <div class="d-flex flex-column ga-1 mb-5 text-body-large">
                    <div class="d-flex justify-space-between"><span>Total</span><strong>{{ formatMoney(booking.total_amount) }}</strong></div>
                    <div class="d-flex justify-space-between"><span>Abonado</span><strong>{{ formatMoney(booking.paid_amount) }}</strong></div>
                    <div class="d-flex justify-space-between"><span>Saldo pendiente</span><strong class="text-primary">{{ formatMoney(booking.balance_due) }}</strong></div>
                </div>
                <v-form id="space-booking-payment-form" @submit.prevent="submit">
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
                        :hint="remainingAfter === null ? 'Puedes cobrar todo el saldo o solo un anticipo.' : `Después de este pago quedarán ${formatMoney(remainingAfter)} por cobrar.`"
                        persistent-hint
                        :error-messages="form.errors.amount"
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
                        v-model="form.paid_at"
                        label="Fecha del pago (opcional)"
                        type="date"
                        hint="Si la dejas vacía, se registra ahora."
                        persistent-hint
                        :error-messages="form.errors.paid_at"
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
                <v-btn type="submit" form="space-booking-payment-form" color="primary" variant="flat" size="large" :loading="form.processing">
                    Registrar pago
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
