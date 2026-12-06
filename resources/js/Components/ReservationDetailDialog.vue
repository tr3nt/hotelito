<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatDay } from '../utils/dates';
import { formatDateTime, formatMoney, formatNightlyRate, whatsappUrl } from '../utils/format';
import { usePermissions } from '../utils/permissions';
import { confirmationMessage } from '../utils/reservationMessages';
import { roomReadiness } from '../utils/roomReadiness';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
        reservation: { type: Object, default: null },
    // Today's date in the hotel, to tell an arrival of today from a future one.
    today: { type: String, required: true },
});

const emit = defineEmits(['update:modelValue', 'edit', 'transition', 'register-payment', 'delete-payment', 'add-charge', 'delete-charge', 'show-statement', 'edit-invoice']);

const { smAndUp } = useDisplay();
const can = usePermissions();

const actions = {
    confirmed: { label: 'Confirmar reserva', icon: 'mdi-check-circle-outline', color: 'info', variant: 'flat' },
    checked_in: { label: 'Hacer check-in', icon: 'mdi-login', color: 'success', variant: 'flat' },
    checked_out: { label: 'Hacer check-out', icon: 'mdi-logout', color: 'primary', variant: 'flat' },
    cancelled: { label: 'Cancelar reserva', icon: 'mdi-close-circle-outline', color: 'error', variant: 'text' },
    no_show: { label: 'No se presentó', icon: 'mdi-account-off-outline', color: 'error', variant: 'text' },
};

const availableActions = computed(() =>
    (props.reservation?.allowed_transitions ?? []).map((status) => ({ status, ...actions[status] })),
);

// The guest has not arrived and the room is still being cleaned, repaired or out of service.
const readiness = computed(() => roomReadiness(props.reservation, props.today));
const whatsapp = computed(() => whatsappUrl(props.reservation?.guest?.phone));

