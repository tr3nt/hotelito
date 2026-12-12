<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import LinkBtn from '../../../Components/LinkBtn.vue';
import ReservationCalendar from '../../../Components/ReservationCalendar.vue';
import ReservationDetailDialog from '../../../Components/ReservationDetailDialog.vue';
import PaymentFormDialog from '../../../Components/PaymentFormDialog.vue';
import ReservationChargeFormDialog from '../../../Components/ReservationChargeFormDialog.vue';
import ReservationFormDialog from '../../../Components/ReservationFormDialog.vue';
import ReservationStatementDialog from '../../../Components/ReservationStatementDialog.vue';
import ReservationInvoiceDialog from '../../../Components/ReservationInvoiceDialog.vue';
import SpaceEventCalendar from '../../../Components/SpaceEventCalendar.vue';
import { addDays, formatDay } from '../../../utils/dates';
import { formatMoney } from '../../../utils/format';
import { roomReadiness } from '../../../utils/roomReadiness';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const can = usePermissions();

const props = defineProps({
    today: { type: String, required: true },
    calendar: { type: Object, required: true },
    rooms: { type: Array, required: true },
    calendarReservations: { type: Array, required: true },
    reservations: { type: Array, required: true },
    pagination: { type: Object, required: true },
    statuses: { type: Array, required: true },
    sources: { type: Array, required: true },
        paymentMethods: { type: Array, required: true },
    chargeCategories: { type: Array, required: true },
    hotelContact: { type: Object, required: true },
    paymentTypes: { type: Array, required: true },
    invoiceStatuses: { type: Array, required: true },
    filters: { type: Object, required: true },
    calendarSpaces: { type: Array, required: true },
    calendarSpaceBookings: { type: Array, required: true },
    auth: { type: Object, required: true },
});

const view = ref(props.filters.view ?? 'calendar');
const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? null);
const invoiceStatus = ref(props.filters.invoice_status ?? null);
const loading = ref(false);

/**
 * Visit the page keeping every query parameter that is not being changed.
 * The URL is the source of truth, so a redirect after saving brings the user back to the same view.
 */
function visit({ startDate = props.calendar.start_date, page = 1, only }) {
    const params = { view: view.value };

    if (startDate !== props.calendar.default_start_date) {
        params.start_date = startDate;
    }
    if (status.value !== null) {
        params.status = status.value;
    }
    if (invoiceStatus.value !== null) {
        params.invoice_status = invoiceStatus.value;
    }
    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (page > 1) {
        params.page = page;
    }

    router.get('/app/reservations', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
}

const calendarProps = ['calendar', 'calendarReservations', 'filters'];
const listProps = ['reservations', 'pagination', 'filters'];

function changeView(newView) {
    view.value = newView;
    visit({ only: ['filters'] });
}

function navigateCalendar(direction) {
    const startDate = {
        previous: addDays(props.calendar.start_date, -7),
        next: addDays(props.calendar.start_date, 7),
        today: props.calendar.default_start_date,
    }[direction];

    visit({ startDate, only: calendarProps });
}

let searchTimer = null;

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit({ only: listProps }), 300);
});
watch(status, () => visit({ only: listProps }));
watch(invoiceStatus, () => visit({ only: listProps }));

onBeforeUnmount(() => clearTimeout(searchTimer));

const hasFilters = computed(() => search.value.trim() !== '' || status.value !== null || invoiceStatus.value !== null);

function clearFilters() {
    search.value = '';
    status.value = null;
    invoiceStatus.value = null;
}

