<script setup>
import { computed, onBeforeUnmount, ref, TransitionGroup, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import RoomFormDialog from '../../../Components/RoomFormDialog.vue';
import RoomsSectionTabs from '../../../Components/RoomsSectionTabs.vue';
import RoomTypeFormDialog from '../../../Components/RoomTypeFormDialog.vue';
import { formatNightlyRate } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const can = usePermissions();

const props = defineProps({
    rooms: { type: Array, required: true },
    roomTypes: { type: Array, required: true },
    statuses: { type: Array, required: true },
    totalRooms: { type: Number, required: true },
    filters: { type: Object, required: true },
});

const search = ref(props.filters.search ?? '');
const roomTypeId = ref(props.filters.room_type_id ?? null);
const status = ref(props.filters.status ?? null);
// 'all' | 'occupied' | 'vacant': who is in the hotel right now, independent from the cleaning status.
const occupancy = ref(props.filters.occupancy ?? 'all');

const hasFilters = computed(() => search.value !== '' || roomTypeId.value !== null || status.value !== null || occupancy.value !== 'all');

const roomTypeFilterItems = computed(() =>
    props.roomTypes.map((roomType) => ({ title: roomType.name, value: roomType.id })),
);

// True while a filter request is in flight; drives the progress bar and dims the list.
const filtering = ref(false);

let searchTimer = null;

function applyFilters() {
    const params = {};

    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (roomTypeId.value !== null) {
        params.room_type_id = roomTypeId.value;
    }
    if (status.value !== null) {
        params.status = status.value;
    }

    if (occupancy.value !== 'all') {
        params.occupancy = occupancy.value;
    }

    router.get('/app/rooms', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['rooms', 'filters'],
        onStart: () => {
            filtering.value = true;
        },
        onFinish: () => {
            filtering.value = false;
        },
    });
}

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});
watch([roomTypeId, status, occupancy], applyFilters);

onBeforeUnmount(() => clearTimeout(searchTimer));

function clearFilters() {
    search.value = '';
    roomTypeId.value = null;
    status.value = null;
    occupancy.value = 'all';
}

const occupancyOptions = [
    { value: 'all', label: 'Todas', icon: 'mdi-view-grid-outline' },
    { value: 'occupied', label: 'Ocupadas', icon: 'mdi-bed' },
    { value: 'vacant', label: 'Desocupadas', icon: 'mdi-door-open' },
];

// The enum color "grey" is too light for text on white, so out-of-service rooms use a darker grey.
function statusColor(color) {
    return color === 'grey' ? 'grey-darken-2' : color;
}

const statusByValue = computed(() => Object.fromEntries(props.statuses.map((item) => [item.value, item])));

const updatingRoomId = ref(null);

function changeStatus(room, newStatus) {
    if (room.status === newStatus) {
        return;
    }

    updatingRoomId.value = room.id;

    router.patch(
        `/app/rooms/${room.id}/status`,
        { status: newStatus },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                updatingRoomId.value = null;
            },
        },
    );
}

const roomFormOpen = ref(false);
const editingRoom = ref(null);

function openCreateRoom() {
    editingRoom.value = null;
    roomFormOpen.value = true;
}

function openEditRoom(room) {
    editingRoom.value = room;
    roomFormOpen.value = true;
}

const roomTypeFormOpen = ref(false);

const deleteOpen = ref(false);
const deletingRoom = ref(null);
const deleting = ref(false);

