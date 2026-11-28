<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import HotelFormDialog from '../../../Components/HotelFormDialog.vue';
import { formatDay } from '../../../utils/dates';
import { formatMoney } from '../../../utils/format';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    today: { type: String, required: true },
    hotels: { type: Array, required: true },
    pagination: { type: Object, required: true },
    plans: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const search = ref(props.filters.search ?? '');
const plan = ref(props.filters.plan ?? null);
const status = ref(props.filters.status ?? null);
const loading = ref(false);

const statusItems = [
    { title: 'Activos', value: 'active' },
    { title: 'Suspendidos', value: 'suspended' },
];

const hasFilters = computed(() => search.value.trim() !== '' || plan.value !== null || status.value !== null);

function visit(page = 1) {
    const params = {};

    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (plan.value !== null) {
        params.plan = plan.value;
    }
    if (status.value !== null) {
        params.status = status.value;
    }
    if (page > 1) {
        params.page = page;
    }

    router.get('/admin/hotels', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['hotels', 'pagination', 'filters'],
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
}

let searchTimer = null;

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit(), 300);
});
watch([plan, status], () => visit());

onBeforeUnmount(() => clearTimeout(searchTimer));

function clearFilters() {
    search.value = '';
    plan.value = null;
    status.value = null;
}

const headers = [
    { title: 'Hotel', key: 'name', sortable: false },
    { title: 'Plan', key: 'plan', sortable: false },
    { title: 'Uso', key: 'usage', sortable: false },
    { title: 'Vence', key: 'subscription_ends_at', sortable: false },
    { title: 'Estado', key: 'status', sortable: false },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

function renewalColor(hotel) {
    if (hotel.days_until_renewal === null) {
        return 'grey';
    }
    if (hotel.days_until_renewal < 0) {
        return 'error';
    }

    return hotel.days_until_renewal <= 7 ? 'warning' : 'success';
}

const formOpen = ref(false);
const editingHotel = ref(null);

function openCreate() {
    editingHotel.value = null;
    formOpen.value = true;
}

function openEdit(hotel) {
    editingHotel.value = hotel;
    formOpen.value = true;
}

const toggleOpen = ref(false);
const togglingHotel = ref(null);
const toggling = ref(false);

function askToggle(hotel) {
    togglingHotel.value = hotel;
    toggleOpen.value = true;
}

function confirmToggle() {
    toggling.value = true;

    router.patch(
        `/admin/hotels/${togglingHotel.value.id}/toggle-active`,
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
</script>

<template>
    <Head title="Hoteles" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Hoteles</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Los hoteles clientes de Hotelito, sus planes y su estado.
                </p>
            </div>
            <v-btn color="platform" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Dar de alta hotel
            </v-btn>
        </div>

        <v-card variant="flat" border class="filter-card pa-4 mb-6">
            <v-progress-linear :active="loading" indeterminate color="platform" height="3" absolute location="bottom" />
            <v-row dense align="center">
                <v-col cols="12" md="5">
                    <v-text-field
                        v-model="search"
                        label="Buscar por hotel, ciudad, estado o correo del dueño"
                        prepend-inner-icon="mdi-magnify"
                        clearable
                        hide-details
                        autocomplete="off"
                    />
                </v-col>
                <v-col cols="12" sm="6" md="3">
                    <v-select
                        v-model="plan"
                        :items="plans"
                        item-title="label"
                        item-value="value"
                        label="Plan"
                        clearable
                        hide-details
                    />
                </v-col>
                <v-col cols="12" sm="6" md="2">
                    <v-select v-model="status" :items="statusItems" label="Estado" clearable hide-details />
                </v-col>
                <v-col cols="12" md="2">
                    <v-btn
                        v-if="hasFilters"
                        variant="text"
                        color="platform"
                        block
                        prepend-icon="mdi-filter-off-outline"
                        @click="clearFilters"
                    >
                        Limpiar
                    </v-btn>
                </v-col>
            </v-row>
        </v-card>

        <v-card v-if="hotels.length === 0" variant="flat" border class="text-center pa-8">
            <v-icon icon="mdi-domain-off" size="48" color="medium-emphasis" class="mb-3" />
            <h2 class="text-title-large font-weight-bold mb-2">
                {{ hasFilters ? 'No encontramos hoteles' : 'Aún no hay hoteles' }}
            </h2>
            <p class="text-body-large text-medium-emphasis mb-4">
                {{ hasFilters ? 'Prueba con otra búsqueda o quita los filtros.' : 'Da de alta el primero con el botón «Dar de alta hotel».' }}
            </p>
            <v-btn v-if="hasFilters" variant="tonal" color="platform" @click="clearFilters">Limpiar filtros</v-btn>
        </v-card>

        <v-card v-else variant="flat" border>
            <v-data-table-server
                :headers="headers"
                :items="hotels"
                :items-length="pagination.total"
                :items-per-page="pagination.per_page"
                :loading="loading"
                item-value="id"
                mobile-breakpoint="lg"
                hide-default-footer
            >
                <template #item.name="{ item }">
                    <div class="py-2">
                        <div class="text-title-medium font-weight-bold">{{ item.name }}</div>
                        <div class="text-body-medium text-medium-emphasis">{{ item.city }}, {{ item.state }}</div>
                        <div v-if="item.owner" class="text-body-medium text-medium-emphasis">
                            <v-icon icon="mdi-account-key-outline" size="16" /> {{ item.owner.email }}
                        </div>
                    </div>
                </template>

                <template #item.plan="{ item }">
                    <div>
                        <v-chip :color="item.plan_color" variant="flat" size="small" class="font-weight-bold">
                            {{ item.plan_label }}
                        </v-chip>
                        <div class="text-body-medium mt-1">{{ formatMoney(item.plan_price) }} al mes</div>
                    </div>
                </template>

                <template #item.usage="{ item }">
                    <div class="text-body-medium">
                        <div>
                            <v-icon icon="mdi-bed-double-outline" size="16" />
                            <strong :class="item.rooms_count > item.room_limit ? 'text-warning' : ''">{{ item.rooms_count }}</strong>
                            de {{ item.room_limit }} habitaciones
                        </div>
                        <div><v-icon icon="mdi-account-group-outline" size="16" /> {{ item.users_count }} usuarios</div>
                        <div><v-icon icon="mdi-calendar-check-outline" size="16" /> {{ item.reservations_count }} reservas</div>
                    </div>
                </template>

                <template #item.subscription_ends_at="{ item }">
                    <v-chip v-if="item.subscription_ends_at" :color="renewalColor(item)" variant="tonal" size="small" class="font-weight-bold">
                        {{ formatDay(item.subscription_ends_at) }}
                    </v-chip>
                    <span v-else class="text-medium-emphasis">Sin fecha</span>
                </template>

                <template #item.status="{ item }">
                    <v-chip
                        :color="item.is_active ? 'success' : 'error'"
                        variant="tonal"
                        size="small"
                        :prepend-icon="item.is_active ? 'mdi-check-circle-outline' : 'mdi-pause-circle-outline'"
                        class="font-weight-bold"
                    >
                        {{ item.is_active ? 'Activo' : 'Suspendido' }}
                    </v-chip>
                </template>

                <template #item.actions="{ item }">
                    <div class="d-flex justify-end flex-wrap ga-1 py-1">
                        <v-btn variant="tonal" color="platform" size="small" prepend-icon="mdi-pencil-outline" @click="openEdit(item)">
                            Editar
                        </v-btn>
                        <v-btn
                            variant="text"
                            size="small"
                            :color="item.is_active ? 'error' : 'success'"
                            :prepend-icon="item.is_active ? 'mdi-pause-circle-outline' : 'mdi-play-circle-outline'"
                            @click="askToggle(item)"
                        >
                            {{ item.is_active ? 'Suspender' : 'Reactivar' }}
                        </v-btn>
                    </div>
                </template>
            </v-data-table-server>

            <v-divider />
            <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                <span class="text-body-large text-medium-emphasis">
                    Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                    {{ pagination.total === 1 ? 'hotel' : 'hoteles' }}
                </span>
                <v-pagination
                    v-if="pagination.last_page > 1"
                    :model-value="pagination.current_page"
                    :length="pagination.last_page"
                    :total-visible="5"
                    density="comfortable"
                    color="platform"
                    @update:model-value="visit"
                />
            </div>
        </v-card>

        <HotelFormDialog v-model="formOpen" :hotel="editingHotel" :plans="plans" :today="today" />

        <ConfirmDialog
            v-model="toggleOpen"
            :title="togglingHotel?.is_active ? '¿Suspender este hotel?' : '¿Reactivar este hotel?'"
            :message="togglingHotel?.is_active
                ? `Todo el equipo de «${togglingHotel?.name}» dejará de poder entrar a su panel, incluso con la sesión abierta. Sus datos se conservan.`
                : `El equipo de «${togglingHotel?.name}» podrá entrar de nuevo a su panel.`"
            :confirm-text="togglingHotel?.is_active ? 'Suspender' : 'Reactivar'"
            :color="togglingHotel?.is_active ? 'error' : 'success'"
            :loading="toggling"
            @confirm="confirmToggle"
        />
    </div>
</template>

<style scoped>
.filter-card {
    position: relative;
    overflow: hidden;
}
</style>