const headers = [
    { title: 'Código', key: 'code', sortable: false },
    { title: 'Huésped', key: 'guest', sortable: false },
    { title: 'Habitación', key: 'room', sortable: false },
    { title: 'Fechas', key: 'dates', sortable: false },
    { title: 'Noches', key: 'nights', sortable: false, align: 'end' },
    { title: 'Total / saldo', key: 'total', sortable: false, align: 'end' },
    { title: 'Estado', key: 'status', sortable: false },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

// Reservation forms.
const formOpen = ref(false);
const editingReservation = ref(null);
const prefill = ref(null);

function openCreate(cell = null) {
    editingReservation.value = null;
    prefill.value = cell;
    formOpen.value = true;
}

function openEdit(reservation) {
    detailOpen.value = false;
    editingReservation.value = reservation;
    prefill.value = null;
    formOpen.value = true;
}

// Detail. The reservation is read from the current props, so it always shows fresh data.
const detailOpen = ref(false);
const detailId = ref(null);

const detailReservation = computed(
    () => [...props.calendarReservations, ...props.reservations].find((item) => item.id === detailId.value) ?? null,
);

function openDetail(reservation) {
    detailId.value = reservation.id;
    detailOpen.value = true;

    // The room may have been cleaned or sent to maintenance since this page loaded: refresh what the notice depends on.
    router.reload({ only: ['calendarReservations', 'reservations'], preserveScroll: true, preserveState: true });
}

// Status changes always go through a confirmation.
const transitionOpen = ref(false);
const transitioning = ref(false);
const pendingTransition = ref(null);

const transitionCopy = {
    confirmed: {
        title: '¿Confirmar esta reserva?',
        message: (r) => `Confirmaremos la reserva ${r.code} de ${r.guest?.full_name}.`,
        confirmText: 'Confirmar',
        color: 'info',
    },
    checked_in: {
        title: '¿Hacer el check-in?',
                message: (r) => {
            const readiness = roomReadiness(r, props.today);
            const warning = readiness ? ` Ojo: ${readiness.title.charAt(0).toLowerCase()}${readiness.title.slice(1)}.` : '';
            return `Registraremos la llegada de ${r.guest?.full_name} a la habitación ${r.room?.name}.${warning}`;
        },
        confirmText: 'Hacer check-in',
        color: 'success',
    },
    checked_out: {
        title: '¿Hacer el check-out?',
        message: (r) => {
            const balance = r.balance_due > 0 ? ` Aún queda un saldo pendiente de ${formatMoney(r.balance_due)}.` : '';

            return `Registraremos la salida de ${r.guest?.full_name}. La habitación ${r.room?.name} pasará a «En limpieza».${balance}`;
        },
        confirmText: 'Hacer check-out',
        color: 'primary',
    },
    cancelled: {
        title: '¿Cancelar esta reserva?',
        message: (r) => `Cancelaremos la reserva ${r.code}. Las fechas quedarán libres en el calendario.`,
        confirmText: 'Sí, cancelar',
        color: 'error',
    },
    no_show: {
        title: '¿Marcar como «No se presentó»?',
        message: (r) => `${r.guest?.full_name} no llegó. Las fechas de la reserva ${r.code} quedarán libres.`,
        confirmText: 'Marcar',
        color: 'error',
    },
};

const currentTransition = computed(() => {
    if (pendingTransition.value === null) {
        return null;
    }

    return transitionCopy[pendingTransition.value.status];
});

function askTransition(reservation, newStatus) {
    pendingTransition.value = { reservation, status: newStatus };
    transitionOpen.value = true;
}

function confirmTransition() {
    const { reservation, status: newStatus } = pendingTransition.value;

    transitioning.value = true;

    router.patch(
        `/app/reservations/${reservation.id}/status`,
        { status: newStatus },
        {
            preserveScroll: true,
            onSuccess: () => {
                detailOpen.value = false;
            },
            onFinish: () => {
                transitioning.value = false;
                transitionOpen.value = false;
            },
        },
    );
}

// Refunds are only offered to users who may record them.
const allowedPaymentTypes = computed(() =>
    props.paymentTypes.filter((type) => type.value !== 'refund' || can.value.refund_payments),
);

// Payments and refunds of the reservation shown in the detail.
const paymentFormOpen = ref(false);

function openPaymentForm() {
    paymentFormOpen.value = true;
}

const deletePaymentOpen = ref(false);
const deletingPayment = ref(null);
const deletingPaymentBusy = ref(false);

function askDeletePayment(payment) {
    deletingPayment.value = payment;
    deletePaymentOpen.value = true;
}

function confirmDeletePayment() {
    deletingPaymentBusy.value = true;

    router.delete(`/app/payments/${deletingPayment.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingPaymentBusy.value = false;
            deletePaymentOpen.value = false;
        },
    });
}

// Consumptions and extras charged to the room, and the printable statement of account.
const chargeFormOpen = ref(false);
const deleteChargeOpen = ref(false);
const deletingCharge = ref(null);
const deletingChargeBusy = ref(false);
const statementOpen = ref(false);
const invoiceDialogOpen = ref(false);

function askDeleteCharge(charge) {
    deletingCharge.value = charge;
    deleteChargeOpen.value = true;
}

function confirmDeleteCharge() {
    deletingChargeBusy.value = true;

    router.delete(`/app/reservations/${detailReservation.value.id}/charges/${deletingCharge.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingChargeBusy.value = false;
            deleteChargeOpen.value = false;
        },
    });
}

