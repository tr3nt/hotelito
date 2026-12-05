<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import SupplyFormDialog from '../../../Components/SupplyFormDialog.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import { useNotificationStore } from '../../../Stores/notification';
import { formatDateTime, formatMoney } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const props = defineProps({
    rooms: { type: Array, required: true },
    counters: { type: Object, required: true },
    supplies: { type: Array, required: true },
    supplyAlerts: { type: Object, required: true },
    supplyCategories: { type: Array, required: true },
    supplyStatuses: { type: Array, required: true },
    minibarProducts: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const notifications = useNotificationStore();
const can = usePermissions();
const page = usePage();

// Summary cards double as filters. `null` shows every room.
const filter = ref(null);
const refreshing = ref(false);
const busyRoomId = ref(null);

const summary = computed(() => [
    { key: 'cleaning', label: 'Por limpiar', count: props.counters.to_clean, color: 'warning', icon: 'mdi-broom' },
    { key: 'maintenance', label: 'Mantenimiento', count: props.counters.maintenance, color: 'error', icon: 'mdi-wrench-outline' },
    { key: 'available', label: 'Listas', count: props.counters.ready, color: 'success', icon: 'mdi-check-circle-outline' },
]);

const statusInfo = {
    cleaning: { label: 'En limpieza', color: 'warning', icon: 'mdi-broom' },
    maintenance: { label: 'Mantenimiento', color: 'error', icon: 'mdi-wrench-outline' },
    available: { label: 'Limpia / Lista', color: 'success', icon: 'mdi-check-circle-outline' },
};

const visibleRooms = computed(() =>
    filter.value === null ? props.rooms : props.rooms.filter((room) => room.status === filter.value),
);

function toggleFilter(key) {
    filter.value = filter.value === key ? null : key;
}

function refresh() {
    router.reload({
        only: ['rooms', 'counters', 'supplies', 'supplyAlerts', 'minibarProducts'],
        onStart: () => {
            refreshing.value = true;
        },
        onFinish: () => {
            refreshing.value = false;
        },
    });
}

function updateRoom(room, data, options = {}) {
    busyRoomId.value = room.id;

    router.patch(`/app/housekeeping/rooms/${room.id}`, data, {
        preserveScroll: true,
        preserveState: true,
        only: ['rooms', 'counters', 'flash'],
        onError: (errors) => {
            if (options.onError) {
                options.onError(errors);
                return;
            }

            notifications.error(Object.values(errors)[0] ?? 'No pudimos actualizar la habitación. Inténtalo de nuevo.');
        },
        onSuccess: () => options.onSuccess?.(),
        onFinish: () => {
            busyRoomId.value = null;
        },
    });
}

function markAvailable(room) {
    updateRoom(room, { status: 'available' });
}

// Fault report dialog
const faultOpen = ref(false);
const faultRoom = ref(null);
const faultForm = useForm({ status: 'maintenance', notes: '' });

function openFault(room) {
    faultRoom.value = room;
    faultForm.reset();
    faultForm.clearErrors();
    faultOpen.value = true;
}

function submitFault() {
    if (faultForm.notes.trim() === '') {
        faultForm.setError('notes', 'Cuéntanos qué falló para que mantenimiento pueda revisarlo.');
        return;
    }

    updateRoom(faultRoom.value, { status: 'maintenance', notes: faultForm.notes.trim() }, {
        onSuccess: () => {
            faultOpen.value = false;
        },
        onError: (errors) => {
            faultForm.setError(errors);
        },
    });
}

// Tabs: rooms and supplies. The URL keeps the tab, so the alert emails and the dashboard can open the supplies one.
const tab = ref(props.filters.tab ?? 'rooms');

function changeTab(newTab) {
    tab.value = newTab;
    router.get('/app/housekeeping', newTab === 'supplies' ? { tab: 'supplies' } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['filters'],
    });
}

const alertCount = computed(() => props.supplyAlerts.low + props.supplyAlerts.out_of_stock);

// Minibar: housekeeping picks a product and a quantity. Prices and guest data never reach this page.
const minibarOpen = ref(false);
const minibarRoom = ref(null);
const minibarProductId = ref(null);
const minibarQuantity = ref(1);
const minibarBusy = ref(false);

function openMinibar(room) {
    minibarRoom.value = room;
    minibarProductId.value = null;
    minibarQuantity.value = 1;
    minibarOpen.value = true;
}

function submitMinibar() {
    if (minibarProductId.value === null) {
        notifications.error('Elige el producto que se consumió.');
        return;
    }

    minibarBusy.value = true;

    router.post(
        `/app/housekeeping/rooms/${minibarRoom.value.id}/minibar`,
        { supply_id: minibarProductId.value, quantity: minibarQuantity.value },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['rooms', 'counters', 'flash'],
            onSuccess: () => {
                minibarOpen.value = false;
            },
            onError: (errors) => notifications.error(Object.values(errors)[0] ?? 'No pudimos registrar el consumo. Inténtalo de nuevo.'),
            onFinish: () => {
                minibarBusy.value = false;
            },
        },
    );
}