// A confirmation only makes sense while the reservation is alive, and needs a valid phone number.
const page = usePage();
const confirmationUrl = computed(() => {
    if (!props.reservation?.is_editable) {
        return null;
    }

    return whatsappUrl(props.reservation.guest?.phone, confirmationMessage(props.reservation, page.props.auth.hotel));
});
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="680"
        :fullscreen="!smAndUp"
        scrollable
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card v-if="reservation">
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-headline-small font-weight-bold text-wrap d-flex align-center flex-wrap ga-2">
                    Reserva {{ reservation.code }}
                    <v-chip :color="reservation.status_color" variant="flat" size="small" class="font-weight-bold">
                        {{ reservation.status_label }}
                    </v-chip>
                </v-card-title>
                <v-card-subtitle class="text-body-large">{{ reservation.source_label }}</v-card-subtitle>
            </v-card-item>

            <v-card-text class="px-6">
                                <v-alert
                    v-if="readiness"
                    :type="readiness.type"
                    variant="tonal"
                    :icon="readiness.icon"
                    :title="readiness.title"
                    class="mb-4"
                >
                    {{ readiness.text }}
                    <div v-if="readiness.reportedIssue" class="mt-1"><strong>Falla reportada:</strong> {{ readiness.reportedIssue }}</div>
                    <div v-if="readiness.later" class="mt-1">{{ readiness.later }}</div>
                </v-alert>
                <v-list lines="two" class="pa-0" bg-color="transparent">
                    <v-list-item prepend-icon="mdi-account-outline" title="Huésped">
                        <template #subtitle>
                            <span class="text-body-large">{{ reservation.guest?.full_name }}</span>
                            <v-chip
                                v-if="reservation.guest?.is_vip"
                                color="accent"
                                variant="flat"
                                size="x-small"
                                prepend-icon="mdi-star"
                                class="ml-2"
                            >
                                VIP
                            </v-chip>
                            <div v-if="reservation.guest?.phone">{{ reservation.guest.phone }}</div>
                        </template>
                        <template v-if="whatsapp" #append>
                            <v-btn
                                :href="whatsapp"
                                target="_blank"
                                rel="noopener noreferrer"
                                color="success"
                                variant="tonal"
                                prepend-icon="mdi-whatsapp"
                            >
                                WhatsApp
                            </v-btn>
                        </template>
                    </v-list-item>
                    <v-list-item
                        prepend-icon="mdi-bed-double-outline"
                        title="Habitación"
                        :subtitle="`${reservation.room?.name} · ${reservation.room?.room_type_name}`"
                    />
                    <v-list-item
                        prepend-icon="mdi-calendar-range"
                        title="Estancia"
                        :subtitle="`${formatDay(reservation.check_in_date)} → ${formatDay(reservation.check_out_date)} · ${reservation.nights} ${reservation.nights === 1 ? 'noche' : 'noches'}`"
                    />
                    <v-list-item
                        prepend-icon="mdi-account-multiple-outline"
                        title="Personas"
                        :subtitle="`${reservation.adults} ${reservation.adults === 1 ? 'adulto' : 'adultos'}${reservation.children > 0 ? ` · ${reservation.children} ${reservation.children === 1 ? 'niño' : 'niños'}` : ''}`"
                    />
                    <v-list-item
                        v-if="reservation.checked_in_at"
                        prepend-icon="mdi-login"
                        title="Check-in realizado"
                        :subtitle="formatDateTime(reservation.checked_in_at)"
                    />
                    <v-list-item
                        v-if="reservation.checked_out_at"
                        prepend-icon="mdi-logout"
                        title="Check-out realizado"
                        :subtitle="formatDateTime(reservation.checked_out_at)"
                    />
                </v-list>

                                <div class="d-flex flex-wrap align-center justify-space-between ga-2 mt-4 mb-2">
                    <h3 class="text-title-medium font-weight-bold">Desglose en MXN</h3>
                    <v-btn
                        variant="tonal"
                        color="secondary"
                        prepend-icon="mdi-printer-outline"
                        @click="emit('show-statement', reservation)"
                    >
                        Ver cuenta / Imprimir
                    </v-btn>
                </div>
                <v-card variant="tonal" color="secondary" class="pa-4">
                    <div class="d-flex justify-space-between text-body-large">
                        <span>Hospedaje ({{ reservation.nights }} {{ reservation.nights === 1 ? 'noche' : 'noches' }})</span>
                        <span>{{ formatMoney(reservation.lodging_amount) }}</span>
                    </div>
                    <div class="text-body-medium text-medium-emphasis">
                        Tarifa promedio {{ formatNightlyRate(reservation.nightly_rate) }}
                    </div>
                    <div class="d-flex justify-space-between text-body-large mt-1">
                        <span>Consumos y extras</span>
                        <span>{{ formatMoney(reservation.extras_amount) }}</span>
                    </div>
                    <div class="d-flex justify-space-between text-body-large font-weight-bold mt-1">
                        <span>Total general</span>
                        <strong>{{ formatMoney(reservation.total_amount) }}</strong>
                    </div>
                    <div class="d-flex justify-space-between text-body-large">
                        <span>Pagado</span>
                        <span>{{ formatMoney(reservation.paid_amount) }}</span>
                    </div>
                    <v-divider class="my-2" />
                    <div class="d-flex justify-space-between text-title-medium font-weight-bold">
                        <span>Saldo pendiente</span>
                        <span>{{ formatMoney(reservation.balance_due) }}</span>
                    </div>
                </v-card>

                                <div class="d-flex flex-wrap align-center justify-space-between ga-2 mt-6 mb-2">
                    <h3 class="text-title-medium font-weight-bold">Consumos y cargos extra</h3>
                    <v-btn
                        v-if="reservation.is_editable"
                        color="primary"
                        variant="tonal"
                        prepend-icon="mdi-plus"
                        @click="emit('add-charge', reservation)"
                    >
                        Agregar cargo
                    </v-btn>
                </div>
                <p v-if="!reservation.charges || reservation.charges.length === 0" class="text-body-large text-medium-emphasis">
                    Todavía no hay consumos cargados a la habitación.
                </p>
                <v-list v-else lines="two" class="pa-0" bg-color="transparent">
                    <v-list-item v-for="charge in reservation.charges" :key="charge.id" class="px-0">
                        <template #prepend>
                            <v-avatar :color="charge.category_color === 'grey' ? 'grey-darken-2' : charge.category_color" size="40">
                                <v-icon :icon="charge.category_icon" color="white" />
                            </v-avatar>
                        </template>
                        <v-list-item-title class="text-wrap font-weight-bold">{{ charge.description }}</v-list-item-title>
                        <v-list-item-subtitle class="text-wrap">
                            {{ formatDateTime(charge.charged_at) }} · {{ charge.category_label }} ·
                            {{ charge.quantity }} × {{ formatMoney(charge.unit_price) }}
                            <template v-if="charge.user"> · {{ charge.user.name }}</template>
                        </v-list-item-subtitle>
                        <template #append>
                            <div class="d-flex align-center ga-1">
                                <strong>{{ formatMoney(charge.total_amount) }}</strong>
                                <v-btn
                                    v-if="can.delete_payments"
                                    icon="mdi-trash-can-outline"
                                    size="small"
                                    variant="text"
                                    color="medium-emphasis"
                                    :aria-label="`Eliminar el cargo ${charge.description}`"
                                    @click="emit('delete-charge', charge)"
                                />
                            </div>
                        </template>
                    </v-list-item>
                </v-list>

                <!-- Invoice Section -->
                <div class="d-flex flex-wrap align-center justify-space-between ga-2 mt-6 mb-2">
                    <h3 class="text-title-medium font-weight-bold">Facturación</h3>
                    <v-btn
                        v-if="reservation.is_editable"
                        color="primary"
                        variant="tonal"
                        prepend-icon="mdi-receipt-text-outline"
                        @click="emit('edit-invoice', reservation)"
                    >
                        {{ reservation.requires_invoice ? 'Editar factura' : 'Agregar factura' }}
                    </v-btn>
                </div>
                <v-card v-if="reservation.requires_invoice" variant="tonal" color="secondary" class="pa-4 mb-6">
                    <div class="d-flex align-center justify-space-between mb-2">
                        <span class="text-body-large font-weight-bold">Estado de facturación:</span>
                        <v-chip :color="reservation.invoice_status_color" variant="flat" class="font-weight-bold">
                            {{ reservation.invoice_status_label }}
                        </v-chip>
                    </div>
                    <div v-if="reservation.invoice_folio" class="text-body-medium">
                        <strong>Folio:</strong> {{ reservation.invoice_folio }}
                    </div>
                    <div v-if="reservation.invoiced_at" class="text-body-medium text-medium-emphasis">
                        Facturado el {{ formatDateTime(reservation.invoiced_at) }}
                    </div>
                </v-card>
                <p v-else class="text-body-large text-medium-emphasis mb-6">
                    Esta reserva no requiere factura.
                </p>

                <div class="d-flex flex-wrap align-center justify-space-between ga-2 mt-6 mb-2">
                    <h3 class="text-title-medium font-weight-bold">Pagos y devoluciones</h3>
                    <v-btn
                        color="primary"
                        variant="tonal"
                        prepend-icon="mdi-cash-plus"
                        @click="emit('register-payment', reservation)"
                    >
                        Registrar pago / devolución
                    </v-btn>
                </div>
                <p v-if="!reservation.payments || reservation.payments.length === 0" class="text-body-large text-medium-emphasis">
                    Todavía no hay pagos registrados en esta reserva.
                </p>
                <v-list v-else lines="two" class="pa-0" bg-color="transparent">
                    <v-list-item v-for="payment in reservation.payments" :key="payment.id" class="px-0">
                        <template #prepend>
                            <v-avatar :color="payment.method_color" variant="tonal" size="40">
                                <v-icon :icon="payment.method_icon" />
                            </v-avatar>
                        </template>
                        <v-list-item-title class="font-weight-bold">
                            {{ payment.type_label }} · {{ payment.method_label }}
                        </v-list-item-title>
                        <v-list-item-subtitle class="text-wrap">
                            {{ formatDateTime(payment.paid_at) }}
                            <template v-if="payment.reference"> · {{ payment.reference }}</template>
                            <template v-if="payment.user"> · {{ payment.user.name }}</template>
                        </v-list-item-subtitle>
                        <template #append>
                            <div class="d-flex align-center ga-1">
                                <strong :class="payment.type === 'refund' ? 'text-error' : 'text-success'">
                                    {{ payment.type === 'refund' ? '−' : '' }}{{ formatMoney(payment.amount) }}
                                </strong>
                                <v-btn
                                    v-if="can.delete_payments"
                                    icon="mdi-trash-can-outline"
                                    size="small"
                                    variant="text"
                                    color="medium-emphasis"
                                    :aria-label="`Eliminar el movimiento de ${formatMoney(payment.amount)}`"
                                    @click="emit('delete-payment', payment)"
                                />
                            </div>
                        </template>
                    </v-list-item>
                </v-list>

                <v-btn
                    v-if="confirmationUrl"
                    :href="confirmationUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    color="success"
                    variant="tonal"
                    size="large"
                    prepend-icon="mdi-whatsapp"
                    class="mt-6"
                >
                    Enviar confirmación por WhatsApp
                </v-btn>

                <template v-if="reservation.notes">
                    <h3 class="text-title-medium font-weight-bold mt-4 mb-2">Notas</h3>
                    <p class="text-body-large notes-text">{{ reservation.notes }}</p>
                </template>

                <div v-if="availableActions.length > 0" class="mt-6">
                    <h3 class="text-title-medium font-weight-bold mb-3">¿Qué quieres hacer?</h3>
                    <div class="d-flex flex-column flex-sm-row flex-wrap ga-2">
                        <v-btn
                            v-for="action in availableActions"
                            :key="action.status"
                            :color="action.color"
                            :variant="action.variant"
                            :prepend-icon="action.icon"
                            size="large"
                            @click="emit('transition', reservation, action.status)"
                        >
                            {{ action.label }}
                        </v-btn>
                    </div>
                    <p v-if="reservation.allowed_transitions.includes('checked_out')" class="text-body-medium text-medium-emphasis mt-2">
                        Al hacer check-out, la habitación pasará a «En limpieza».
                    </p>
                </div>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-btn variant="text" size="large" @click="emit('update:modelValue', false)">Cerrar</v-btn>
                <v-spacer />
                <v-btn
                    v-if="reservation.is_editable"
                    color="primary"
                    variant="tonal"
                    size="large"
                    prepend-icon="mdi-pencil-outline"
                    @click="emit('edit', reservation)"
                >
                    Editar
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.notes-text {
    white-space: pre-line;
}
</style>
