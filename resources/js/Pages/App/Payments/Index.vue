<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import FinanceSectionTabs from '../../../Components/FinanceSectionTabs.vue';
import { addDays, formatDay } from '../../../utils/dates';
import { formatDateTime, formatMoney } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const can = usePermissions();

const props = defineProps({
    today: { type: String, required: true },
    summary: { type: Object, required: true },
    payments: { type: Array, required: true },
    pagination: { type: Object, required: true },
    methods: { type: Array, required: true },
    types: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const method = ref(props.filters.method ?? null);
const type = ref(props.filters.type ?? null);
const search = ref(props.filters.search ?? '');
const loading = ref(false);

const monthStart = computed(() => `${props.today.slice(0, 8)}01`);

const shortcuts = computed(() => [
    { key: 'today', label: 'Hoy', from: props.today, to: props.today },
    { key: 'yesterday', label: 'Ayer', from: addDays(props.today, -1), to: addDays(props.today, -1) },
    { key: 'week', label: 'Últimos 7 días', from: addDays(props.today, -6), to: props.today },
    { key: 'month', label: 'Este mes', from: monthStart.value, to: props.today },
]);

const activeShortcut = computed(
    () => shortcuts.value.find((item) => item.from === dateFrom.value && item.to === dateTo.value)?.key ?? null,
);

const periodLabel = computed(() =>
    dateFrom.value === dateTo.value
        ? formatDay(dateFrom.value)
        : `${formatDay(dateFrom.value)} al ${formatDay(dateTo.value)}`,
);

function visit(page = 1) {
    const params = { date_from: dateFrom.value, date_to: dateTo.value };

    if (method.value !== null) {
        params.method = method.value;
    }
    if (type.value !== null) {
        params.type = type.value;
    }
    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (page > 1) {
        params.page = page;
    }

    router.get('/app/payments', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['summary', 'payments', 'pagination', 'filters'],
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
}

function applyShortcut(shortcut) {
    dateFrom.value = shortcut.from;
    dateTo.value = shortcut.to;
    visit();
}

// A custom range is only applied once both dates are complete and in order.
function applyCustomRange() {
    if (!dateFrom.value || !dateTo.value) {
        return;
    }

    if (dateTo.value < dateFrom.value) {
        dateTo.value = dateFrom.value;
    }

    visit();
}

let searchTimer = null;

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit(), 300);
});
watch([method, type], () => visit());

onBeforeUnmount(() => clearTimeout(searchTimer));

const hasMovementFilters = computed(() => method.value !== null || type.value !== null || search.value.trim() !== '');

function clearMovementFilters() {
    search.value = '';
    method.value = null;
    type.value = null;
}