// Supplies: quick filters, traffic light and the shopping list.
const supplyFilter = ref('all');
const categoryFilter = ref(null);
const busySupplyId = ref(null);

const supplyChips = computed(() => [
    { key: 'all', label: 'Todos', count: props.supplies.filter((supply) => supply.is_active).length, color: 'secondary' },
    { key: 'out_of_stock', label: 'Agotados', count: props.supplyAlerts.out_of_stock, color: 'error' },
    { key: 'low', label: 'Por terminarse', count: props.supplyAlerts.low, color: 'warning' },
    {
        key: 'sufficient',
        label: 'Suficientes',
        count: props.supplies.filter((supply) => supply.is_active && supply.status === 'sufficient').length,
        color: 'success',
    },
]);

const visibleSupplies = computed(() =>
    props.supplies.filter(
        (supply) =>
            (supplyFilter.value === 'all' || supply.status === supplyFilter.value) &&
            (categoryFilter.value === null || supply.category === categoryFilter.value),
    ),
);

function updateSupply(supply, status, notes = '', options = {}) {
    busySupplyId.value = supply.id;

    router.patch(
        `/app/supplies/${supply.id}/status`,
        { status, notes },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['supplies', 'supplyAlerts', 'flash'],
            onSuccess: () => options.onSuccess?.(),
            onError: (errors) => notifications.error(Object.values(errors)[0] ?? 'No pudimos actualizar el insumo. Inténtalo de nuevo.'),
            onFinish: () => {
                busySupplyId.value = null;
            },
        },
    );
}

// Marking something as low or out of stock offers a short note, such as how many are left.
const noteOpen = ref(false);
const noteSupply = ref(null);
const noteStatus = ref(null);
const noteText = ref('');

function chooseStatus(supply, status) {
    if (supply.status === status) {
        return;
    }

    if (status === 'sufficient') {
        updateSupply(supply, status);
        return;
    }

    noteSupply.value = supply;
    noteStatus.value = status;
    noteText.value = '';
    noteOpen.value = true;
}

function submitNote() {
    updateSupply(noteSupply.value, noteStatus.value, noteText.value.trim(), {
        onSuccess: () => {
            noteOpen.value = false;
        },
    });
}

const noteStatusInfo = computed(() => props.supplyStatuses.find((status) => status.value === noteStatus.value));

