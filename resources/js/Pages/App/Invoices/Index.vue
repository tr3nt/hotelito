<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import CfdiConverterPanel from '../../../Components/CfdiConverterPanel.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import InvoiceUploadDialog from '../../../Components/InvoiceUploadDialog.vue';
import { formatAmount, formatDate } from '../../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    tab: { type: String, required: true },
    filters: { type: Object, required: true },
    canManage: { type: Boolean, required: true },
    invoices: { type: Array, required: true },
    pagination: { type: Object, default: null },
    totals: { type: Object, default: null },
    hasLogo: { type: Boolean, required: true },
    palettes: { type: Array, required: true },
    defaultAccent: { type: String, required: true },
});

const tab = ref(props.tab);
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const search = ref(props.filters.search ?? '');
const loading = ref(false);

// Expense invoices (purchases, supplies) are only for who manages invoices.
const tabs = computed(() => [
    { value: 'income', title: 'Ingresos (expedidas)', icon: 'mdi-cash-plus' },
    ...(props.canManage ? [{ value: 'expense', title: 'Egresos (compras e insumos)', icon: 'mdi-cash-minus' }] : []),
    { value: 'converter', title: 'Convertidor rápido', icon: 'mdi-file-pdf-box' },
]);

const isIncome = computed(() => props.tab === 'income');
const copy = computed(() => (isIncome.value
    ? {
        counterparty: 'Cliente',
        searchLabel: 'Buscar por cliente, RFC, folio o UUID',
        upload: 'Subir XML de ingreso',
        empty: 'Aún no hay facturas de ingreso con estos filtros.',
        emptyHint: 'Sube el XML de una factura que tu hotel expidió.',
    }
    : {
        counterparty: 'Proveedor',
        searchLabel: 'Buscar por proveedor, RFC, folio o UUID',
        upload: 'Subir XML de egreso',
        empty: 'Aún no hay facturas de egreso con estos filtros.',
        emptyHint: 'Sube el XML de una compra, insumos o un gasto.',
    }));

const headers = computed(() => [
    { title: 'Fecha', key: 'issued_at', sortable: false },
    { title: 'Serie / Folio', key: 'reference', sortable: false },
    { title: copy.value.counterparty, key: 'counterparty', sortable: false },
    { title: 'UUID', key: 'uuid', sortable: false },
    isIncome.value
        ? { title: 'Reserva', key: 'reservation', sortable: false }
        : { title: 'Nota', key: 'notes', sortable: false },
    { title: 'Total', key: 'total', sortable: false, align: 'end' },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
]);

const hasFilters = computed(() => dateFrom.value !== '' || dateTo.value !== '' || search.value.trim() !== '');

/**
 * Visit the screen keeping the filters of the list. The URL is the source of truth for the tab, the dates and the search.
 */
function visit({ page = 1, tabName = tab.value } = {}) {
    const params = { tab: tabName };

    if (tabName !== 'converter') {
        if (dateFrom.value !== '') params.date_from = dateFrom.value;
        if (dateTo.value !== '') params.date_to = dateTo.value;
        if (search.value.trim() !== '') params.search = search.value.trim();
        if (page > 1) params.page = page;
    }

    router.get('/app/invoices', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
}

// Each list has its own filters, so changing tab starts from none.
watch(tab, (value) => {
    if (value === props.tab) {
        return;
    }

    dateFrom.value = '';
    dateTo.value = '';
    search.value = '';
    visit({ tabName: value });
});

let searchTimer = null;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit(), 300);
});
watch([dateFrom, dateTo], () => {
    // A date is only applied once it is complete.
    if ([dateFrom.value, dateTo.value].every((date) => date === '' || /^\d{4}-\d{2}-\d{2}$/.test(date))) {
        visit();
    }
});
onBeforeUnmount(() => clearTimeout(searchTimer));

function clearFilters() {
    search.value = '';
    dateFrom.value = '';
    dateTo.value = '';
}

