<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import FinanceSectionTabs from '../../../Components/FinanceSectionTabs.vue';
import OpenCashShiftDialog from '../../../Components/OpenCashShiftDialog.vue';
import CloseCashShiftDialog from '../../../Components/CloseCashShiftDialog.vue';
import { formatDateTime, formatMoney } from '../../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    openShift: { type: Object, default: null },
    closedShifts: { type: Array, required: true },
    pagination: { type: Object, required: true },
});

const openDialogOpen = ref(false);
const closeDialogOpen = ref(false);
const loading = ref(false);

const headers = [
    { title: 'Fecha/Hora', key: 'opened_at', sortable: false },
    { title: 'Abrió', key: 'opened_by', sortable: false },
    { title: 'Cerró', key: 'closed_by', sortable: false },
    { title: 'Fondo inicial', key: 'opening_cash', sortable: false, align: 'end' },
    { title: 'Esperado', key: 'expected_cash', sortable: false, align: 'end' },
    { title: 'Contado', key: 'counted_cash', sortable: false, align: 'end' },
    { title: 'Tarjeta', key: 'expected_card', sortable: false, align: 'end' },
    { title: 'Transferencia', key: 'expected_transfer', sortable: false, align: 'end' },
    { title: 'Diferencia', key: 'cash_difference', sortable: false, align: 'end' },
    { title: 'Notas', key: 'notes', sortable: false },
];

const hasOpenShift = computed(() => props.openShift !== null);

const differenceChipColor = computed(() => {
    if (!hasOpenShift.value) return null;
    const diff = props.openShift.expected_cash - props.openShift.opening_cash;
    return 'primary';
});

