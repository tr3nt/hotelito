<script setup>
import { computed, watch, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    reservation: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    requires_invoice: false,
    invoice_status: 'not_required',
    invoice_folio: '',
});

const invoiceStatusOptions = [
    { value: 'pending', label: 'Pendiente por facturar', color: 'warning' },
    { value: 'invoiced', label: 'Facturada', color: 'success' },
];

const copied = ref(false);

watch(
    () => [props.modelValue, props.reservation?.id],
    ([open, reservationId]) => {
        if (!open || !reservationId) {
            return;
        }

        copied.value = false;
        form.clearErrors();
        form.defaults({
            requires_invoice: props.reservation?.requires_invoice ?? false,
            invoice_status: props.reservation?.invoice_status ?? 'not_required',
            invoice_folio: props.reservation?.invoice_folio ?? '',
        });
        form.reset();
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    form.patch(`/app/reservations/${props.reservation.id}/invoice`, {
        preserveScroll: true,
        onSuccess: close,
    });
}

const guestFiscalData = computed(() => {
    const guest = props.reservation?.guest;
    if (!guest) return [];

    return [
        { label: 'RFC', value: guest.rfc },
        { label: 'Razón social', value: guest.business_name },
        { label: 'Código postal fiscal', value: guest.fiscal_zip_code },
        { label: 'Régimen fiscal', value: guest.tax_regime },
        { label: 'Uso de CFDI', value: guest.cfdi_use },
    ].filter(item => item.value);
});

const hasFiscalData = computed(() => guestFiscalData.value.length > 0);

function copyFiscalData() {
    const text = guestFiscalData.value
        .map(item => `${item.label}: ${item.value}`)
        .join('\n');

    navigator.clipboard.writeText(text).then(() => {
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    });
}

const statusChanged = computed(() => {
    const original = props.reservation?.invoice_status ?? 'not_required';
    return form.invoice_status !== original;
});
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="600"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card v-if="reservation">
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                Facturación: Reserva {{ reservation.code }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-form id="invoice-form" @submit.prevent="submit">
                    <!-- Require Invoice Switch -->
                    <div class="mb-4">
                        <h3 class="text-title-medium font-weight-bold mb-3">
                            <v-icon icon="mdi-receipt-text-outline" color="primary" class="mr-1" /> Requerimientos de factura
                        </h3>
                        <v-switch
                            v-model="form.requires_invoice"
                            color="primary"
                            label="Esta reserva requiere factura"
                            :hint="form.requires_invoice ? 'Marca el estado de facturación más abajo' : 'Desactiva si no necesita factura'"
                            persistent-hint
                        />
                    </div>

                    <!-- Invoice Status Section -->
                    <v-expand-transition>
                        <div v-if="form.requires_invoice" class="mb-4 pa-4 rounded-lg" style="background: rgba(var(--v-theme-primary), 0.08)">
                            <h4 class="text-title-small font-weight-bold mb-2">Estado de facturación</h4>
                            <v-btn-toggle
                                v-model="form.invoice_status"
                                class="w-full mb-4"
                                divided
                                mandatory
                            >
                                <v-btn
                                    value="pending"
                                    class="flex-grow-1"
                                    variant="flat"
                                    color="warning"
                                >
                                    <v-icon icon="mdi-clock-outline" class="mr-1" />
                                    <span class="d-none d-sm-inline">Pendiente</span>
                                    <span class="d-sm-none">Por facturar</span>
                                </v-btn>
                                <v-btn
                                    value="invoiced"
                                    class="flex-grow-1"
                                    variant="flat"
                                    color="success"
                                >
                                    <v-icon icon="mdi-check-circle-outline" class="mr-1" />
                                    <span class="d-none d-sm-inline">Facturada</span>
                                    <span class="d-sm-none">Facturada</span>
                                </v-btn>
                            </v-btn-toggle>

                            <v-text-field
                                v-model="form.invoice_folio"
                                label="Folio de factura (opcional)"
                                placeholder="F001-2026-00123"
                                hint="Referencia o folio de tu sistema de facturación"
                                persistent-hint
                                :error-messages="form.errors.invoice_folio"
                            />
                        </div>
                    </v-expand-transition>

                    <!-- Guest Fiscal Data -->
                    <div class="mt-6 mb-4 pa-4 rounded-lg" style="background: rgba(var(--v-theme-secondary), 0.08)">
                        <h4 class="text-title-small font-weight-bold mb-2">
                            <v-icon icon="mdi-account-card-details-outline" size="small" class="mr-1" />
                            Datos fiscales del huésped
                        </h4>
                        <v-alert
                            v-if="!hasFiscalData"
                            type="info"
                            variant="tonal"
                            icon="mdi-information-outline"
                            closable
                            class="mb-0"
                        >
                            Los datos fiscales del huésped no están completos. Ve a la ficha del huésped para completarlos.
                        </v-alert>
                        <v-list v-else lines="one" class="pa-0" bg-color="transparent">
                            <v-list-item v-for="data in guestFiscalData" :key="data.label" class="px-0">
                                <v-list-item-title class="text-body-small text-medium-emphasis">
                                    {{ data.label }}
                                </v-list-item-title>
                                <template #append>
                                    <span class="text-body-small font-weight-bold">{{ data.value }}</span>
                                </template>
                            </v-list-item>
                        </v-list>
                        <v-btn
                            v-if="hasFiscalData"
                            variant="text"
                            color="primary"
                            size="small"
                            prepend-icon="mdi-content-copy"
                            class="mt-3"
                            :loading="copied"
                            @click="copyFiscalData"
                        >
                            {{ copied ? 'Copiado' : 'Copiar datos fiscales' }}
                        </v-btn>
                    </div>
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">
                    Cancelar
                </v-btn>
                <v-btn
                    type="submit"
                    form="invoice-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                    :disabled="!statusChanged && form.invoice_folio === (reservation.invoice_folio ?? '')"
                >
                    Guardar facturación
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.w-full {
    width: 100%;
}
</style>
