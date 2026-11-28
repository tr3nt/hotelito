<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import { useNotificationStore } from '../../../Stores/notification';

defineOptions({ layout: AppLayout });

const props = defineProps({
    rooms: { type: Array, required: true },
    counters: { type: Object, required: true },
});

const notifications = useNotificationStore();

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
        only: ['rooms', 'counters'],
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
</script>

<template>
    <Head title="Limpieza" />

    <div>
        <div class="d-flex flex-wrap align-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold">Limpieza de habitaciones</h1>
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
                    :style="{ borderInlineStart: `10px solid rgb(var(--v-theme-${statusInfo[room.status].color}))` }"
                    class="room-card h-100 d-flex flex-column"
                    :class="{ 'room-card--priority': room.has_arrival_today && room.status === 'cleaning' }"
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

.summary-card:focus-visible,
.summary-card:hover {
    box-shadow: 0 0 0 3px rgba(var(--v-theme-secondary), 0.35);
}

.room-card--priority {
    box-shadow: 0 0 0 3px rgb(var(--v-theme-error));
}

.min-width-0 {
    min-width: 0;
}
</style>