function goToPage(page) {
    router.get('/app/cash-shifts', { page }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['closedShifts', 'pagination'],
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
}

function onOpenSuccess() {
    openDialogOpen.value = false;
    // Reload the page
    router.visit(route('app.cash-shifts.index'));
}

function onCloseSuccess() {
    closeDialogOpen.value = false;
    // Reload the page
    router.visit(route('app.cash-shifts.index'));
}

const getDifferenceStatus = (diff) => {
    if (diff === 0) return 'success';
    if (diff < 0) return 'error';
    return 'warning';
};

const getDifferenceLabel = (diff) => {
    if (diff === 0) return 'Cuadrado';
    if (diff < 0) return 'Faltante';
    return 'Sobrante';
};
</script>

<template>
    <Head title="Corte de caja por turno" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold mb-1">Corte de caja por turno</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Abre turno con un fondo inicial y ciérralo registrando el efectivo contado.
            </p>
        </div>
        <FinanceSectionTabs current="cash-shifts" />

        <!-- Current shift card -->
        <v-card variant="flat" border class="mb-6">
            <v-card-text class="pa-6">
                <!-- No open shift -->
                <template v-if="!hasOpenShift">
                    <div class="d-flex flex-column align-center text-center ga-4 py-6">
                        <v-icon icon="mdi-cash-register" size="48" color="medium-emphasis" />
                        <div>
                            <h3 class="text-title-large font-weight-bold mb-2">No hay turno abierto</h3>
                            <p class="text-body-large text-medium-emphasis mb-4">
                                Abre un turno con el fondo inicial en efectivo para comenzar a registrar pagos.
                            </p>
                            <v-btn
                                data-tour="btn-open-shift"
                                color="primary"
                                size="large"
                                prepend-icon="mdi-play"
                                @click="openDialogOpen = true"
                            >
                                Abrir turno
                            </v-btn>
                        </div>
                    </div>
                </template>

                <!-- Open shift info -->
                <template v-else>
                    <div class="mb-6">
                        <h2 class="text-title-large font-weight-bold mb-4">Turno abierto</h2>
                        <v-row dense class="mb-4">
                            <v-col cols="12" sm="6" md="3">
                                <div class="text-body-small text-medium-emphasis">Abrió</div>
                                <div class="text-title-medium font-weight-bold">{{ openShift.opened_by }}</div>
                            </v-col>
                            <v-col cols="12" sm="6" md="3">
                                <div class="text-body-small text-medium-emphasis">A las</div>
                                <div class="text-title-medium font-weight-bold">{{ formatDateTime(openShift.opened_at) }}</div>
                            </v-col>
                            <v-col cols="12" sm="6" md="3">
                                <div class="text-body-small text-medium-emphasis">Fondo inicial</div>
                                <div class="text-title-medium font-weight-bold">{{ formatMoney(openShift.opening_cash) }}</div>
                            </v-col>
                        </v-row>
                    </div>

                    <v-divider class="my-6" />

                    <!-- Live summary cards -->
                    <div class="mb-6">
                        <h3 class="text-title-medium font-weight-bold mb-3">Resumen en vivo</h3>
                        <v-row>
                            <v-col cols="12" sm="6" md="4">
                                <v-card variant="flat" border class="h-100">
                                    <v-card-text>
                                        <div class="text-body-small text-medium-emphasis mb-2">Efectivo esperado en caja</div>
                                        <div class="text-headline-small font-weight-bold text-primary">
                                            {{ formatMoney(openShift.expected_cash) }}
                                        </div>
                                        <div class="text-body-small text-medium-emphasis mt-2">
                                            Inicial + movimientos del turno
                                        </div>
                                    </v-card-text>
                                </v-card>
                            </v-col>
                            <v-col cols="12" sm="6" md="4">
                                <v-card variant="flat" border class="h-100">
                                    <v-card-text>
                                        <div class="text-body-small text-medium-emphasis mb-2">Tarjeta</div>
                                        <div class="text-headline-small font-weight-bold text-info">
                                            {{ formatMoney(openShift.expected_card) }}
                                        </div>
                                    </v-card-text>
                                </v-card>
                            </v-col>
                            <v-col cols="12" sm="6" md="4">
                                <v-card variant="flat" border class="h-100">
                                    <v-card-text>
                                        <div class="text-body-small text-medium-emphasis mb-2">Transferencia</div>
                                        <div class="text-headline-small font-weight-bold text-warning">
                                            {{ formatMoney(openShift.expected_transfer) }}
                                        </div>
                                    </v-card-text>
                                </v-card>
                            </v-col>
                        </v-row>
                    </div>

                    <div class="d-flex justify-end ga-2 mt-6">
                        <v-btn
                            data-tour="btn-close-shift"
                            color="error"
                            variant="flat"
                            size="large"
                            prepend-icon="mdi-stop"
                            @click="closeDialogOpen = true"
                        >
                            Cerrar turno
                        </v-btn>
                    </div>
                </template>
            </v-card-text>
        </v-card>

        <!-- Closed shifts history -->
        <h2 class="text-title-large font-weight-bold mb-3">Historial de cortes</h2>

        <v-card v-if="closedShifts.length === 0" variant="flat" border class="text-center pa-8">
            <v-icon icon="mdi-history" size="48" color="medium-emphasis" class="mb-3" />
            <h3 class="text-title-large font-weight-bold mb-2">No hay cortes registrados</h3>
            <p class="text-body-large text-medium-emphasis">
                Los cortes de caja que cierres aparecerán aquí en orden cronológico inverso.
            </p>
        </v-card>

        <v-card v-else variant="flat" border>
            <v-data-table-server
                :headers="headers"
                :items="closedShifts"
                :items-length="pagination.total"
                :items-per-page="pagination.per_page"
                :loading="loading"
                item-value="id"
                mobile-breakpoint="lg"
                hide-default-footer
            >
                <template #item.opened_at="{ item }">
                    {{ formatDateTime(item.opened_at) }}
                </template>

                <template #item.opened_by="{ item }">
                    {{ item.opened_by }}
                </template>

                <template #item.closed_by="{ item }">
                    {{ item.closed_by ?? '—' }}
                </template>

                <template #item.opening_cash="{ item }">
                    <strong>{{ formatMoney(item.opening_cash) }}</strong>
                </template>

                <template #item.expected_cash="{ item }">
                    {{ formatMoney(item.expected_cash) }}
                </template>

                <template #item.counted_cash="{ item }">
                    <strong>{{ formatMoney(item.counted_cash) }}</strong>
                </template>

                <template #item.expected_card="{ item }">
                    {{ formatMoney(item.expected_card) }}
                </template>

                <template #item.expected_transfer="{ item }">
                    {{ formatMoney(item.expected_transfer) }}
                </template>

                <template #item.cash_difference="{ item }">
                    <v-chip
                        :color="getDifferenceStatus(item.cash_difference)"
                        variant="flat"
                        size="small"
                        class="font-weight-bold"
                    >
                        {{ getDifferenceLabel(item.cash_difference) }} {{ formatMoney(Math.abs(item.cash_difference)) }}
                    </v-chip>
                </template>

                <template #item.notes="{ item }">
                    {{ item.notes ? item.notes.substring(0, 50) + (item.notes.length > 50 ? '…' : '') : '—' }}
                </template>
            </v-data-table-server>

            <v-divider />
            <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                <span class="text-body-large text-medium-emphasis">
                    Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                    {{ pagination.total === 1 ? 'corte' : 'cortes' }}
                </span>
                <v-pagination
                    v-if="pagination.last_page > 1"
                    :model-value="pagination.current_page"
                    :length="pagination.last_page"
                    :total-visible="5"
                    density="comfortable"
                    color="primary"
                    @update:model-value="goToPage"
                />
            </div>
        </v-card>
    </div>

    <!-- Dialogs -->
    <OpenCashShiftDialog v-model="openDialogOpen" @success="onOpenSuccess" />
    <CloseCashShiftDialog v-model="closeDialogOpen" :open-shift="openShift" @success="onCloseSuccess" />
</template>
