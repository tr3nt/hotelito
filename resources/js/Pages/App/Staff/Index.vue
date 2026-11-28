<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import EmployeeFormDialog from '../../../Components/EmployeeFormDialog.vue';
import StaffPaymentFormDialog from '../../../Components/StaffPaymentFormDialog.vue';
import { endOfMonth, endOfWeek, formatDay, previousMonthRange, startOfMonth, startOfWeek } from '../../../utils/dates';
import { formatMoney } from '../../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    today: { type: String, required: true },
    employees: { type: Array, required: true },
    linkableUsers: { type: Array, required: true },
    summary: { type: Object, required: true },
    payments: { type: Array, required: true },
    pagination: { type: Object, required: true },
    frequencies: { type: Array, required: true },
    paymentTypes: { type: Array, required: true },
    methods: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const tab = ref(props.filters.tab ?? 'employees');
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const employeeId = ref(props.filters.employee_id ?? null);
const type = ref(props.filters.type ?? null);
const loading = ref(false);

/**
 * Visit the page keeping every filter. The URL is the source of truth, so the redirect after saving
 * brings the user back to the same tab and period.
 */
function visit({ page = 1, only }) {
    const params = { tab: tab.value, date_from: dateFrom.value, date_to: dateTo.value };

    if (employeeId.value !== null) {
        params.employee_id = employeeId.value;
    }
    if (type.value !== null) {
        params.type = type.value;
    }
    if (page > 1) {
        params.page = page;
    }

    router.get('/app/staff', params, {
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

const paymentProps = ['summary', 'payments', 'pagination', 'filters'];

function changeTab(newTab) {
    tab.value = newTab;
    visit({ only: ['filters'] });
}

const shortcuts = computed(() => {
    const [previousFrom, previousTo] = previousMonthRange(props.today);

    return [
        { key: 'week', label: 'Esta semana', from: startOfWeek(props.today), to: endOfWeek(props.today) },
        { key: 'month', label: 'Este mes', from: startOfMonth(props.today), to: endOfMonth(props.today) },
        { key: 'previous', label: 'Mes anterior', from: previousFrom, to: previousTo },
    ];
});

const activeShortcut = computed(
    () => shortcuts.value.find((item) => item.from === dateFrom.value && item.to === dateTo.value)?.key ?? null,
);

function applyShortcut(shortcut) {
    dateFrom.value = shortcut.from;
    dateTo.value = shortcut.to;
    visit({ only: paymentProps });
}

// A custom range is only applied once both dates are complete and in order.
function applyCustomRange() {
    if (!dateFrom.value || !dateTo.value) {
        return;
    }

    if (dateTo.value < dateFrom.value) {
        dateTo.value = dateFrom.value;
    }

    visit({ only: paymentProps });
}

watch([employeeId, type], () => visit({ only: paymentProps }));

const periodLabel = computed(() => `${formatDay(dateFrom.value)} al ${formatDay(dateTo.value)}`);

const employeeFilterItems = computed(() => props.employees.map((employee) => ({ title: employee.full_name, value: employee.id })));

const summaryCards = computed(() => [
    { title: 'Total pagado', value: props.summary.total, icon: 'mdi-cash-multiple', color: 'primary' },
    { title: 'Sueldos', value: props.summary.salaries, icon: 'mdi-briefcase-outline', color: 'secondary' },
    { title: 'Propinas y bonos', value: props.summary.tips_and_bonuses, icon: 'mdi-hand-coin-outline', color: 'success' },
    { title: 'Adelantos', value: props.summary.advances, icon: 'mdi-cash-fast', color: 'warning' },
]);

const employeeHeaders = [
    { title: 'Nombre', key: 'full_name', sortable: false },
    { title: 'Puesto', key: 'position', sortable: false },
    { title: 'Se le paga', key: 'pay_frequency', sortable: false },
    { title: 'Sueldo base', key: 'base_pay', sortable: false, align: 'end' },
    { title: 'Estado', key: 'status', sortable: false },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

const paymentHeaders = [
    { title: 'Fecha', key: 'paid_at', sortable: false },
    { title: 'Empleado', key: 'employee', sortable: false },
    { title: 'Tipo', key: 'type', sortable: false },
    { title: 'Periodo / nota', key: 'detail', sortable: false },
    { title: 'Forma de pago', key: 'method', sortable: false },
    { title: 'Registró', key: 'user', sortable: false },
    { title: 'Monto', key: 'amount', sortable: false, align: 'end' },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

// Employees.
const employeeFormOpen = ref(false);
const editingEmployee = ref(null);

function openCreateEmployee() {
    editingEmployee.value = null;
    employeeFormOpen.value = true;
}

function openEditEmployee(employee) {
    editingEmployee.value = employee;
    employeeFormOpen.value = true;
}

const toggleOpen = ref(false);
const togglingEmployee = ref(null);
const toggling = ref(false);

function askToggle(employee) {
    togglingEmployee.value = employee;
    toggleOpen.value = true;
}

function confirmToggle() {
    toggling.value = true;

    router.patch(
        `/app/staff/${togglingEmployee.value.id}/toggle-active`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                toggling.value = false;
                toggleOpen.value = false;
            },
        },
    );
}

// Payments.
const paymentFormOpen = ref(false);
const payingEmployee = ref(null);

function openPayment(employee) {
    payingEmployee.value = employee;
    paymentFormOpen.value = true;
}

const deleteOpen = ref(false);
const deletingPayment = ref(null);
const deleting = ref(false);

function askDelete(payment) {
    deletingPayment.value = payment;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/staff/payments/${deletingPayment.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Personal" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-4">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Personal</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Sueldos, propinas y adelantos de quienes trabajan en tu hotel.
                </p>
            </div>
            <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-account-plus-outline" @click="openCreateEmployee">
                Nuevo empleado
            </v-btn>
        </div>

        <v-tabs
            :model-value="tab"
            color="primary"
            align-tabs="start"
            class="mb-6 border-b"
            aria-label="Secciones de personal"
            @update:model-value="changeTab"
        >
            <v-tab value="employees" prepend-icon="mdi-badge-account-outline" class="text-title-medium">Empleados</v-tab>
            <v-tab value="payments" prepend-icon="mdi-cash-multiple" class="text-title-medium">Pagos y propinas</v-tab>
        </v-tabs>

        <!-- Employees -->
        <div v-show="tab === 'employees'">
            <v-card v-if="employees.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
                <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                    <v-icon icon="mdi-badge-account-outline" size="48" />
                </v-avatar>
                <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes personal registrado</h2>
                <p class="text-body-large text-medium-emphasis mb-6">
                    Agrega a tus recamareras, mantenimiento o velador para llevar el control de sus pagos.
                </p>
                <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-account-plus-outline" @click="openCreateEmployee">
                    Agregar mi primer empleado
                </v-btn>
            </v-card>

            <v-card v-else variant="flat" border>
                <v-data-table
                    :headers="employeeHeaders"
                    :items="employees"
                    item-value="id"
                    mobile-breakpoint="lg"
                    hide-default-footer
                    :items-per-page="-1"
                >
                    <template #item.full_name="{ item }">
                        <div class="py-2">
                            <div class="text-title-medium font-weight-bold">{{ item.full_name }}</div>
                            <div v-if="item.phone" class="text-body-medium text-medium-emphasis">{{ item.phone }}</div>
                            <v-chip
                                v-if="item.user_id"
                                size="x-small"
                                color="secondary"
                                variant="tonal"
                                prepend-icon="mdi-account-key-outline"
                                class="mt-1"
                            >
                                Entra al sistema
                            </v-chip>
                        </div>
                    </template>

                    <template #item.pay_frequency="{ item }">{{ item.pay_frequency_label }}</template>

                    <template #item.base_pay="{ item }">
                        <strong>{{ formatMoney(item.base_pay) }}</strong>
                    </template>

                    <template #item.status="{ item }">
                        <v-chip
                            :color="item.is_active ? 'success' : 'grey'"
                            variant="tonal"
                            size="small"
                            :prepend-icon="item.is_active ? 'mdi-check-circle-outline' : 'mdi-cancel'"
                            class="font-weight-bold"
                        >
                            {{ item.is_active ? 'Activo' : 'Inactivo' }}
                        </v-chip>
                    </template>

                    <template #item.actions="{ item }">
                        <div class="d-flex justify-end flex-wrap ga-1 py-1">
                            <v-btn
                                v-if="item.is_active"
                                color="primary"
                                variant="flat"
                                size="small"
                                prepend-icon="mdi-cash-plus"
                                @click="openPayment(item)"
                            >
                                Registrar pago
                            </v-btn>
                            <v-btn variant="tonal" color="primary" size="small" prepend-icon="mdi-pencil-outline" @click="openEditEmployee(item)">
                                Editar
                            </v-btn>
                            <v-btn
                                variant="text"
                                size="small"
                                :color="item.is_active ? 'error' : 'success'"
                                :prepend-icon="item.is_active ? 'mdi-account-off-outline' : 'mdi-account-check-outline'"
                                @click="askToggle(item)"
                            >
                                {{ item.is_active ? 'Desactivar' : 'Activar' }}
                            </v-btn>
                        </div>
                    </template>
                </v-data-table>
            </v-card>
        </div>

        <!-- Payments and tips -->
        <div v-show="tab === 'payments'">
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
                        <v-text-field v-model="dateFrom" label="Desde" type="date" hide-details @update:model-value="applyCustomRange" />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-text-field
                            v-model="dateTo"
                            label="Hasta"
                            type="date"
                            :min="dateFrom"
                            hide-details
                            @update:model-value="applyCustomRange"
                        />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-select
                            v-model="employeeId"
                            :items="employeeFilterItems"
                            label="Empleado"
                            clearable
                            hide-details
                        />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-select
                            v-model="type"
                            :items="paymentTypes"
                            item-title="label"
                            item-value="value"
                            label="Tipo de pago"
                            clearable
                            hide-details
                        />
                    </v-col>
                </v-row>
            </v-card>

            <h2 class="text-title-large font-weight-bold mb-3">Resumen del periodo · {{ periodLabel }}</h2>
            <v-row>
                <v-col v-for="card in summaryCards" :key="card.title" cols="12" sm="6" lg="3">
                    <v-card variant="flat" border class="h-100">
                        <v-card-text>
                            <div class="d-flex align-center ga-2 mb-1">
                                <v-avatar :color="card.color" variant="tonal" size="36">
                                    <v-icon :icon="card.icon" />
                                </v-avatar>
                                <span class="text-title-medium font-weight-bold">{{ card.title }}</span>
                            </div>
                            <div class="text-headline-small font-weight-bold">{{ formatMoney(card.value) }}</div>
                        </v-card-text>
                    </v-card>
                </v-col>
            </v-row>

            <h2 class="text-title-large font-weight-bold mt-8 mb-3">Movimientos</h2>

            <v-card v-if="payments.length === 0" variant="flat" border class="text-center pa-8">
                <v-icon icon="mdi-cash-remove" size="48" color="medium-emphasis" class="mb-3" />
                <h3 class="text-title-large font-weight-bold mb-2">No hay pagos en este periodo</h3>
                <p class="text-body-large text-medium-emphasis">
                    Registra un pago desde la pestaña Empleados con el botón «Registrar pago».
                </p>
            </v-card>

            <v-card v-else variant="flat" border>
                <v-data-table-server
                    :headers="paymentHeaders"
                    :items="payments"
                    :items-length="pagination.total"
                    :items-per-page="pagination.per_page"
                    :loading="loading"
                    item-value="id"
                    mobile-breakpoint="lg"
                    hide-default-footer
                >
                    <template #item.paid_at="{ item }">{{ formatDay(item.paid_at) }}</template>

                    <template #item.employee="{ item }">
                        <div>
                            <strong>{{ item.employee?.full_name }}</strong>
                            <div class="text-body-medium text-medium-emphasis">{{ item.employee?.position }}</div>
                        </div>
                    </template>

                    <template #item.type="{ item }">
                        <v-chip :color="item.type_color" variant="flat" size="small" class="font-weight-bold">
                            {{ item.type_label }}
                        </v-chip>
                    </template>

                    <template #item.detail="{ item }">
                        <div>
                            <div v-if="item.period_label">{{ item.period_label }}</div>
                            <div v-if="item.notes" class="text-body-medium text-medium-emphasis">{{ item.notes }}</div>
                            <span v-if="!item.period_label && !item.notes">—</span>
                        </div>
                    </template>

                    <template #item.method="{ item }">
                        <span class="d-inline-flex align-center ga-2">
                            <v-icon :icon="item.method_icon" :color="item.method_color" />
                            {{ item.method_label }}
                        </span>
                    </template>

                    <template #item.user="{ item }">{{ item.user?.name }}</template>

                    <template #item.amount="{ item }">
                        <strong>{{ formatMoney(item.amount) }}</strong>
                    </template>

                    <template #item.actions="{ item }">
                        <v-btn
                            icon="mdi-trash-can-outline"
                            variant="text"
                            color="error"
                            :aria-label="`Eliminar el pago de ${formatMoney(item.amount)} de ${item.employee?.full_name}`"
                            @click="askDelete(item)"
                        />
                    </template>
                </v-data-table-server>

                <v-divider />
                <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                    <span class="text-body-large text-medium-emphasis">
                        Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                        {{ pagination.total === 1 ? 'pago' : 'pagos' }}
                    </span>
                    <v-pagination
                        v-if="pagination.last_page > 1"
                        :model-value="pagination.current_page"
                        :length="pagination.last_page"
                        :total-visible="5"
                        density="comfortable"
                        color="primary"
                        @update:model-value="visit({ page: $event, only: paymentProps })"
                    />
                </div>
            </v-card>
        </div>

        <EmployeeFormDialog
            v-model="employeeFormOpen"
            :employee="editingEmployee"
            :frequencies="frequencies"
            :linkable-users="linkableUsers"
        />
        <StaffPaymentFormDialog
            v-model="paymentFormOpen"
            :employee="payingEmployee"
            :payment-types="paymentTypes"
            :methods="methods"
            :today="today"
        />

        <ConfirmDialog
            v-model="toggleOpen"
            :title="togglingEmployee?.is_active ? '¿Desactivar a este empleado?' : '¿Activar a este empleado?'"
            :message="togglingEmployee?.is_active
                ? `${togglingEmployee?.full_name} dejará de aparecer para nuevos pagos. Su historial de pagos se conserva.`
                : `${togglingEmployee?.full_name} volverá a aparecer para registrar pagos.`"
            :confirm-text="togglingEmployee?.is_active ? 'Desactivar' : 'Activar'"
            :color="togglingEmployee?.is_active ? 'error' : 'success'"
            :loading="toggling"
            @confirm="confirmToggle"
        />
        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este pago?"
            :message="`Vas a eliminar ${deletingPayment?.type_label?.toLowerCase() ?? 'el pago'} de ${formatMoney(deletingPayment?.amount ?? 0)} a ${deletingPayment?.employee?.full_name ?? ''}. Úsalo solo si se capturó por error.`"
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
</style>