// Uploading and deleting
const uploadOpen = ref(false);

function refresh() {
    router.reload({ preserveScroll: true });
}

const deleting = ref(null);
const deleteOpen = ref(false);
const deletingNow = ref(false);

function askDelete(invoice) {
    deleting.value = invoice;
    deleteOpen.value = true;
}

function confirmDelete() {
    router.delete(`/app/invoices/${deleting.value.id}`, {
        preserveScroll: true,
        onStart: () => {
            deletingNow.value = true;
        },
        onFinish: () => {
            deletingNow.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Facturas" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold mb-1">Facturas</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Guarda los XML de tus facturas de ingresos y egresos, descárgalos con su PDF y arma el PDF de cualquier factura al momento.
            </p>
        </div>

        <v-tabs v-model="tab" color="primary" class="mb-6" show-arrows>
            <v-tab v-for="item in tabs" :key="item.value" :value="item.value" :prepend-icon="item.icon" class="text-none">
                {{ item.title }}
            </v-tab>
        </v-tabs>

        <CfdiConverterPanel v-if="props.tab === 'converter'" :has-logo="hasLogo" :palettes="palettes" :default-accent="defaultAccent" />

        <template v-else>
            <div class="d-flex flex-column flex-md-row align-md-center justify-space-between ga-3 mb-4">
                <v-card variant="flat" border class="pa-4 flex-grow-1" data-testid="invoice-filters">
                    <v-row dense align="center">
                        <v-col cols="12" sm="6" md="2">
                            <v-text-field v-model="dateFrom" label="Desde" type="date" hide-details />
                        </v-col>
                        <v-col cols="12" sm="6" md="2">
                            <v-text-field v-model="dateTo" label="Hasta" type="date" hide-details />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="search"
                                :label="copy.searchLabel"
                                prepend-inner-icon="mdi-magnify"
                                clearable
                                hide-details
                                autocomplete="off"
                            />
                        </v-col>
                        <v-col v-if="hasFilters" cols="12" md="2">
                            <v-btn variant="text" color="primary" block prepend-icon="mdi-filter-off-outline" @click="clearFilters">Limpiar</v-btn>
                        </v-col>
                    </v-row>
                </v-card>
                <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-plus" data-tour="btn-upload-invoice" @click="uploadOpen = true">
                    {{ copy.upload }}
                </v-btn>
            </div>

            <div v-if="totals" class="d-flex flex-wrap align-center ga-2 mb-4" data-testid="invoice-totals">
                <v-chip color="primary" variant="tonal" size="large" prepend-icon="mdi-file-document-multiple-outline" class="font-weight-bold">
                    {{ totals.count }} {{ totals.count === 1 ? 'factura' : 'facturas' }}
                </v-chip>
                <template v-if="totals.count > 0">
                    <v-chip
                        v-for="row in totals.by_currency"
                        :key="row.currency"
                        color="secondary"
                        variant="tonal"
                        size="large"
                        prepend-icon="mdi-cash-multiple"
                        class="font-weight-bold"
                    >
                        {{ formatAmount(row.total, row.currency) }}
                        <span v-if="totals.mixed_currencies" class="ml-1 font-weight-regular">({{ row.count }})</span>
                    </v-chip>
                </template>
            </div>

            <v-card v-if="invoices.length === 0" variant="flat" border class="text-center pa-8">
                <v-icon icon="mdi-file-search-outline" size="48" color="medium-emphasis" class="mb-3" />
                <h2 class="text-title-large font-weight-bold mb-2">{{ copy.empty }}</h2>
                <p class="text-body-large text-medium-emphasis mb-4">{{ hasFilters ? 'Prueba con otras fechas o quita los filtros.' : copy.emptyHint }}</p>
                <v-btn v-if="hasFilters" variant="tonal" color="primary" @click="clearFilters">Limpiar filtros</v-btn>
            </v-card>

            <v-card v-else variant="flat" border :class="{ 'is-loading': loading }">
                <v-data-table-server
                    :headers="headers"
                    :items="invoices"
                    :items-length="pagination.total"
                    :items-per-page="pagination.per_page"
                    :loading="loading"
                    item-value="id"
                    mobile-breakpoint="lg"
                    hide-default-footer
                >
                    <template #item.issued_at="{ item }">{{ formatDate(item.issued_at) }}</template>
                    <template #item.reference="{ item }">
                        <strong>{{ item.reference ?? '—' }}</strong>
                    </template>
                    <template #item.counterparty="{ item }">
                        <div class="py-2">
                            <div class="text-body-large font-weight-bold text-wrap">{{ item.counterparty_name ?? '—' }}</div>
                            <div class="text-body-medium text-medium-emphasis">{{ item.counterparty_rfc }}</div>
                        </div>
                    </template>
                    <template #item.uuid="{ item }">
                        <span class="uuid" :title="item.uuid">{{ item.uuid_short ?? '—' }}…</span>
                    </template>
                    <template #item.reservation="{ item }">
                        <v-chip v-if="item.reservation_code" color="secondary" variant="tonal" size="small" prepend-icon="mdi-calendar-check-outline">
                            {{ item.reservation_code }}
                        </v-chip>
                        <span v-else class="text-medium-emphasis">—</span>
                    </template>
                    <template #item.notes="{ item }">
                        <span class="text-wrap">{{ item.notes ?? '—' }}</span>
                    </template>
                    <template #item.total="{ item }">
                        <strong>{{ formatAmount(item.total, item.currency) }}</strong>
                    </template>
                    <template #item.actions="{ item }">
                        <div class="d-flex justify-end align-center flex-wrap ga-1 py-1">
                            <v-btn
                                icon="mdi-file-code-outline"
                                variant="text"
                                color="secondary"
                                :href="`/app/invoices/${item.id}/xml`"
                                :aria-label="`Descargar el XML de la factura ${item.reference}`"
                                title="Descargar XML"
                            />
                            <v-btn
                                icon="mdi-file-pdf-box"
                                variant="text"
                                color="primary"
                                :href="`/app/invoices/${item.id}/pdf`"
                                target="_blank"
                                rel="noopener noreferrer"
                                :aria-label="`Ver el PDF de la factura ${item.reference} en una pestaña nueva`"
                                title="Ver PDF"
                            />
                            <v-btn
                                v-if="canManage"
                                icon="mdi-delete-outline"
                                variant="text"
                                color="error"
                                :aria-label="`Eliminar la factura ${item.reference}`"
                                title="Eliminar"
                                @click="askDelete(item)"
                            />
                        </div>
                    </template>
                </v-data-table-server>
                <v-divider />
                <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                    <span class="text-body-large text-medium-emphasis">
                        Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                        {{ pagination.total === 1 ? 'factura' : 'facturas' }}
                    </span>
                    <v-pagination
                        v-if="pagination.last_page > 1"
                        :model-value="pagination.current_page"
                        :length="pagination.last_page"
                        :total-visible="5"
                        density="comfortable"
                        color="primary"
                        @update:model-value="visit({ page: $event })"
                    />
                </div>
            </v-card>

            <InvoiceUploadDialog v-model="uploadOpen" :type="props.tab" @saved="refresh" />
            <ConfirmDialog
                v-model="deleteOpen"
                title="¿Eliminar esta factura?"
                :message="deleting ? `Quitaremos la factura ${deleting.reference} de tu hotel. Si estaba vinculada a una reserva, la reserva vuelve a estar pendiente por facturar. El archivo XML no se puede recuperar.` : ''"
                confirm-text="Sí, eliminar"
                cancel-text="Cancelar"
                :loading="deletingNow"
                @confirm="confirmDelete"
            />
        </template>
    </div>
</template>

<style scoped>
.uuid {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}

.is-loading {
    opacity: 0.6;
    transition: opacity 0.15s;
}
</style>
