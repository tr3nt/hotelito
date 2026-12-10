<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import LinkBtn from '../../../Components/LinkBtn.vue';
import SpaceBookingFormDialog from '../../../Components/SpaceBookingFormDialog.vue';
import SpaceBookingPaymentDialog from '../../../Components/SpaceBookingPaymentDialog.vue';
import { addMonths, formatDay, monthYearLabel } from '../../../utils/dates';
import { formatDateTime, formatMoney } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const props = defineProps({
    today: { type: String, required: true },
    bookings: { type: Array, required: true },
    pagination: { type: Object, required: true },
    spaces: { type: Array, required: true },
    statuses: { type: Array, required: true },
    methods: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const can = usePermissions();

const month = ref(props.filters.month);
const status = ref(props.filters.status ?? null);
const spaceId = ref(props.filters.space_id ?? null);
const loading = ref(false);

// Prefill for new event modal
const initialSpaceId = ref(null);
const initialEventDate = ref(null);

const hasActiveSpaces = computed(() => props.spaces.some((space) => space.is_active));
const hasFilters = computed(() => status.value !== null || spaceId.value !== null);
const monthLabel = computed(() => monthYearLabel(`${month.value}-01`));
const spaceItems = computed(() => props.spaces.map((space) => ({ title: space.name, value: space.id })));

function visit(page = 1) {
    const params = { month: month.value };

    if (status.value !== null) {
        params.status = status.value;
    }

    if (spaceId.value !== null) {
        params.space_id = spaceId.value;
    }

    if (page > 1) {
        params.page = page;
    }

    router.get('/app/space-bookings', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['bookings', 'pagination', 'filters'],
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
}

function moveMonth(step) {
    month.value = addMonths(`${month.value}-01`, step).slice(0, 7);
}

function goToToday() {
    month.value = props.today.slice(0, 7);
}

// A month is only applied once it is complete (`2026-12`).
watch([month, status, spaceId], () => {
    if (/^\d{4}-\d{2}$/.test(month.value)) {
        visit();
    }
});

function clearFilters() {
    status.value = null;
    spaceId.value = null;
}

// Event form
const formOpen = ref(false);
const editingBooking = ref(null);

/**
 * Opens the form for a new event. This is what the "Nuevo evento" button runs.
 * `prefill` only comes from the events calendar link (empty cell of a space and day).
 */
function openCreate(prefill = null) {
    editingBooking.value = null;
    initialSpaceId.value = prefill?.spaceId ?? null;
    initialEventDate.value = prefill?.eventDate ?? null;
    formOpen.value = true;
}

const page = usePage();

/**
 * Query string of the current page. `window.location` is the source of truth (it is already updated
 * when the component mounts); the Inertia page url is the fallback.
 */
function currentSearchParams() {
    const fromWindow = new URLSearchParams(window.location.search);

    if (fromWindow.has('new_event')) {
        return fromWindow;
    }

    const url = page.url ?? '';
    const queryStart = url.indexOf('?');

    return new URLSearchParams(queryStart === -1 ? '' : url.slice(queryStart + 1));
}

/**
 * The events calendar links here with `new_event=1&prefill_space_id=..&prefill_date=..`.
 * These names never collide with the list filters (`space_id`, `status`, `month`).
 */
async function openNewEventFromUrl() {
    const params = currentSearchParams();

    if (params.get('new_event') !== '1') {
        return;
    }

    // Same condition that shows the "Nuevo evento" button.
    if (hasActiveSpaces.value) {
        const rawSpaceId = Number(params.get('prefill_space_id'));
        const space = props.spaces.find((item) => item.is_active && Number(item.id) === rawSpaceId);
        const rawDate = params.get('prefill_date') ?? '';

        openCreate({
            spaceId: space ? Number(space.id) : null,
            eventDate: /^\d{4}-\d{2}-\d{2}$/.test(rawDate) ? rawDate : null,
        });

        // Let the dialog load its form before the link params are removed.
        await nextTick();
    }

    // Only remove our own params; month, status and space_id filters stay.
    const cleaned = new URLSearchParams(window.location.search);
    ['new_event', 'prefill_space_id', 'prefill_date'].forEach((key) => cleaned.delete(key));
    const search = cleaned.toString();
    window.history.replaceState(window.history.state, '', window.location.pathname + (search ? `?${search}` : '') + window.location.hash);
}

onMounted(openNewEventFromUrl);

// Inertia can reuse this page for another visit without unmounting it.
watch(() => page.url, openNewEventFromUrl);

function openEdit(booking) {
    editingBooking.value = booking;
    formOpen.value = true;
}

// Payments
const paymentOpen = ref(false);
const payingBooking = ref(null);

function openPayment(booking) {
    payingBooking.value = booking;
    paymentOpen.value = true;
}

// Status changes
const transitionCopy = {
    confirmed: {
        label: 'Confirmar',
        icon: 'mdi-check-circle-outline',
        color: 'info',
        title: '¿Confirmar este evento?',
        message: (booking) => `Confirmaremos «${booking.event_name}» del ${formatDay(booking.event_date)}.`,
        confirmText: 'Confirmar',
    },
    completed: {
        label: 'Completar',
        icon: 'mdi-flag-checkered',
        color: 'success',
        title: '¿Marcar el evento como completado?',
        message: (booking) => `«${booking.event_name}» ya se realizó.${booking.balance_due > 0 ? ` Aún queda un saldo pendiente de ${formatMoney(booking.balance_due)}.` : ''}`,
        confirmText: 'Completar',
    },
    cancelled: {
        label: 'Cancelar',
        icon: 'mdi-close-circle-outline',
        color: 'error',
        title: '¿Cancelar este evento?',
        message: (booking) => `Cancelaremos «${booking.event_name}». El horario quedará libre para otro evento.`,
        confirmText: 'Sí, cancelar',
    },
};

const transitionOpen = ref(false);
const pendingTransition = ref(null);
const transitioning = ref(false);

function askTransition(booking, nextStatus) {
    pendingTransition.value = { booking, status: nextStatus };
    transitionOpen.value = true;
}

const currentTransition = computed(() => {
    const pending = pendingTransition.value;

    if (!pending) {
        return { title: '', message: '', confirmText: 'Confirmar', color: 'info' };
    }

    const copy = transitionCopy[pending.status];

    return { ...copy, message: copy.message(pending.booking) };
});

function confirmTransition() {
    transitioning.value = true;
    router.patch(
        `/app/space-bookings/${pendingTransition.value.booking.id}/status`,
        { status: pendingTransition.value.status },
        {
            preserveScroll: true,
            onFinish: () => {
                transitioning.value = false;
                transitionOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Eventos" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Eventos</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Agenda los salones, jardines y el restaurante, y lleva el cobro de cada evento.
                </p>
            </div>
            <v-btn
                v-if="hasActiveSpaces"
                color="primary"
                variant="flat"
                size="large"
                prepend-icon="mdi-plus"
                @click="openCreate()"
            >
                Nuevo evento
            </v-btn>
        </div>

        <v-card v-if="spaces.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="secondary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-view-dashboard-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Primero registra un espacio</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Para agendar eventos necesitas al menos un espacio, por ejemplo un salón o el jardín.
            </p>
            <LinkBtn v-if="can.manage_rooms" href="/app/spaces" color="primary" variant="flat" size="large" prepend-icon="mdi-view-dashboard-outline">
                Ir a Espacios
            </LinkBtn>
            <p v-else class="text-body-large">Pídele a un encargado o al dueño que registre los espacios.</p>
        </v-card>

        <template v-else>
            <v-card variant="flat" border class="pa-4 mb-6">
                <v-progress-linear :active="loading" indeterminate color="primary" height="3" absolute location="bottom" />
                <v-row dense align="center">
                    <v-col cols="12" md="5">
                        <div class="d-flex align-center ga-2">
                            <v-btn icon="mdi-chevron-left" variant="outlined" color="primary" aria-label="Mes anterior" @click="moveMonth(-1)" />
                            <v-text-field
                                v-model="month"
                                type="month"
                                label="Mes"
                                hide-details
                                :aria-label="`Mes de los eventos: ${monthLabel}`"
                            />
                            <v-btn icon="mdi-chevron-right" variant="outlined" color="primary" aria-label="Mes siguiente" @click="moveMonth(1)" />
                            <v-btn variant="tonal" color="primary" class="d-none d-sm-flex" @click="goToToday">Este mes</v-btn>
                        </div>
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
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
                    <v-col cols="12" sm="6" md="3">
                        <v-select v-model="spaceId" :items="spaceItems" label="Espacio" clearable hide-details />
                    </v-col>
                    <v-col v-if="hasFilters" cols="12" md="1">
                        <v-btn variant="text" color="primary" block prepend-icon="mdi-filter-off-outline" @click="clearFilters">
                            Limpiar
                        </v-btn>
                    </v-col>
                </v-row>
            </v-card>

            <v-card v-if="bookings.length === 0" variant="flat" border class="text-center pa-8">
                <v-icon icon="mdi-calendar-search" size="48" color="medium-emphasis" class="mb-3" />
                <h2 class="text-title-large font-weight-bold mb-2">
                    {{ hasFilters ? 'No encontramos eventos' : `Sin eventos en ${monthLabel}` }}
                </h2>
                <p class="text-body-large text-medium-emphasis mb-4">
                    {{ hasFilters ? 'Prueba con otro filtro o quita los filtros.' : 'Registra uno con el botón «Nuevo evento» o revisa otro mes.' }}
                </p>
                <v-btn v-if="hasFilters" variant="tonal" color="primary" @click="clearFilters">Limpiar filtros</v-btn>
            </v-card>

            <div v-else class="d-flex flex-column ga-4">
                <v-card v-for="booking in bookings" :key="booking.id" variant="flat" border>
                    <v-card-text class="pa-5">
                        <div class="d-flex flex-column flex-md-row justify-space-between ga-4">
                            <div class="min-width-0">
                                <div class="d-flex flex-wrap align-center ga-2 mb-2">
                                    <v-chip :color="booking.status_color" variant="flat" size="small" :prepend-icon="booking.status_icon" class="font-weight-bold">
                                        {{ booking.status_label }}
                                    </v-chip>
                                    <span class="text-title-medium font-weight-bold">
                                        {{ formatDay(booking.event_date) }} · {{ booking.start_time }} - {{ booking.end_time }}
                                    </span>
                                </div>
                                <div class="text-headline-small font-weight-bold text-wrap">{{ booking.event_name }}</div>
                                <div class="d-flex flex-column ga-1 mt-2 text-body-large">
                                    <div class="d-flex align-center ga-2">
                                        <v-icon icon="mdi-view-dashboard-outline" color="secondary" size="20" />
                                        {{ booking.space_name }}
                                        <template v-if="booking.guests_count"> · {{ booking.guests_count }} invitados</template>
                                    </div>
                                    <div class="d-flex align-center ga-2">
                                        <v-icon icon="mdi-account-outline" color="secondary" size="20" />
                                        {{ booking.client_name }}
                                        <span v-if="booking.client_phone" class="text-medium-emphasis">· {{ booking.client_phone }}</span>
                                    </div>
                                </div>
                                <p v-if="booking.notes" class="text-body-medium text-medium-emphasis mt-2">{{ booking.notes }}</p>
                            </div>
                            <div class="flex-shrink-0 text-md-right">
                                <div class="text-body-medium text-medium-emphasis">Total</div>
                                <div class="text-title-large font-weight-bold">{{ formatMoney(booking.total_amount) }}</div>
                                <div class="text-body-large mt-1">
                                    Abonado <strong>{{ formatMoney(booking.paid_amount) }}</strong>
                                </div>
                                <div
                                    class="text-body-large font-weight-bold"
                                    :class="booking.balance_due > 0 && booking.status !== 'cancelled' ? 'text-primary' : 'text-success'"
                                >
                                    <template v-if="booking.status === 'cancelled'">Cancelado</template>
                                    <template v-else-if="booking.balance_due > 0">Saldo {{ formatMoney(booking.balance_due) }}</template>
                                    <template v-else>Pagado</template>
                                </div>
                            </div>
                        </div>

                        <div v-if="booking.payments.length > 0" class="mt-4">
                            <div class="text-label-large text-medium-emphasis mb-1">Pagos recibidos</div>
                            <div v-for="payment in booking.payments" :key="payment.id" class="text-body-medium">
                                {{ formatDateTime(payment.paid_at) }} · {{ payment.method_label }} · <strong>{{ formatMoney(payment.amount) }}</strong>
                                <span v-if="payment.received_by" class="text-medium-emphasis"> · {{ payment.received_by }}</span>
                            </div>
                        </div>
                    </v-card-text>
                    <v-divider />
                    <v-card-actions class="px-4 py-3 ga-2 flex-wrap">
                        <v-btn
                            v-if="booking.can_receive_payments"
                            variant="flat"
                            color="primary"
                            prepend-icon="mdi-cash-plus"
                            @click="openPayment(booking)"
                        >
                            Registrar pago
                        </v-btn>
                        <v-btn
                            v-for="next in booking.allowed_transitions"
                            :key="next"
                            :variant="next === 'cancelled' ? 'text' : 'tonal'"
                            :color="transitionCopy[next].color"
                            :prepend-icon="transitionCopy[next].icon"
                            @click="askTransition(booking, next)"
                        >
                            {{ transitionCopy[next].label }}
                        </v-btn>
                        <v-spacer />
                        <v-btn v-if="booking.is_editable" variant="text" color="primary" prepend-icon="mdi-pencil-outline" @click="openEdit(booking)">
                            Editar
                        </v-btn>
                    </v-card-actions>
                </v-card>

                <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
                    <span class="text-body-large text-medium-emphasis">
                        Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                        {{ pagination.total === 1 ? 'evento' : 'eventos' }}
                    </span>
                    <v-pagination
                        v-if="pagination.last_page > 1"
                        :model-value="pagination.current_page"
                        :length="pagination.last_page"
                        :total-visible="5"
                        density="comfortable"
                        color="primary"
                        @update:model-value="visit"
                    />
                </div>
            </div>
        </template>

        <SpaceBookingFormDialog 
            v-model="formOpen" 
            :booking="editingBooking" 
            :spaces="spaces" 
            :today="today"
            :initial-space-id="initialSpaceId"
            :initial-event-date="initialEventDate"
        />
        <SpaceBookingPaymentDialog v-model="paymentOpen" :booking="payingBooking" :methods="methods" />
        <ConfirmDialog
            v-model="transitionOpen"
            :title="currentTransition.title"
            :message="currentTransition.message"
            :confirm-text="currentTransition.confirmText"
            cancel-text="Volver"
            :color="currentTransition.color"
            :loading="transitioning"
            @confirm="confirmTransition"
        />
    </div>
</template>