// The next step of the stay, offered as a one-click button in the list.
const quickActions = {
    pending: { status: 'confirmed', label: 'Confirmar', icon: 'mdi-check-circle-outline', color: 'info' },
    confirmed: { status: 'checked_in', label: 'Check-in', icon: 'mdi-login', color: 'success' },
    checked_in: { status: 'checked_out', label: 'Check-out', icon: 'mdi-logout', color: 'primary' },
};
</script>

<template>
    <Head title="Reservas" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Reservas</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Mira la ocupación de tus habitaciones y administra cada estancia.
                </p>
            </div>
            <v-btn
                v-if="rooms.length > 0"
                data-tour="btn-new-reservation"
                color="primary"
                variant="flat"
                size="large"
                prepend-icon="mdi-plus"
                @click="openCreate()"
            >
                Nueva reserva
            </v-btn>
        </div>

        <v-card v-if="rooms.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="secondary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-bed-double-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Primero agrega tus habitaciones</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Para crear reservas necesitas al menos una habitación activa.
            </p>
            <LinkBtn href="/app/rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-bed-double-outline">
                Ir a Habitaciones
            </LinkBtn>
        </v-card>

        <template v-else>
            <v-btn-toggle
                :model-value="view"
                data-tour="reservations-view-toggle"
                mandatory
                color="primary"
                variant="outlined"
                divided
                class="mb-6"
                aria-label="Cambiar vista"
                @update:model-value="changeView"
            >
                <v-btn value="calendar" prepend-icon="mdi-calendar-month-outline">Calendario</v-btn>
                <v-btn value="list" prepend-icon="mdi-format-list-bulleted">Listado</v-btn>
                <v-btn 
                    v-if="auth.hotel.has_spaces"
                    value="events" 
                    prepend-icon="mdi-party-popper"
                >
                    Eventos
                </v-btn>
            </v-btn-toggle>

            <div v-show="view === 'calendar'" :class="{ 'is-loading': loading }" class="view-panel">
                <ReservationCalendar
                    :calendar="calendar"
                    :rooms="rooms"
                    :reservations="calendarReservations"
                    :statuses="statuses"
                    :today="today"
                    @navigate="navigateCalendar"
                    @create="openCreate"
                    @select="openDetail"
                />
            </div>

            <div v-show="view === 'list'">
                <v-card variant="flat" border class="filter-card pa-4 mb-6" data-tour="reservations-filters">
                    <v-progress-linear
                        :active="loading"
                        indeterminate
                        color="primary"
                        height="3"
                        absolute
                        location="bottom"
                    />
                    <v-row dense align="center">
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="search"
                                label="Buscar por código o huésped"
                                prepend-inner-icon="mdi-magnify"
                                clearable
                                hide-details
                                autocomplete="off"
                            />
                        </v-col>
                        <v-col cols="12" sm="6" md="2">
                            <v-select
                                v-model="status"
                                :items="statuses"
                                item-title="label"
                                item-value="value"
                                label="Estado"
                                clearable
                                hide-details
                            />
                        </v-col>
                        <v-col cols="12" sm="6" md="2">
                            <v-select
                                v-model="invoiceStatus"
                                :items="invoiceStatuses"
                                item-title="label"
                                item-value="value"
                                label="Factura"
                                clearable
                                hide-details
                            />
                        </v-col>
                        <v-col cols="12" sm="4" md="2">
                            <v-btn
                                v-if="hasFilters"
                                variant="text"
                                color="primary"
                                block
                                prepend-icon="mdi-filter-off-outline"
                                @click="clearFilters"
                            >
                                Limpiar
                            </v-btn>
                        </v-col>
                    </v-row>
                </v-card>

                <v-card v-if="reservations.length === 0" variant="flat" border class="text-center pa-8">
                    <v-icon icon="mdi-calendar-search" size="48" color="medium-emphasis" class="mb-3" />
                    <h2 class="text-title-large font-weight-bold mb-2">
                        {{ hasFilters ? 'No encontramos reservas' : 'Aún no tienes reservas' }}
                    </h2>
                    <p class="text-body-large text-medium-emphasis mb-4">
                        {{ hasFilters ? 'Prueba con otra búsqueda o quita los filtros.' : 'Crea la primera con el botón «Nueva reserva».' }}
                    </p>
                    <v-btn v-if="hasFilters" variant="tonal" color="primary" @click="clearFilters">Limpiar filtros</v-btn>
                </v-card>

                <v-card v-else variant="flat" border>
                    <v-data-table-server
                        :headers="headers"
                        :items="reservations"
                        :items-length="pagination.total"
                        :items-per-page="pagination.per_page"
                        :loading="loading"
                        item-value="id"
                        mobile-breakpoint="lg"
                        hide-default-footer
                    >
                        <template #item.code="{ item }">
                            <a
                                href="#"
                                class="text-title-medium font-weight-bold text-high-emphasis reservation-code"
                                @click.prevent="openDetail(item)"
                            >
                                {{ item.code }}
                            </a>
                        </template>

                        <template #item.guest="{ item }">
                            <div class="py-2">
                                <span class="text-body-large font-weight-bold">{{ item.guest?.full_name }}</span>
                                <v-chip
                                    v-if="item.guest?.is_vip"
                                    color="accent"
                                    variant="flat"
                                    size="x-small"
                                    prepend-icon="mdi-star"
                                    class="ml-2"
                                >
                                    VIP
                                </v-chip>
                            </div>
                        </template>

                        <template #item.room="{ item }">
                            <div>
                                                                <strong>{{ item.room?.name }}</strong>
                                <div class="text-body-medium text-medium-emphasis">{{ item.room?.room_type_name }}</div>
                                <v-chip
                                    v-if="roomReadiness(item, today)"
                                    :color="roomReadiness(item, today).status === 'cleaning' ? 'warning' : 'error'"
                                    variant="flat"
                                    size="x-small"
                                    :prepend-icon="roomReadiness(item, today).icon"
                                    class="mt-1 font-weight-bold"
                                >
                                    {{ roomReadiness(item, today).label }}
                                </v-chip>
                            </div>
                        </template>

                        <template #item.dates="{ item }">
                            {{ formatDay(item.check_in_date) }} → {{ formatDay(item.check_out_date) }}
                        </template>

                        <template #item.total="{ item }">
                            <div>
                                <strong>{{ formatMoney(item.total_amount) }}</strong>
                                <div
                                    class="text-body-medium"
                                    :class="item.balance_due > 0 ? 'text-error' : 'text-success'"
                                >
                                    {{ item.balance_due > 0 ? `Saldo ${formatMoney(item.balance_due)}` : 'Pagada' }}
                                </div>
                            </div>
                        </template>

                        <template #item.status="{ item }">
                            <div class="d-flex flex-wrap ga-1 align-center">
                                <v-chip :color="item.status_color" variant="flat" size="small" class="font-weight-bold">
                                    {{ item.status_label }}
                                </v-chip>
                                <v-chip
                                    v-if="item.requires_invoice"
                                    :color="item.invoice_status_color"
                                    variant="flat"
                                    size="x-small"
                                    class="font-weight-bold cursor-pointer"
                                    @click="openDetail(item)"
                                    :title="`Haz clic para editar la facturación`"
                                >
                                    {{ item.invoice_status_label }}
                                </v-chip>
                            </div>
                        </template>

                        <template #item.actions="{ item }">
                            <div class="d-flex justify-end align-center flex-wrap ga-1 py-1">
                                <v-btn
                                    v-if="quickActions[item.status]"
                                    :color="quickActions[item.status].color"
                                    :prepend-icon="quickActions[item.status].icon"
                                    variant="tonal"
                                    size="small"
                                    @click="askTransition(item, quickActions[item.status].status)"
                                >
                                    {{ quickActions[item.status].label }}
                                </v-btn>
                                <template v-if="item.cfdi_invoice">
                                    <v-btn
                                        icon="mdi-file-code-outline"
                                        variant="text"
                                        color="secondary"
                                        :href="`/app/invoices/${item.cfdi_invoice.id}/xml`"
                                        :aria-label="`Descargar el XML de la factura de la reserva ${item.code}`"
                                        title="Descargar XML de la factura"
                                    />
                                    <v-btn
                                        icon="mdi-file-pdf-box"
                                        variant="text"
                                        color="primary"
                                        :href="`/app/invoices/${item.cfdi_invoice.id}/pdf`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :aria-label="`Ver el PDF de la factura de la reserva ${item.code} en una pestaña nueva`"
                                        title="Ver PDF de la factura"
                                    />
                                </template>
                                <v-btn
                                    icon="mdi-eye-outline"
                                    variant="text"
                                    color="secondary"
                                    :aria-label="`Ver detalle de la reserva ${item.code}`"
                                    @click="openDetail(item)"
                                />
                                <v-btn
                                    v-if="item.is_editable"
                                    icon="mdi-pencil-outline"
                                    variant="text"
                                    color="primary"
                                    :aria-label="`Editar la reserva ${item.code}`"
                                    @click="openEdit(item)"
                                />
                            </div>
                        </template>
                    </v-data-table-server>

                    <v-divider />
                    <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                        <span class="text-body-large text-medium-emphasis">
                            Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                            {{ pagination.total === 1 ? 'reserva' : 'reservas' }}
                        </span>
                        <v-pagination
                            v-if="pagination.last_page > 1"
                            :model-value="pagination.current_page"
                            :length="pagination.last_page"
                            :total-visible="5"
                            density="comfortable"
                            color="primary"
                            @update:model-value="visit({ page: $event, only: listProps })"
                        />
                    </div>
                </v-card>
            </div>

            <div v-show="view === 'events'" :class="{ 'is-loading': loading }" class="view-panel">
                <SpaceEventCalendar
                    :calendar="calendar"
                    :spaces="calendarSpaces"
                    :space-bookings="calendarSpaceBookings"
                    :today="today"
                    @navigate="navigateCalendar"
                />
            </div>
        </template>

        <ReservationFormDialog
            v-model="formOpen"
            :reservation="editingReservation"
            :prefill="prefill"
            :sources="sources"
            :payment-methods="paymentMethods"
            :today="today"
        />
        <ReservationDetailDialog
                        v-model="detailOpen"
            :reservation="detailReservation"
            :today="today"
            @edit="openEdit"
            @transition="askTransition"
                        @register-payment="openPaymentForm"
            @delete-payment="askDeletePayment"
            @add-charge="chargeFormOpen = true"
            @delete-charge="askDeleteCharge"
            @show-statement="statementOpen = true"
            @edit-invoice="invoiceDialogOpen = true"
        />
        <ReservationChargeFormDialog v-model="chargeFormOpen" :reservation="detailReservation" :categories="chargeCategories" />
        <ReservationStatementDialog v-model="statementOpen" :reservation="detailReservation" :hotel="hotelContact" />
        <ReservationInvoiceDialog v-model="invoiceDialogOpen" :reservation="detailReservation" />
        <ConfirmDialog
            v-model="deleteChargeOpen"
            title="¿Quitar este cargo?"
            :message="`Vas a quitar «${deletingCharge?.description ?? ''}» por ${formatMoney(deletingCharge?.total_amount ?? 0)}. El total y el saldo de la reserva se recalcularán. Úsalo solo si se capturó por error.`"
            confirm-text="Quitar cargo"
            :loading="deletingChargeBusy"
            @confirm="confirmDeleteCharge"
        />
        <PaymentFormDialog
            v-model="paymentFormOpen"
            :reservation="detailReservation"
            :methods="paymentMethods"
            :types="allowedPaymentTypes"
        />
        <ConfirmDialog
            v-model="deletePaymentOpen"
            title="¿Eliminar este movimiento?"
            :message="`Vas a eliminar ${deletingPayment?.type_label?.toLowerCase() ?? 'el movimiento'} de ${formatMoney(deletingPayment?.amount ?? 0)}. El saldo de la reserva se recalculará. Úsalo solo si se capturó por error.`"
            :loading="deletingPaymentBusy"
            @confirm="confirmDeletePayment"
        />

        <ConfirmDialog
            v-if="currentTransition"
            v-model="transitionOpen"
            :title="currentTransition.title"
            :message="currentTransition.message(pendingTransition.reservation)"
            :confirm-text="currentTransition.confirmText"
            cancel-text="Volver"
            :color="currentTransition.color"
            :loading="transitioning"
            @confirm="confirmTransition"
        />
    </div>
</template>

<style scoped>
.filter-card {
    position: relative;
    overflow: hidden;
}

.view-panel {
    transition: opacity 0.2s ease;
}

.view-panel.is-loading {
    opacity: 0.6;
}

.reservation-code {
    text-decoration: none;
}

.reservation-code:hover {
    text-decoration: underline;
}
</style>