// Shopping list for WhatsApp: everything out of stock or running low.
const shoppingListUrl = computed(() => {
    const toBuy = props.supplies.filter((supply) => supply.is_active && supply.status !== 'sufficient');

    if (toBuy.length === 0) {
        return null;
    }

    const section = (title, status) => {
        const items = toBuy.filter((supply) => supply.status === status);

        return items.length === 0
            ? []
            : [
                title,
                ...items.map((supply) => {
                    let line = `• ${supply.name}`;
                    if (supply.purchase_quantity) {
                        line += ` (${supply.purchase_quantity})`;
                    } else if (supply.notes) {
                        line += ` (${supply.notes})`;
                    }
                    return line;
                }),
                '',
            ];
    };

    const message = [
        `Lista de compras de ${page.props.auth.hotel.name}`,
        '',
        ...section('*Agotados:*', 'out_of_stock'),
        ...section('*Por terminarse:*', 'low'),
    ]
        .join('\n')
        .trim();

    return `https://wa.me/?text=${encodeURIComponent(message)}`;
});

// Catalog (who manages supplies).
const supplyFormOpen = ref(false);
const editingSupply = ref(null);

function openCreateSupply() {
    editingSupply.value = null;
    supplyFormOpen.value = true;
}

function openEditSupply(supply) {
    editingSupply.value = supply;
    supplyFormOpen.value = true;
}

const deleteOpen = ref(false);
const deletingSupply = ref(null);
const deleting = ref(false);

function askDeleteSupply(supply) {
    deletingSupply.value = supply;
    deleteOpen.value = true;
}