const allHeaders = [
    { title: 'Fecha y hora', key: 'paid_at', sortable: false },
    { title: 'Reserva', key: 'reservation', sortable: false },
    { title: 'Huésped', key: 'guest', sortable: false },
    { title: 'Tipo', key: 'type', sortable: false },
    { title: 'Forma de pago', key: 'method', sortable: false },
    { title: 'Referencia', key: 'reference', sortable: false },
    { title: 'Registró', key: 'user', sortable: false },
    { title: 'Monto', key: 'amount', sortable: false, align: 'end' },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

// Only users who may delete payments get the actions column.
const headers = computed(() => allHeaders.filter((header) => header.key !== 'actions' || can.value.delete_payments));

// Cards of the cut: the three usual methods always, "Otro" only when it has movements.
const methodCards = computed(() =>
    props.methods
        .filter((item) => item.value !== 'other' || props.summary.by_method.other !== 0)
        .map((item) => ({ ...item, amount: props.summary.by_method[item.value] ?? 0 })),
);

const deleteOpen = ref(false);
const deletingPayment = ref(null);
const deleting = ref(false);

function askDelete(payment) {
    deletingPayment.value = payment;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/payments/${deletingPayment.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Caja y pagos" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold mb-1">Caja y movimientos</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Revisa lo cobrado y devuelto para cuadrar tu caja.
            </p>
        </div>
        <FinanceSectionTabs current="payments" />

        <v-card variant="flat" border class="filter-card pa-4 mb-6">
            <v-progress-linear :active="loading" indeterminate color="primary" height="3" absolute location="bottom" />

            <div class="d-flex flex-wrap ga-2 mb-4" role="group" aria-label="Atajos de fecha">
                <v-btn
                    v-for="shortcut in shortcuts"
                    :key="shortcut.key"
                    :variant="activeShortcut === shortcut.key ? 'flat' : 'outlined'"
                    color="primary"
                    @click="applyShortcut(shortcut)"
                >
                    {{ shortcut.label }}
                </v-btn>
            </div>

            <v-row dense>
                <v-col cols="12" sm="6" md="3">
                    <v-text-field
                        v-model="dateFrom"
                        label="Desde"
                        type="date"
                        :max="today"
                        hide-details
                        @update:model-value="applyCustomRange"
                    />
                </v-col>
                <v-col cols="12" sm="6" md="3">
                    <v-text-field
                        v-model="dateTo"
                        label="Hasta"
                        type="date"
                        :min="dateFrom"
                        :max="today"
                        hide-details
                        @update:model-value="applyCustomRange"
                    />
                </v-col>
                <v-col cols="12" sm="6" md="3">
                    <v-select
                        v-model="method"
                        :items="methods"
                        item-title="label"
                        item-value="value"
                        label="Forma de pago"
                        clearable
                        hide-details
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :prepend-icon="item.icon" />
                        </template>
                    </v-select>
                </v-col>
                <v-col cols="12" sm="6" md="3">
                    <v-select
                        v-model="type"
                        :items="types"
                        item-title="label"
                        item-value="value"
                        label="Tipo de movimiento"
                        clearable
                        hide-details
                    />
                </v-col>
            </v-row>
        </v-card>

        <!-- Cut of the period: always covers the whole range, whatever the filters of the table. -->
        <h2 class="text-title-large font-weight-bold mb-3">Corte del periodo · {{ periodLabel }}</h2>
        <v-row>
            <v-col cols="12" lg="5">
                <v-card color="primary" variant="flat" class="h-100 pa-3">
                    <v-card-text>
                        <div class="text-title-medium">Neto en caja</div>
                        <div class="text-display-small font-weight-bold my-1">{{ formatMoney(summary.net) }}</div>
                        <div class="text-body-large">
                            Cobrado {{ formatMoney(summary.collected) }} · Devuelto {{ formatMoney(summary.refunded) }}
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" lg="7">
                <v-row dense class="h-100">
                    <v-col v-for="card in methodCards" :key="card.value" cols="12" sm="4" :lg="methodCards.length > 3 ? 3 : 4">
                        <v-card variant="flat" border class="h-100">
                            <v-card-text>
                                <div class="d-flex align-center ga-2 mb-1">
                                    <v-avatar :color="card.color" variant="tonal" size="36">
                                        <v-icon :icon="card.icon" />
                                    </v-avatar>
                                    <span class="text-title-medium font-weight-bold">{{ card.label }}</span>
                                </div>
                                <div
                                    class="text-headline-small font-weight-bold"
                                    :class="card.amount < 0 ? 'text-error' : ''"
                                >
                                    {{ formatMoney(card.amount) }}
                                </div>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>
            </v-col>
        </v-row>

        <div class="d-flex flex-column flex-md-row align-md-center justify-space-between ga-3 mt-8 mb-3">
            <h2 class="text-title-large font-weight-bold">Movimientos</h2>
            <div class="d-flex flex-column flex-sm-row ga-2 search-box">
                <v-text-field
                    v-model="search"
                    label="Buscar por reserva, huésped o referencia"
                    prepend-inner-icon="mdi-magnify"
                    clearable
                    hide-details
                    density="comfortable"
                    autocomplete="off"
                />
                <v-btn v-if="hasMovementFilters" variant="text" color="primary" prepend-icon="mdi-filter-off-outline" @click="clearMovementFilters">
                    Limpiar
                </v-btn>
            </div>
        </div>

        <v-card v-if="payments.length === 0" variant="flat" border class="text-center pa-8">
            <v-icon icon="mdi-cash-remove" size="48" color="medium-emphasis" class="mb-3" />
            <h3 class="text-title-large font-weight-bold mb-2">
                {{ hasMovementFilters ? 'No encontramos movimientos' : 'No hay movimientos en este periodo' }}
            </h3>
            <p class="text-body-large text-medium-emphasis">
                {{ hasMovementFilters ? 'Prueba con otra búsqueda o quita los filtros.' : 'Los pagos y devoluciones que registres en tus reservas aparecerán aquí.' }}
            </p>
        </v-card>

        <v-card v-else variant="flat" border>
            <v-data-table-server
                :headers="headers"
                :items="payments"
                :items-length="pagination.total"
                :items-per-page="pagination.per_page"
                :loading="loading"
                item-value="id"
                mobile-breakpoint="lg"
                hide-default-footer
            >
                <template #item.paid_at="{ item }">{{ formatDateTime(item.paid_at) }}</template>

                <template #item.reservation="{ item }">
                    <strong>{{ item.reservation?.code }}</strong>
                </template>

                <template #item.guest="{ item }">{{ item.reservation?.guest_name }}</template>

                <template #item.type="{ item }">
                    <v-chip :color="item.type_color" variant="flat" size="small" class="font-weight-bold">
                        {{ item.type_label }}
                    </v-chip>
                </template>

                <template #item.method="{ item }">
                    <span class="d-inline-flex align-center ga-2">
                        <v-icon :icon="item.method_icon" :color="item.method_color" />
                        {{ item.method_label }}
                    </span>
                </template>

                <template #item.reference="{ item }">{{ item.reference ?? '—' }}</template>

                <template #item.user="{ item }">{{ item.user?.name }}</template>

                <template #item.amount="{ item }">
                    <strong :class="item.type === 'refund' ? 'text-error' : 'text-success'">
                        {{ item.type === 'refund' ? '−' : '' }}{{ formatMoney(item.amount) }}
                    </strong>
                </template>

                <template #item.actions="{ item }">
                    <v-btn
                        v-if="can.delete_payments"
                        icon="mdi-trash-can-outline"
                        variant="text"
                        color="error"
                        :aria-label="`Eliminar el movimiento de ${formatMoney(item.amount)} de la reserva ${item.reservation?.code}`"
                        @click="askDelete(item)"
                    />
                </template>
            </v-data-table-server>

            <v-divider />
            <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                <span class="text-body-large text-medium-emphasis">
                    Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                    {{ pagination.total === 1 ? 'movimiento' : 'movimientos' }}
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
        </v-card>

        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este movimiento?"
            :message="`Vas a eliminar el movimiento de ${formatMoney(deletingPayment?.amount ?? 0)} de la reserva ${deletingPayment?.reservation?.code ?? ''}. El saldo de la reserva se recalculará. Úsalo solo si se capturó por error.`"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>

<style scoped>
.filter-card {
    position: relative;
    overflow: hidden;
}

.search-box {
    min-width: min(100%, 460px);
}
</style>
