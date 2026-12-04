<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import FinanceSectionTabs from '../../../Components/FinanceSectionTabs.vue';
import { addMonths, endOfMonth, formatDay, previousMonthRange, startOfMonth } from '../../../utils/dates';
import { formatMoney } from '../../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    today: { type: String, required: true },
    balance: { type: Object, required: true },
});

const dateFrom = ref(props.balance.date_from);
const dateTo = ref(props.balance.date_to);
const loading = ref(false);

const shortcuts = computed(() => {
    const [previousFrom, previousTo] = previousMonthRange(props.today);

    return [
        { key: 'month', label: 'Este mes', from: startOfMonth(props.today), to: props.today },
        { key: 'previous', label: 'Mes anterior', from: previousFrom, to: previousTo },
        { key: 'quarter', label: 'Últimos 3 meses', from: startOfMonth(addMonths(props.today, -2)), to: props.today },
    ];
});

const activeShortcut = computed(
    () => shortcuts.value.find((item) => item.from === dateFrom.value && item.to === dateTo.value)?.key ?? null,
);

const periodLabel = computed(() =>
    dateFrom.value === dateTo.value ? formatDay(dateFrom.value) : `${formatDay(dateFrom.value)} al ${formatDay(dateTo.value)}`,
);

function visit() {
    router.get('/app/balance', { date_from: dateFrom.value, date_to: dateTo.value }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['balance'],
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

const profit = computed(() => props.balance.net_profit);
const hasMovements = computed(
    () => props.balance.income.collected > 0
        || props.balance.income.refunded > 0
        || props.balance.events.collected > 0
        || props.balance.staff.total > 0
        || props.balance.expenses.total > 0,
);

// Events only show up for hotels that have spaces to rent (or that collected something for an event in the period).
const eventsKpi = computed(() => (props.balance.events.visible
    ? [{
        key: 'events',
        title: 'Ingresos por eventos',
        value: props.balance.events.collected,
        detail: props.balance.events.payments === 0
            ? 'Sin pagos de eventos en el periodo'
            : `${props.balance.events.payments} ${props.balance.events.payments === 1 ? 'pago recibido' : 'pagos recibidos'}`,
        icon: 'mdi-party-popper',
        color: 'secondary',
        variant: 'flat',
    }]
    : []));
const kpis = computed(() => [
    {
        key: 'income',
        title: 'Ingresos por reservas',
        value: props.balance.income.net,
        detail: `Cobrado ${formatMoney(props.balance.income.collected)} · Devuelto ${formatMoney(props.balance.income.refunded)}`,
        icon: 'mdi-cash-plus',
        color: 'success',
        variant: 'flat',
    },
    ...eventsKpi.value,
    {
        key: 'staff',
        title: 'Pagos de personal',
        value: props.balance.staff.total,
        detail: props.balance.staff.by_type.map((item) => `${item.label} ${formatMoney(item.amount)}`).join(' · ') || 'Sin pagos en el periodo',
        icon: 'mdi-account-cash-outline',
        color: 'warning',
        variant: 'flat',
    },
    {
        key: 'expenses',
        title: 'Gastos operativos',
        value: props.balance.expenses.total,
        detail: props.balance.expenses.by_category.length === 0
            ? 'Sin gastos en el periodo'
            : `${props.balance.expenses.by_category.length} ${props.balance.expenses.by_category.length === 1 ? 'categoría' : 'categorías'}`,
        icon: 'mdi-receipt-text-minus-outline',
        color: 'error',
        variant: 'tonal',
    },
    {
        key: 'profit',
        title: 'Utilidad estimada',
        value: profit.value,
        detail: profit.value >= 0 ? 'Ingresos menos personal y gastos' : 'Este periodo gastaste más de lo que entró',
        icon: profit.value >= 0 ? 'mdi-trending-up' : 'mdi-trending-down',
        color: profit.value >= 0 ? 'success' : 'error',
        variant: 'flat',
    },
]);

// Amounts inside the table go without the currency suffix (the title says MXN) so four columns fit.
function formatPesos(amount) {
    return formatMoney(amount).replace(/ MXN$/, '');
}

// The enum color "grey" is too light for white text, so it uses a darker grey.
function chipColor(color) {
    return color === 'grey' ? 'grey-darken-2' : color;
}
</script>

<template>
    <Head title="Balance" />

    <div>
        <div class="mb-4">
            <h1 class="text-headline-large font-weight-bold mb-1">Caja y finanzas</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Cuánto entró, cuánto salió y cuánto te quedó en el periodo.
            </p>
        </div>

        <FinanceSectionTabs current="balance" />

        <v-card variant="flat" border class="filter-card pa-4 mb-6">
            <v-progress-linear :active="loading" indeterminate color="primary" height="3" absolute location="bottom" />
            <div class="d-flex flex-wrap ga-2 mb-4" role="group" aria-label="Atajos de periodo">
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
            </v-row>
        </v-card>

        <h2 class="text-title-large font-weight-bold mb-3">Balance del periodo · {{ periodLabel }}</h2>

        <v-row>
            <v-col v-for="kpi in kpis" :key="kpi.key" cols="12" sm="6" lg="3">
                <v-card :color="kpi.color" :variant="kpi.variant" class="h-100 pa-2" :aria-label="kpi.title">
                    <v-card-text>
                        <div class="d-flex align-center ga-2 text-title-medium font-weight-bold">
                            <v-icon :icon="kpi.icon" />
                            {{ kpi.title }}
                        </div>
                        <div class="text-headline-medium font-weight-bold my-2">{{ formatMoney(kpi.value) }}</div>
                        <div class="text-body-medium">{{ kpi.detail }}</div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-alert v-if="!hasMovements" type="info" variant="tonal" icon="mdi-information-outline" class="mt-6">
            No hay movimientos en este periodo. Cuando cobres reservas, pagues al personal o registres gastos, aquí verás tu balance.
        </v-alert>

        <v-row class="mt-2">
            <v-col cols="12" md="6">
                <v-card variant="flat" border class="h-100">
                    <v-card-item>
                        <v-card-title class="text-title-large font-weight-bold">Gastos por categoría</v-card-title>
                    </v-card-item>
                    <v-card-text>
                        <p v-if="balance.expenses.by_category.length === 0" class="text-body-large text-medium-emphasis">
                            No registraste gastos operativos en este periodo.
                        </p>
                        <div v-for="item in balance.expenses.by_category" :key="item.category" class="mb-5">
                            <div class="d-flex align-center justify-space-between ga-3 mb-1">
                                <span class="d-inline-flex align-center ga-2 text-body-large font-weight-bold">
                                    <v-icon :icon="item.icon" :color="chipColor(item.color)" />
                                    {{ item.label }}
                                </span>
                                <span class="text-body-large font-weight-bold text-no-wrap">{{ formatMoney(item.amount) }}</span>
                            </div>
                            <v-progress-linear
                                :model-value="item.percent"
                                :color="chipColor(item.color)"
                                bg-color="surface-variant"
                                height="10"
                                rounded
                                :aria-label="`${item.label}: ${item.percent}% de los gastos`"
                            />
                            <div class="text-body-medium text-medium-emphasis mt-1">{{ item.percent }}% de tus gastos</div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" md="6">
                <v-card variant="flat" border class="h-100">
                    <v-card-item>
                        <v-card-title class="text-title-large font-weight-bold">Flujo por forma de pago</v-card-title>
                        <v-card-subtitle class="text-wrap">Montos en MXN. Entradas de reservas menos pagos de personal y gastos.</v-card-subtitle>
                    </v-card-item>
                    <v-card-text>
                        <v-table density="comfortable" class="flow-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="text-left">Forma de pago</th>
                                    <th scope="col" class="text-right">Entradas</th>
                                    <th scope="col" class="text-right">Salidas</th>
                                    <th scope="col" class="text-right">Neto</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in balance.cash_flow" :key="row.method">
                                    <th scope="row" class="text-left">
                                        <span class="d-inline-flex align-center ga-2">
                                            <v-icon :icon="row.icon" :color="chipColor(row.color)" />
                                            {{ row.label }}
                                        </span>
                                    </th>
                                    <td class="text-right text-success text-no-wrap">{{ formatPesos(row.inflow) }}</td>
                                    <td class="text-right text-error text-no-wrap">{{ formatPesos(row.outflow) }}</td>
                                    <td class="text-right font-weight-bold text-no-wrap" :class="row.net < 0 ? 'text-error' : ''">{{ formatPesos(row.net) }}</td>
                                </tr>
                            </tbody>
                        </v-table>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>

<style scoped>
.filter-card {
    position: relative;
    overflow: hidden;
}

.flow-table :deep(th),
.flow-table :deep(td) {
    padding-inline: 8px !important;
}
</style>