function askDelete(room) {
    deletingRoom.value = room;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/rooms/${deletingRoom.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Habitaciones" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-4">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Habitaciones</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Consulta el estado de cada habitación y cámbialo con un clic.
                </p>
            </div>
            <v-btn
                v-if="roomTypes.length > 0 && can.manage_rooms"
                data-tour="btn-new-room"
                color="primary"
                variant="flat"
                size="large"
                prepend-icon="mdi-plus"
                @click="openCreateRoom"
            >
                Nueva habitación
            </v-btn>
        </div>

        <RoomsSectionTabs current="rooms" />

        <!-- The hotel needs at least one room type before it can have rooms. -->
        <v-card v-if="roomTypes.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="secondary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-shape-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Primero crea un tipo de habitación</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Un tipo define la tarifa, la capacidad y las camas. Por ejemplo: «Habitación Estándar» o «Suite».
                Después podrás agregar tus habitaciones.
            </p>
            <v-btn
                v-if="can.manage_rooms"
                color="primary"
                variant="flat"
                size="large"
                prepend-icon="mdi-plus"
                @click="roomTypeFormOpen = true"
            >
                Crear mi primer tipo de habitación
            </v-btn>
            <p v-else class="text-body-large font-weight-bold">
                Pídele a un encargado o al dueño que cree los tipos de habitación.
            </p>
        </v-card>

        <template v-else>
            <v-card v-if="totalRooms > 0 || hasFilters" variant="flat" border class="filter-card pa-4 mb-6">
                <v-progress-linear
                    :active="filtering"
                    indeterminate
                    color="primary"
                    height="3"
                    absolute
                    location="bottom"
                />
                <v-row dense align="center">
                    <v-col cols="12" md="4">
                        <v-text-field
                            v-model="search"
                            label="Buscar por número o nombre"
                            prepend-inner-icon="mdi-magnify"
                            clearable
                            hide-details
                            autocomplete="off"
                        />
                    </v-col>
                    <v-col cols="12" sm="6" md="3">
                        <v-select
                            v-model="roomTypeId"
                            :items="roomTypeFilterItems"
                            label="Tipo de habitación"
                            clearable
                            hide-details
                        />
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
                    <v-col cols="12" md="2">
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
                <div class="d-flex flex-wrap align-center ga-3 mt-3">
                    <span class="text-label-large text-medium-emphasis">Ocupación de hoy:</span>
                    <v-btn-toggle
                        v-model="occupancy"
                        mandatory
                        divided
                        color="primary"
                        variant="outlined"
                        density="comfortable"
                        aria-label="Filtrar por ocupación"
                    >
                        <v-btn v-for="option in occupancyOptions" :key="option.value" :value="option.value" :prepend-icon="option.icon">
                            {{ option.label }}
                        </v-btn>
                    </v-btn-toggle>
                </div>
            </v-card>

            <v-card v-if="totalRooms === 0" variant="flat" border class="text-center pa-8 pa-md-12">
                <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                    <v-icon icon="mdi-bed-double-outline" size="48" />
                </v-avatar>
                <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes habitaciones</h2>
                <p class="text-body-large text-medium-emphasis mb-6">Agrega la primera para empezar a organizar tu hotel.</p>
                <v-btn
                    v-if="can.manage_rooms"
                    color="primary"
                    variant="flat"
                    size="large"
                    prepend-icon="mdi-plus"
                    @click="openCreateRoom"
                >
                    Agregar mi primera habitación
                </v-btn>
            </v-card>

            <v-card v-else-if="rooms.length === 0" variant="flat" border class="text-center pa-8">
                <v-icon icon="mdi-magnify-close" size="48" color="medium-emphasis" class="mb-3" />
                <h2 class="text-title-large font-weight-bold mb-2">No encontramos habitaciones</h2>
                <p class="text-body-large text-medium-emphasis mb-4">Prueba con otra búsqueda o quita los filtros.</p>
                <v-btn variant="tonal" color="primary" @click="clearFilters">Limpiar filtros</v-btn>
            </v-card>

            <TransitionGroup
                v-else
                tag="div"
                name="room-list"
                class="v-row v-row--density-default room-grid"
                :class="{ 'room-grid--loading': filtering }"
            >
                <v-col
                    v-for="(room, index) in rooms"
                    :key="room.id"
                    cols="12"
                    sm="6"
                    lg="4"
                    xl="3"
                    :style="{ '--enter-delay': `${Math.min(index, 8) * 40}ms` }"
                >
                    <v-card variant="flat" border class="h-100 d-flex flex-column">
                        <v-card-item>
                            <v-card-title class="text-headline-small font-weight-bold text-wrap">
                                {{ room.name }}
                            </v-card-title>
                            <v-card-subtitle v-if="room.floor" class="text-body-large">
                                <v-icon icon="mdi-stairs" size="18" /> {{ room.floor }}
                            </v-card-subtitle>
                            <template #append>
                                <v-chip v-if="!room.is_active" color="grey" variant="outlined" size="small">
                                    Inactiva
                                </v-chip>
                            </template>
                        </v-card-item>

                        <v-card-text class="flex-grow-1">
                            <div class="text-title-medium font-weight-bold">{{ room.room_type?.name }}</div>
                            <div class="text-body-large text-primary font-weight-bold mb-3">
                                {{ formatNightlyRate(room.room_type?.base_price) }}
                            </div>

                            <!-- Occupancy comes from the guest staying in the room; the menu below is only its cleaning state. -->
                            <div v-if="room.is_occupied" class="mb-3">
                                <v-chip color="primary" variant="flat" size="large" prepend-icon="mdi-bed" class="font-weight-bold">
                                    Ocupada
                                </v-chip>
                                <p class="text-body-large mt-2">
                                    <strong>{{ room.current_stay.guest_name ?? 'Huésped' }}</strong>
                                    · sale {{ room.current_stay.check_out_date }}
                                </p>
                            </div>
                            <div class="text-label-large text-medium-emphasis mb-1">Estado de limpieza</div>
                            <div class="d-flex flex-wrap align-center ga-2">
                                <v-menu>
                                    <template #activator="{ props: menuProps }">
                                        <v-chip
                                            v-bind="menuProps"
                                            :color="statusColor(statusByValue[room.status].color)"
                                            :prepend-icon="statusByValue[room.status].icon"
                                            append-icon="mdi-chevron-down"
                                            :variant="room.is_occupied ? 'outlined' : 'flat'"
                                            :size="room.is_occupied ? 'default' : 'large'"
                                            class="font-weight-bold"
                                            :disabled="updatingRoomId === room.id"
                                            :aria-label="`Estado de limpieza de la habitación ${room.name}: ${statusByValue[room.status].label}. Cambiar estado`"
                                        >
                                            {{ statusByValue[room.status].label }}
                                        </v-chip>
                                    </template>
                                    <v-list density="comfortable" min-width="220">
                                        <v-list-item
                                            v-for="option in statuses"
                                            :key="option.value"
                                            :prepend-icon="option.icon"
                                            :base-color="option.color"
                                            :active="option.value === room.status"
                                            @click="changeStatus(room, option.value)"
                                        >
                                            <v-list-item-title class="font-weight-bold">{{ option.label }}</v-list-item-title>
                                        </v-list-item>
                                    </v-list>
                                </v-menu>
                                <v-chip v-if="!room.is_occupied" color="secondary" variant="outlined" size="small" prepend-icon="mdi-door-open">
                                    Libre
                                </v-chip>
                            </div>
                            <p v-if="room.notes" class="text-body-medium text-medium-emphasis mt-3">{{ room.notes }}</p>
                        </v-card-text>

                        <v-card-actions v-if="can.manage_rooms" class="px-4 pb-4 ga-2">
                            <v-btn variant="tonal" color="primary" prepend-icon="mdi-pencil-outline" @click="openEditRoom(room)">
                                Editar
                            </v-btn>
                            <v-btn variant="text" color="error" prepend-icon="mdi-trash-can-outline" @click="askDelete(room)">
                                Eliminar
                            </v-btn>
                        </v-card-actions>
                    </v-card>
                </v-col>
            </TransitionGroup>
        </template>

        <RoomFormDialog v-model="roomFormOpen" :room="editingRoom" :room-types="roomTypes" :statuses="statuses" />
        <RoomTypeFormDialog v-model="roomTypeFormOpen" :room-type="null" />

        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar esta habitación?"
            :message="`Vas a eliminar la habitación «${deletingRoom?.name ?? ''}». Esta acción no se puede deshacer.`"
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

.room-grid {
    transition: opacity 0.2s ease;
}


.room-grid--loading {
    opacity: 0.55;
}

/* Cards that appear after a filter fade and rise in, one after another. */
.room-list-enter-active {
    animation: room-card-in 0.35s ease-out both;
    animation-delay: var(--enter-delay, 0ms);
}

/* Cards that stay slide smoothly to their new position. */
.room-list-move {
    transition: transform 0.3s ease;
}

@keyframes room-card-in {
    from {
        opacity: 0;
        transform: translateY(14px) scale(0.96);
    }

    to {
        opacity: 1;
        transform: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .room-list-enter-active {
        animation: none;
    }

    .room-list-move,
    .room-grid {
        transition: none;
    }
}
</style>
