<script setup>
import { computed, watch, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import ConfirmDialog from './ConfirmDialog.vue';
import { useNotificationStore } from '../Stores/notification';
import { formatAmount } from '../utils/format';
import { postFormJson } from '../utils/http';
import { usePermissions } from '../utils/permissions';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    reservation: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();
const notifications = useNotificationStore();
const can = usePermissions();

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
    () => [props.modelValue, props.reservation?.id, props.reservation?.requires_invoice, props.reservation?.invoice_status, props.reservation?.invoice_folio],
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

// CFDI file (XML) of the reservation
const xmlFile = ref(null);
const uploadingXml = ref(false);
const xmlErrors = ref({});
const removeXmlOpen = ref(false);
const removingXml = ref(false);
const MAX_XML_MB = 2;

const xmlClientError = computed(() => (
    xmlFile.value && xmlFile.value.size > MAX_XML_MB * 1024 * 1024
        ? `El archivo pesa demasiado. El XML de una factura debe pesar máximo ${MAX_XML_MB} MB.`
        : undefined
));

watch(() => [props.modelValue, props.reservation?.id], () => {
    xmlFile.value = null;
    xmlErrors.value = {};
});

async function uploadXml() {
    uploadingXml.value = true;
    xmlErrors.value = {};

    const data = new FormData();
    data.append('xml', xmlFile.value);
    data.append('type', 'income');
    data.append('reservation_id', String(props.reservation.id));

    try {
        const response = await postFormJson('/app/invoices', data);

        notifications.success(response.message);
        xmlFile.value = null;
        // The reservation comes back as invoiced, with its folio and its CFDI.
        router.reload({ preserveScroll: true });
    } catch (error) {
        if (error.status === 422) {
            xmlErrors.value = error.payload?.errors ?? {};
        } else {
            notifications.error(`No pudimos cargar el XML (${error.status ? `error ${error.status}` : 'sin conexión con el servidor'}). Inténtalo de nuevo.`);
        }
    } finally {
        uploadingXml.value = false;
    }
}

function removeXml() {
    router.delete(`/app/invoices/${props.reservation.cfdi_invoice.id}`, {
        preserveScroll: true,
        onStart: () => {
            removingXml.value = true;
        },
        onFinish: () => {
            removingXml.value = false;
            removeXmlOpen.value = false;
        },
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

                    <!-- CFDI file (XML) -->
                    <div class="mt-6 mb-4 pa-4 rounded-lg" style="background: rgba(var(--v-theme-primary), 0.06)" data-testid="reservation-cfdi">
                        <h4 class="text-title-small font-weight-bold mb-2">
                            <v-icon icon="mdi-file-code-outline" size="small" class="mr-1" />
                            Archivo CFDI (XML)
                        </h4>
                        <template v-if="reservation.cfdi_invoice">
                            <v-list lines="one" class="pa-0" bg-color="transparent">
                                <v-list-item class="px-0">
                                    <v-list-item-title class="text-body-small text-medium-emphasis">Factura</v-list-item-title>
                                    <template #append><span class="text-body-small font-weight-bold">{{ reservation.cfdi_invoice.reference }}</span></template>
                                </v-list-item>
                                <v-list-item class="px-0">
                                    <v-list-item-title class="text-body-small text-medium-emphasis">UUID</v-list-item-title>
                                    <template #append><span class="text-body-small font-weight-bold">{{ reservation.cfdi_invoice.uuid_short }}…</span></template>
                                </v-list-item>
                                <v-list-item class="px-0">
                                    <v-list-item-title class="text-body-small text-medium-emphasis">RFC del receptor</v-list-item-title>
                                    <template #append><span class="text-body-small font-weight-bold">{{ reservation.cfdi_invoice.receptor_rfc }}</span></template>
                                </v-list-item>
                                <v-list-item class="px-0">
                                    <v-list-item-title class="text-body-small text-medium-emphasis">Total</v-list-item-title>
                                    <template #append>
                                        <span class="text-body-small font-weight-bold">{{ formatAmount(reservation.cfdi_invoice.total, reservation.cfdi_invoice.currency) }}</span>
                                    </template>
                                </v-list-item>
                            </v-list>
                            <div class="d-flex flex-wrap ga-2 mt-3">
                                <v-btn variant="tonal" color="secondary" size="small" prepend-icon="mdi-file-code-outline" :href="`/app/invoices/${reservation.cfdi_invoice.id}/xml`">
                                    Descargar XML
                                </v-btn>
                                <v-btn
                                    variant="tonal"
                                    color="primary"
                                    size="small"
                                    prepend-icon="mdi-file-pdf-box"
                                    :href="`/app/invoices/${reservation.cfdi_invoice.id}/pdf`"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Ver PDF
                                </v-btn>
                                <v-btn
                                    v-if="can.manage_invoices"
                                    variant="text"
                                    color="error"
                                    size="small"
                                    prepend-icon="mdi-delete-outline"
                                    @click="removeXmlOpen = true"
                                >
                                    Quitar XML
                                </v-btn>
                            </div>
                        </template>
                        <template v-else>
                            <p class="text-body-medium text-medium-emphasis mb-3">
                                Carga el XML de la factura de esta reserva. Al guardarlo, la reserva queda como facturada.
                            </p>
                            <v-file-input
                                v-model="xmlFile"
                                label="Archivo XML"
                                accept=".xml,text/xml,application/xml"
                                prepend-icon=""
                                prepend-inner-icon="mdi-file-code-outline"
                                show-size
                                clearable
                                density="comfortable"
                                :error-messages="xmlClientError ?? xmlErrors.xml ?? xmlErrors.reservation_id"
                                class="mb-2"
                            />
                            <v-btn
                                color="primary"
                                variant="flat"
                                prepend-icon="mdi-upload-outline"
                                :loading="uploadingXml"
                                :disabled="!xmlFile || !!xmlClientError"
                                @click="uploadXml"
                            >
                                Cargar XML
                            </v-btn>
                        </template>
                    </div>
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
        <ConfirmDialog
            v-model="removeXmlOpen"
            title="¿Quitar el XML de esta reserva?"
            message="Se borra la factura guardada y la reserva vuelve a estar pendiente por facturar. El archivo XML no se puede recuperar."
            confirm-text="Sí, quitar"
            cancel-text="Cancelar"
            :loading="removingXml"
            @confirm="removeXml"
        />
    </v-dialog>
</template>

<style scoped>
.w-full {
    width: 100%;
}
</style>
