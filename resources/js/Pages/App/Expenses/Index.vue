<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import ExpenseFormDialog from '../../../Components/ExpenseFormDialog.vue';
import FinanceSectionTabs from '../../../Components/FinanceSectionTabs.vue';
import { endOfMonth, formatDay, previousMonthRange, startOfMonth, startOfWeek } from '../../../utils/dates';
import { formatMoney } from '../../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    today: { type: String, required: true },
    summary: { type: Object, required: true },
    expenses: { type: Array, required: true },
    pagination: { type: Object, required: true },
    categories: { type: Array, required: true },
    methods: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const category = ref(props.filters.category ?? null);
const method = ref(props.filters.method ?? null);
const search = ref(props.filters.search ?? '');
const loading = ref(false);

const shortcuts = computed(() => {
    const [previousFrom, previousTo] = previousMonthRange(props.today);

    return [
        { key: 'week', label: 'Esta semana', from: startOfWeek(props.today), to: props.today },
        { key: 'month', label: 'Este mes', from: startOfMonth(props.today), to: props.today },
        { key: 'previous', label: 'Mes anterior', from: previousFrom, to: previousTo },
    ];
});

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

    if (category.value !== null) {
        params.category = category.value;
    }

    if (method.value !== null) {
        params.method = method.value;
    }

    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }

    if (page > 1) {
        params.page = page;
    }

    router.get('/app/expenses', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['summary', 'expenses', 'pagination', 'filters'],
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
watch([category, method], () => visit());
onBeforeUnmount(() => clearTimeout(searchTimer));

const hasTableFilters = computed(() => category.value !== null || method.value !== null || search.value.trim() !== '');

function clearTableFilters() {
    search.value = '';
    category.value = null;
    method.value = null;
}

const topCategories = computed(() => props.summary.by_category.slice(0, 3));

const headers = [
    { title: 'Fecha', key: 'expense_date', sortable: false },
    { title: 'Descripción', key: 'description', sortable: false },
    { title: 'Categoría', key: 'category', sortable: false },
    { title: 'Forma de pago', key: 'method', sortable: false },
    { title: 'Referencia', key: 'reference', sortable: false },
    { title: 'Registró', key: 'user', sortable: false },
    { title: 'Monto', key: 'amount', sortable: false, align: 'end' },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

// The enum color "grey" is too light for white text, so it uses a darker grey.
function chipColor(color) {
    return color === 'grey' ? 'grey-darken-2' : color;
}

const formOpen = ref(false);
const editingExpense = ref(null);
const deleteOpen = ref(false);
const deletingExpense = ref(null);
const deleting = ref(false);

function openCreate() {
    editingExpense.value = null;
    formOpen.value = true;
}

function openEdit(expense) {
    editingExpense.value = expense;
    formOpen.value = true;
}

function askDelete(expense) {
    deletingExpense.value = expense;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/expenses/${deletingExpense.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Gastos operativos" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-4">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Caja y finanzas</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Registra lo que gasta el hotel para operar: luz, agua, insumos, reparaciones y más.
                </p>
            </div>
            <v-btn data-tour="btn-new-expense" color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Registrar gasto
            </v-btn>
        </div>

        <FinanceSectionTabs current="expenses" />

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
                        :max="endOfMonth(today)"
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
                        hide-details
                        @update:model-value="applyCustomRange"
                    />
                </v-col>
                <v-col cols="12" sm="6" md="3">
                    <v-select
                        v-model="category"
                        :items="categories"
                        item-title="label"
                        item-value="value"
                        label="Categoría"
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
            </v-row>
        </v-card>

        <!-- Summary of the period: always covers the whole range, whatever the filters of the table. -->
        <h2 class="text-title-large font-weight-bold mb-3">Resumen del periodo · {{ periodLabel }}</h2>
        <v-row>
            <v-col cols="12" lg="5">
                <v-card color="error" variant="flat" class="h-100 pa-3">
                    <v-card-text>
                        <div class="text-title-medium">Total de gastos</div>
                        <div class="text-display-small font-weight-bold my-1">{{ formatMoney(summary.total) }}</div>
                        <div class="text-body-large">
                            {{ summary.count }} {{ summary.count === 1 ? 'gasto registrado' : 'gastos registrados' }}
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" lg="7">
                <v-row dense class="h-100">
                    <v-col v-if="topCategories.length === 0" cols="12">
                        <v-card variant="flat" border class="h-100">
                            <v-card-text class="text-body-large text-medium-emphasis">
                                Aquí verás en qué categorías gastas más cuando registres gastos.
                            </v-card-text>
                        </v-card>
                    </v-col>
                    <v-col v-for="item in topCategories" :key="item.category" cols="12" sm="4">
                        <v-card variant="flat" border class="h-100">
                            <v-card-text>
                                <div class="d-flex align-center ga-2 mb-1">
                                    <v-avatar :color="chipColor(item.color)" size="36">
                                        <v-icon :icon="item.icon" color="white" />
                                    </v-avatar>
                                    <span class="text-title-medium font-weight-bold">{{ item.label }}</span>
                                </div>
                                <div class="text-title-large font-weight-bold">{{ formatMoney(item.amount) }}</div>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>
            </v-col>
        </v-row>

        <div class="d-flex flex-column flex-md-row align-md-center justify-space-between ga-3 mt-8 mb-3">
            <h2 class="text-title-large font-weight-bold">Gastos</h2>
            <div class="d-flex flex-column flex-sm-row ga-2 search-box">
                <v-text-field
                    v-model="search"
                    label="Buscar por descripción o referencia"
                    prepend-inner-icon="mdi-magnify"
                    clearable
                    hide-details
                    density="comfortable"
                    autocomplete="off"
                />
                <v-btn v-if="hasTableFilters" variant="text" color="primary" prepend-icon="mdi-filter-off-outline" @click="clearTableFilters">
                    Limpiar
                </v-btn>
            </div>
        </div>

        <v-card v-if="expenses.length === 0" variant="flat" border class="text-center pa-8">
            <v-icon icon="mdi-receipt-text-remove-outline" size="48" color="medium-emphasis" class="mb-3" />
            <h3 class="text-title-large font-weight-bold mb-2">
                {{ hasTableFilters ? 'No encontramos gastos' : 'No hay gastos en este periodo' }}
            </h3>
            <p class="text-body-large text-medium-emphasis mb-4">
                {{ hasTableFilters ? 'Prueba con otra búsqueda o quita los filtros.' : 'Registra el primero para que tu balance sea más real.' }}
            </p>
            <v-btn v-if="!hasTableFilters" color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate">
                Registrar gasto
            </v-btn>
        </v-card>

        <v-card v-else variant="flat" border>
            <v-data-table-server
                class="expenses-table"
                :headers="headers"
                :items="expenses"
                :items-length="pagination.total"
                :items-per-page="pagination.per_page"
                :loading="loading"
                item-value="id"
                mobile-breakpoint="lg"
                hide-default-footer
            >
                <template #item.expense_date="{ item }"><span class="text-no-wrap">{{ formatDay(item.expense_date) }}</span></template>
                <template #item.description="{ item }">
                    <span class="font-weight-bold">{{ item.description }}</span>
                </template>
                <template #item.category="{ item }">
                    <v-chip
                        :color="chipColor(item.category_color)"
                        :prepend-icon="item.category_icon"
                        variant="flat"
                        size="small"
                        class="category-chip font-weight-bold"
                    >
                        {{ item.category_label }}
                    </v-chip>
                </template>
                <template #item.method="{ item }">
                    <span class="d-inline-flex align-center ga-2">
                        <v-icon :icon="item.method_icon" :color="chipColor(item.method_color)" />
                        {{ item.method_label.replace(/ \(.*\)$/, '') }}
                    </span>
                </template>
                <template #item.reference="{ item }">{{ item.reference ?? '—' }}</template>
                <template #item.user="{ item }">{{ item.user?.name }}</template>
                <template #item.amount="{ item }">
                    <strong class="text-error text-no-wrap">{{ formatMoney(item.amount) }}</strong>
                </template>
                <template #item.actions="{ item }">
                    <div class="d-flex justify-end text-no-wrap">
                    <v-btn
                        icon="mdi-pencil-outline"
                        variant="text"
                        color="primary"
                        :aria-label="`Editar el gasto ${item.description}`"
                        @click="openEdit(item)"
                    />
                    <v-btn
                        icon="mdi-trash-can-outline"
                        variant="text"
                        color="error"
                        :aria-label="`Eliminar el gasto ${item.description}`"
                        @click="askDelete(item)"
                    />
                    </div>
                </template>
            </v-data-table-server>
            <v-divider />
            <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                <span class="text-body-large text-medium-emphasis">
                    Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                    {{ pagination.total === 1 ? 'gasto' : 'gastos' }}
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

        <ExpenseFormDialog v-model="formOpen" :expense="editingExpense" :categories="categories" :methods="methods" :today="today" />
        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este gasto?"
            :message="`Vas a eliminar «${deletingExpense?.description ?? ''}» por ${formatMoney(deletingExpense?.amount ?? 0)}. Dejará de restarse en tu balance. Esta acción no se puede deshacer.`"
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

/* Eight columns must fit next to the sidebar: tighter cells, and long category names wrap inside their chip. */
.expenses-table :deep(th),
.expenses-table :deep(td) {
    padding-inline: 8px !important;
}

.category-chip {
    height: auto !important;
    min-height: 24px;
    padding-block: 4px;
    max-width: 190px;
}

.category-chip :deep(.v-chip__content) {
    white-space: normal;
    line-height: 1.2;
}
</style>