function confirmDeleteSupply() {
    deleting.value = true;

    router.delete(`/app/supplies/${deletingSupply.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Limpieza" />

    <div>
        <div class="d-flex flex-wrap align-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold">Limpieza e insumos</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Toca una habitación cuando esté lista. Recepción verá el cambio al instante.
                </p>
            </div>
            <v-btn
                variant="outlined"
                color="secondary"
                size="large"
                prepend-icon="mdi-refresh"
                :loading="refreshing"
                @click="refresh"
            >
                Actualizar lista
            </v-btn>
        </div>

        <v-tabs
            :model-value="tab"
            color="primary"
            align-tabs="start"
            class="mb-6 border-b"
            aria-label="Secciones del tablero"
            @update:model-value="changeTab"
        >
            <v-tab value="rooms" prepend-icon="mdi-broom" class="text-title-medium">Habitaciones</v-tab>
            <v-tab value="supplies" prepend-icon="mdi-package-variant-closed" class="text-title-medium">
                Insumos
                <v-badge
                    v-if="alertCount > 0"
                    :content="alertCount"
                    :color="supplyAlerts.out_of_stock > 0 ? 'error' : 'warning'"
                    inline
                    class="ml-2"
                    :aria-label="`${alertCount} insumos por revisar`"
                />
            </v-tab>
        </v-tabs>

        <div v-show="tab === 'rooms'">
        <!-- Summary cards that also filter the list -->
        <v-row class="mb-4">
            <v-col v-for="item in summary" :key="item.key" cols="12" sm="4">
                <v-card
                    :color="filter === item.key ? item.color : undefined"
                    :variant="filter === item.key ? 'flat' : 'outlined'"
                    :border="filter === item.key ? false : `${item.color} md`"
                    class="summary-card"
                    role="button"
                    tabindex="0"
                    :aria-pressed="filter === item.key"
                    :aria-label="`${item.label}: ${item.count}. ${filter === item.key ? 'Quitar filtro' : 'Filtrar la lista'}`"
                    @click="toggleFilter(item.key)"
                    @keydown.enter.prevent="toggleFilter(item.key)"
                    @keydown.space.prevent="toggleFilter(item.key)"
                >
                    <v-card-text class="d-flex align-center ga-3 pa-4">
                        <v-icon :icon="item.icon" size="36" class="flex-shrink-0" :color="filter === item.key ? undefined : item.color" />
                        <div class="min-width-0">
                            <div class="text-display-small font-weight-bold" :class="filter === item.key ? '' : `text-${item.color}`">
                                {{ item.count }}
                            </div>
                            <div class="text-title-medium font-weight-bold">{{ item.label }}</div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <p v-if="filter !== null" class="text-body-large mb-4">
            Mostrando solo: <strong>{{ statusInfo[filter].label }}</strong>.
            <a href="#" class="text-secondary font-weight-bold" @click.prevent="filter = null">Ver todas</a>
        </p>

        <!-- Empty state -->
        <v-card v-if="visibleRooms.length === 0" variant="flat" border class="pa-8 text-center">
            <v-icon icon="mdi-check-all" size="56" color="success" class="mb-3" />
            <h2 class="text-headline-small font-weight-bold mb-2">
                {{ rooms.length === 0 ? 'Todavía no hay habitaciones' : 'No hay habitaciones en esta lista' }}
            </h2>
            <p class="text-body-large text-medium-emphasis">
                {{ rooms.length === 0
                    ? 'Cuando el hotel dé de alta sus habitaciones, aparecerán aquí.'
                    : 'Todo está al día. Toca «Actualizar lista» si recepción acaba de hacer un check-out.' }}
            </p>
        </v-card>

        <!-- Rooms -->
        <v-row v-else>
            <v-col v-for="room in visibleRooms" :key="room.id" cols="12" sm="6" xl="4">
                <v-card
                    class="room-card h-100 d-flex flex-column"
                    :aria-label="`Habitación ${room.name}, ${statusInfo[room.status].label}`"
                >
                    <v-card-text class="pa-5 pb-3">
                        <div class="d-flex align-start justify-space-between ga-3">
                            <div class="min-width-0">
                                <div class="text-display-small font-weight-bold">{{ room.name }}</div>
                                <div class="text-title-medium text-medium-emphasis">
                                    <span v-if="room.floor">{{ room.floor }}</span>
                                    <span v-if="room.floor && room.room_type_name"> · </span>
                                    <span v-if="room.room_type_name">{{ room.room_type_name }}</span>
                                </div>
                            </div>
                            <v-chip
                                :color="statusInfo[room.status].color"
                                :prepend-icon="statusInfo[room.status].icon"
                                variant="flat"
                                size="large"
                                class="font-weight-bold flex-shrink-0"
                            >
                                {{ statusInfo[room.status].label }}
                            </v-chip>
                        </div>

                        <!-- Occupied: a guest is staying here (stay cleaning). Vacant: turnover. -->
                        <v-chip
                            v-if="room.is_occupied"
                            color="primary"
                            variant="flat"
                            size="large"
                            prepend-icon="mdi-bed"
                            class="font-weight-bold mt-4 mr-2"
                        >
                            Ocupada · aseo de estancia
                        </v-chip>
                        <v-chip
                            v-else
                            color="secondary"
                            variant="outlined"
                            size="large"
                            prepend-icon="mdi-door-open"
                            class="font-weight-bold mt-4 mr-2"
                        >
                            Libre
                        </v-chip>

                        <v-chip
                            v-if="room.has_arrival_today && room.status === 'cleaning'"
                            color="error"
                            variant="flat"
                            size="large"
                            prepend-icon="mdi-alert-decagram"
                            class="font-weight-bold mt-4"
                        >
                            Prioridad: llega hoy
                        </v-chip>

                        <v-alert
                            v-if="room.notes"
                            :type="room.status === 'maintenance' ? 'warning' : 'info'"
                            variant="tonal"
                            density="comfortable"
                            class="mt-4 text-body-large"
                            :icon="room.status === 'maintenance' ? 'mdi-wrench-outline' : 'mdi-note-text-outline'"
                        >
                            <strong v-if="room.status === 'maintenance'">Falla reportada: </strong>{{ room.notes }}
                        </v-alert>
                    </v-card-text>

                    <v-spacer />

                    <div v-if="room.is_occupied && minibarProducts.length > 0" class="px-5 pb-3">
                        <v-btn
                            block
                            size="x-large"
                            variant="tonal"
                            color="accent"
                            prepend-icon="mdi-fridge-outline"
                            :disabled="busyRoomId !== null"
                            @click="openMinibar(room)"
                        >
                            Frigobar
                        </v-btn>
                    </div>

                    <v-card-actions v-if="room.status !== 'available'" class="flex-column align-stretch ga-3 pa-5 pt-2">
                        <v-btn
                            v-if="room.status === 'cleaning'"
                            color="success"
                            variant="flat"
                            size="x-large"
                            block
                            prepend-icon="mdi-check-bold"
                            :loading="busyRoomId === room.id"
                            :disabled="busyRoomId !== null && busyRoomId !== room.id"
                            @click="markAvailable(room)"
                        >
                            Marcar como limpia
                        </v-btn>
                        <v-btn
                            v-if="room.status === 'cleaning'"
                            color="error"
                            variant="outlined"
                            size="large"
                            block
                            prepend-icon="mdi-wrench-outline"
                            :disabled="busyRoomId !== null"
                            @click="openFault(room)"
                        >
                            Reportar falla
                        </v-btn>

                        <v-btn
                            v-if="room.status === 'maintenance'"
                            color="success"
                            variant="flat"
                            size="x-large"
                            block
                            prepend-icon="mdi-check-bold"
                            :loading="busyRoomId === room.id"
                            :disabled="busyRoomId !== null && busyRoomId !== room.id"
                            @click="markAvailable(room)"
                        >
                            Marcar como lista
                        </v-btn>
                    </v-card-actions>

                    <v-card-text v-else class="px-5 pt-0 pb-5 text-body-large text-medium-emphasis">
                        <v-icon icon="mdi-check-circle-outline" color="success" size="20" />
                        {{ room.is_occupied ? 'Limpia. Hay un huésped hospedado.' : 'Lista para recibir huéspedes.' }}
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        </div>

        <!-- Supplies -->
        <div v-show="tab === 'supplies'">
            <div class="d-flex flex-wrap align-center ga-2 mb-4" role="group" aria-label="Filtrar insumos por estado">
                <v-chip
                    v-for="chip in supplyChips"
                    :key="chip.key"
                    :color="chip.color"
                    :variant="supplyFilter === chip.key ? 'flat' : 'outlined'"
                    size="x-large"
                    class="font-weight-bold"
                    role="button"
                    :aria-pressed="supplyFilter === chip.key"
                    @click="supplyFilter = chip.key"
                >
                    {{ chip.label }} · {{ chip.count }}
                </v-chip>
            </div>

            <div class="d-flex flex-column flex-md-row align-md-center justify-space-between ga-3 mb-6">
                <v-select
                    v-model="categoryFilter"
                    :items="supplyCategories"
                    item-title="label"
                    item-value="value"
                    label="Categoría"
                    clearable
                    hide-details
                    class="category-filter"
                >
                    <template #item="{ props: itemProps, item }">
                        <v-list-item v-bind="itemProps" :prepend-icon="item.icon" />
                    </template>
                </v-select>

                <div v-if="can.manage_supplies" class="d-flex flex-wrap ga-2">
                    <v-btn
                        color="success"
                        variant="tonal"
                        size="large"
                        prepend-icon="mdi-whatsapp"
                        :href="shoppingListUrl ?? undefined"
                        target="_blank"
                        rel="noopener noreferrer"
                        :disabled="shoppingListUrl === null"
                    >
                        Enviar lista de compras por WhatsApp
                    </v-btn>
                    <v-btn
                        data-tour="btn-new-supply"
                        color="primary"
                        variant="flat"
                        size="large"
                        prepend-icon="mdi-plus"
                        @click="openCreateSupply"
                    >
                        Nuevo insumo
                    </v-btn>
                </div>
            </div>

            <v-card v-if="visibleSupplies.length === 0" variant="flat" border class="pa-8 text-center">
                <v-icon icon="mdi-package-variant-closed-check" size="56" color="success" class="mb-3" />
                <h2 class="text-headline-small font-weight-bold mb-2">
                    {{ supplies.length === 0 ? 'Todavía no hay insumos' : 'No hay insumos en esta lista' }}
                </h2>
                <p class="text-body-large text-medium-emphasis">
                    {{ supplies.length === 0
                        ? (can.manage_supplies ? 'Agrega el primero con el botón «Nuevo insumo».' : 'Cuando el encargado dé de alta los insumos, aparecerán aquí.')
                        : 'Prueba con otro filtro.' }}
                </p>
            </v-card>

            <v-row v-else>
                <v-col v-for="(supply, index) in visibleSupplies" :key="supply.id" cols="12" md="6" xl="4">
                    <v-card
                        class="supply-card h-100 d-flex flex-column"
                        :class="{ 'supply-card--inactive': !supply.is_active }"
                    >
                        <v-card-text class="pa-5 pb-3">
                            <div class="d-flex align-start justify-space-between ga-3">
                                <div class="d-flex align-center ga-3 min-width-0">
                                    <v-avatar :color="supply.category_color" variant="tonal" size="48">
                                        <v-icon :icon="supply.category_icon" size="28" />
                                    </v-avatar>
                                    <div class="min-width-0">
                                        <div class="text-title-large font-weight-bold text-wrap">{{ supply.name }}</div>
                                        <div class="text-body-medium text-medium-emphasis text-wrap">{{ supply.category_label }}</div>
                                    </div>
                                </div>
                                <v-chip :color="supply.status_color" variant="flat" size="large" class="font-weight-bold flex-shrink-0">
                                    {{ supply.status_label }}
                                </v-chip>
                            </div>

                            <div class="d-flex flex-wrap ga-2 mt-3">
                                <v-chip v-if="!supply.is_active" size="small" color="grey" variant="outlined">Inactivo</v-chip>
                                <v-chip
                                    v-if="can.manage_supplies && supply.sale_price"
                                    size="small"
                                    color="warning"
                                    variant="tonal"
                                    prepend-icon="mdi-fridge-outline"
                                >
                                    Se vende a {{ formatMoney(supply.sale_price) }}
                                </v-chip>
                            </div>

                            <v-alert
                                v-if="supply.notes"
                                variant="tonal"
                                density="comfortable"
                                class="mt-3 text-body-large"
                                icon="mdi-note-text-outline"
                                :type="supply.status === 'sufficient' ? 'info' : supply.status === 'low' ? 'warning' : 'error'"
                            >
                                {{ supply.notes }}
                            </v-alert>

                            <!-- Purchase quantity highlighted when low or out of stock -->
                            <v-alert
                                v-if="supply.purchase_quantity && (supply.status === 'low' || supply.status === 'out_of_stock')"
                                variant="tonal"
                                density="comfortable"
                                class="mt-3 text-body-large font-weight-bold"
                                icon="mdi-shopping-outline"
                                :type="supply.status === 'low' ? 'warning' : 'error'"
                            >
                                A comprar: {{ supply.purchase_quantity }}
                            </v-alert>

                            <!-- Purchase quantity as subtitle when sufficient -->
                            <p v-else-if="supply.purchase_quantity" class="text-body-medium text-medium-emphasis mt-3">
                                📦 A comprar: {{ supply.purchase_quantity }}
                            </p>

                            <p class="text-body-medium text-medium-emphasis mt-3">
                                <template v-if="supply.updated_by">
                                    Actualizó {{ supply.updated_by }} · {{ formatDateTime(supply.status_updated_at) }}
                                </template>
                                <template v-else>Nadie lo ha reportado todavía.</template>
                            </p>
                        </v-card-text>

                        <v-spacer />

                        <v-card-actions class="flex-column align-stretch ga-3 pa-5 pt-2">
                            <div
                                class="status-buttons"
                                role="group"
                                :aria-label="`Estado de ${supply.name}`"
                                :data-tour="index === 0 ? 'supplies-list' : undefined"
                            >
                                <v-btn
                                    v-for="status in supplyStatuses"
                                    :key="status.value"
                                    :color="supply.status === status.value ? status.color : undefined"
                                    :variant="supply.status === status.value ? 'flat' : 'tonal'"
                                    stacked
                                    class="status-button"
                                    :prepend-icon="status.icon"
                                    :aria-pressed="supply.status === status.value"
                                    :disabled="busySupplyId !== null && busySupplyId !== supply.id"
                                    @click="chooseStatus(supply, status.value)"
                                >
                                    {{ status.label }}
                                </v-btn>
                            </div>

                            <div v-if="can.manage_supplies" class="d-flex justify-end ga-1">
                                <v-btn size="small" variant="text" color="primary" prepend-icon="mdi-pencil-outline" @click="openEditSupply(supply)">
                                    Editar
                                </v-btn>
                                <v-btn size="small" variant="text" color="error" prepend-icon="mdi-trash-can-outline" @click="askDeleteSupply(supply)">
                                    Eliminar
                                </v-btn>
                            </div>
                        </v-card-actions>
                    </v-card>
                </v-col>
            </v-row>
        </div>

        <!-- Note when reporting a shortage -->
        <v-dialog v-model="noteOpen" max-width="520" :persistent="busySupplyId !== null">
            <v-card>
                <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2 text-wrap">
                    {{ noteSupply?.name }}: {{ noteStatusInfo?.label?.toLowerCase() }}
                </v-card-title>
                <v-card-text class="px-6">
                    <p class="text-body-large text-medium-emphasis mb-4">
                        ¿Quieres dejar una nota? Por ejemplo, cuántos quedan. Es opcional.
                    </p>
                    <v-text-field
                        v-model="noteText"
                        label="Nota (opcional)"
                        placeholder="Quedan 2 paquetes en bodega"
                        counter="255"
                        maxlength="255"
                        autofocus
                        @keydown.enter.prevent="submitNote"
                    />
                </v-card-text>
                <v-card-actions class="pa-6 pt-0 ga-2">
                    <v-spacer />
                    <v-btn size="large" variant="text" @click="noteOpen = false">Cancelar</v-btn>
                    <v-btn
                        size="large"
                        :color="noteStatusInfo?.color"
                        variant="flat"
                        :prepend-icon="noteStatusInfo?.icon"
                        :loading="busySupplyId !== null && noteOpen"
                        @click="submitNote"
                    >
                        Reportar
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Minibar consumption -->
        <v-dialog v-model="minibarOpen" max-width="560" :persistent="minibarBusy">
            <v-card>
                <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                    Frigobar de la habitación {{ minibarRoom?.name }}
                </v-card-title>
                <v-card-text class="px-6">
                    <p class="text-body-large text-medium-emphasis mb-4">Toca lo que se consumió y cuántas piezas fueron.</p>

                    <div class="minibar-products mb-6" role="group" aria-label="Producto consumido">
                        <v-btn
                            v-for="product in minibarProducts"
                            :key="product.id"
                            :color="minibarProductId === product.id ? 'primary' : undefined"
                            :variant="minibarProductId === product.id ? 'flat' : 'outlined'"
                            size="x-large"
                            block
                            class="minibar-product"
                            :aria-pressed="minibarProductId === product.id"
                            @click="minibarProductId = product.id"
                        >
                            {{ product.name }}
                        </v-btn>
                    </div>

                    <div class="text-title-medium font-weight-bold mb-2 text-center">Cantidad</div>
                    <div class="d-flex align-center justify-center ga-6">
                        <v-btn
                            icon="mdi-minus"
                            size="x-large"
                            variant="outlined"
                            aria-label="Una pieza menos"
                            :disabled="minibarQuantity <= 1"
                            @click="minibarQuantity -= 1"
                        />
                        <div class="text-display-medium font-weight-bold quantity" aria-live="polite">{{ minibarQuantity }}</div>
                        <v-btn
                            icon="mdi-plus"
                            size="x-large"
                            variant="outlined"
                            aria-label="Una pieza más"
                            :disabled="minibarQuantity >= 20"
                            @click="minibarQuantity += 1"
                        />
                    </div>
                </v-card-text>
                <v-card-actions class="pa-6 ga-2">
                    <v-spacer />
                    <v-btn size="large" variant="text" :disabled="minibarBusy" @click="minibarOpen = false">Cancelar</v-btn>
                    <v-btn
                        size="x-large"
                        color="primary"
                        variant="flat"
                        prepend-icon="mdi-check-bold"
                        :loading="minibarBusy"
                        :disabled="minibarProductId === null"
                        @click="submitMinibar"
                    >
                        Registrar consumo
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <SupplyFormDialog v-model="supplyFormOpen" :supply="editingSupply" :categories="supplyCategories" />
        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este insumo?"
            :message="`Vas a eliminar «${deletingSupply?.name ?? ''}» de la lista de insumos. Si solo quieres dejar de usarlo, mejor desactívalo al editarlo.`"
            :loading="deleting"
            @confirm="confirmDeleteSupply"
        />

        <!-- Fault report -->
        <v-dialog v-model="faultOpen" max-width="560" :persistent="busyRoomId !== null">
            <v-card>
                <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                    Reportar falla en la habitación {{ faultRoom?.name }}
                </v-card-title>
                <v-card-text class="px-6">
                    <p class="text-body-large text-medium-emphasis mb-4">
                        Cuéntanos qué falló. La habitación quedará en mantenimiento hasta que alguien la marque como lista.
                    </p>
                    <v-textarea
                        v-model="faultForm.notes"
                        label="¿Qué falló?"
                        placeholder="Ejemplo: la regadera gotea y no cierra bien."
                        rows="3"
                        auto-grow
                        counter="500"
                        maxlength="500"
                        autofocus
                        :error-messages="faultForm.errors.notes"
                        @update:model-value="faultForm.clearErrors('notes')"
                    />
                </v-card-text>
                <v-card-actions class="pa-6 pt-0 ga-2">
                    <v-spacer />
                    <v-btn size="large" variant="text" @click="faultOpen = false">Cancelar</v-btn>
                    <v-btn
                        size="large"
                        color="error"
                        variant="flat"
                        prepend-icon="mdi-wrench-outline"
                        :loading="busyRoomId !== null && faultOpen"
                        @click="submitFault"
                    >
                        Reportar falla
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<style scoped>
.summary-card {
    cursor: pointer;
    min-height: 100px;
}

/* Only a keyboard focus ring, for accessibility: no colored glow on hover. */
.summary-card:focus-visible {
    box-shadow: 0 0 0 3px rgba(var(--v-theme-secondary), 0.35);
}


.min-width-0 {
    min-width: 0;
}

.category-filter {
    max-width: 420px;
}

.supply-card--inactive {
    opacity: 0.7;
}

/* Three equal buttons in one row, whatever the width of the card. */
.status-buttons {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

.status-button {
    height: auto;
    min-height: 76px;
    padding-block: 10px;
    font-size: 0.8125rem;
    line-height: 1.2;
    white-space: normal;
}

.minibar-products {
    display: grid;
    grid-template-columns: 1fr;
    gap: 8px;
}

@media (min-width: 480px) {
    .minibar-products {
        grid-template-columns: repeat(2, 1fr);
    }
}

.minibar-product {
    min-height: 64px;
    height: auto;
    white-space: normal;
}

.quantity {
    min-width: 72px;
    text-align: center;
}
</style>
