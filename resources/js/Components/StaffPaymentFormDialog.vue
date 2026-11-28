<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatDay, isoWeekNumber, monthShort, monthYearLabel } from '../utils/dates';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    employee: { type: Object, default: null },
    paymentTypes: { type: Array, required: true },
    methods: { type: Array, required: true },
    today: { type: String, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    type: 'salary',
    method: 'cash',
    amount: '',
    paid_at: '',
    period_label: '',
    notes: '',
});

// A label for the pay period that matches how often the employee is paid.
function suggestedPeriod() {
    const day = Number(props.today.slice(8));

    return (
        {
            daily: formatDay(props.today),
            weekly: `Semana ${isoWeekNumber(props.today)}`,
            biweekly: `${day <= 15 ? '1ra' : '2da'} quincena ${monthShort(props.today)}`,
            monthly: monthYearLabel(props.today),
        }[props.employee?.pay_frequency] ?? ''
    );
}

function suggestedAmount() {
    return props.employee?.base_pay > 0 ? String(props.employee.base_pay) : '';
}

watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            type: 'salary',
            method: 'cash',
            amount: suggestedAmount(),
            paid_at: props.today,
            period_label: suggestedPeriod(),
            notes: '',
        });
        form.reset();
    },
    { immediate: true },
);

// A salary starts from the agreed pay; tips, bonuses and advances have no fixed amount.
watch(
    () => form.type,
    (type) => {
        form.clearErrors();
        form.amount = type === 'salary' ? suggestedAmount() : '';
        form.period_label = type === 'salary' ? suggestedPeriod() : '';
    },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.post(`/app/staff/${props.employee.id}/payments`, {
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
        <v-card v-if="employee">
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">Registrar pago</v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                {{ employee.full_name }} · {{ employee.position }} · {{ employee.pay_frequency_label }}
                <template v-if="employee.base_pay > 0"> · Sueldo base {{ formatMoney(employee.base_pay) }}</template>
            </v-card-subtitle>

            <v-card-text class="px-6 pt-4">
                <v-form id="staff-payment-form" @submit.prevent="submit">
                    <v-btn-toggle
                        v-model="form.type"
                        mandatory
                        divided
                        variant="outlined"
                        color="primary"
                        class="mb-4 flex-wrap h-auto"
                        aria-label="Tipo de pago"
                    >
                        <v-btn v-for="type in paymentTypes" :key="type.value" :value="type.value">
                            {{ type.label }}
                        </v-btn>
                    </v-btn-toggle>
                    <div v-if="form.errors.type" class="text-error text-body-medium mb-2">{{ form.errors.type }}</div>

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
                        class="mb-2"
                    />
                    <v-row dense>
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.method"
                                :items="methods"
                                item-title="label"
                                item-value="value"
                                label="Forma de pago"
                                :error-messages="form.errors.method"
                            >
                                <template #item="{ props: itemProps, item }">
                                    <v-list-item v-bind="itemProps" :prepend-icon="item.icon" />
                                </template>
                            </v-select>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.paid_at"
                                label="Fecha del pago"
                                type="date"
                                :max="today"
                                :error-messages="form.errors.paid_at"
                            />
                        </v-col>
                    </v-row>
                    <v-text-field
                        v-model="form.period_label"
                        label="Periodo (opcional)"
                        placeholder="Semana 48, 1ra quincena nov…"
                        autocomplete="off"
                        :error-messages="form.errors.period_label"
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
                    form="staff-payment-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    Registrar pago
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
