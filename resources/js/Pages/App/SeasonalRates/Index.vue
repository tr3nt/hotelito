<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import RoomsSectionTabs from '../../../Components/RoomsSectionTabs.vue';
import SeasonalRateFormDialog from '../../../Components/SeasonalRateFormDialog.vue';
import { formatDay } from '../../../utils/dates';
import { formatMoney } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

defineProps({
    seasonalRates: { type: Array, required: true },
    roomTypes: { type: Array, required: true },
    types: { type: Array, required: true },
});

const can = usePermissions();
const { mdAndUp } = useDisplay();

const formOpen = ref(false);
const editingRate = ref(null);
const deleteOpen = ref(false);
const deletingRate = ref(null);
const deleting = ref(false);
const togglingId = ref(null);

function openCreate() {
    editingRate.value = null;
    formOpen.value = true;
}

function openEdit(rate) {
    editingRate.value = rate;
    formOpen.value = true;
}

function askDelete(rate) {
    deletingRate.value = rate;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/seasonal-rates/${deletingRate.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}

function toggleActive(rate) {
    togglingId.value = rate.id;

    router.patch(`/app/seasonal-rates/${rate.id}/toggle-active`, {}, {
        preserveScroll: true,
        onFinish: () => {
            togglingId.value = null;
        },
    });
}

function formatAdjustment(rate) {
    if (rate.type === 'fixed_price') {
        return `${formatMoney(rate.value)} / noche`;
    }

    const sign = rate.value > 0 ? '+' : '−';

    return `${sign}${Math.abs(rate.value)}%`;
}

function adjustmentColor(rate) {
    if (rate.type === 'fixed_price') {
        return 'secondary';
    }

    return rate.value > 0 ? 'primary' : 'success';
}

function dateRange(rate) {
    return `${formatDay(rate.start_date)} – ${formatDay(rate.end_date)}`;
}
</script>

<template>
    <Head title="Temporadas" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-4">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Habitaciones</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Ajusta los precios en puentes, vacaciones y fechas especiales. Se calcula noche por noche.
                </p>
            </div>
            <v-btn v-if="can.manage_rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Nueva temporada
            </v-btn>
        </div>

        <RoomsSectionTabs current="seasonal-rates" />

        <v-card v-if="seasonalRates.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-calendar-star" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes temporadas</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Crea una para subir o bajar el precio en fechas como Semana Santa, Día de Muertos o Navidad.
                Fuera de esas fechas se cobra la tarifa base de cada habitación.
            </p>
            <v-btn v-if="can.manage_rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Crear mi primera temporada
            </v-btn>
        </v-card>

        <!-- Desktop and tablet: table -->
        <v-card v-else-if="mdAndUp" variant="flat" border>
            <v-table>
                <thead>
                    <tr>
                        <th scope="col" class="text-left">Temporada</th>
                        <th scope="col" class="text-left">Fechas</th>
                        <th scope="col" class="text-left">Aplica a</th>
                        <th scope="col" class="text-left">Ajuste</th>
                        <th scope="col" class="text-left">Estado</th>
                        <th v-if="can.manage_rooms" scope="col" class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rate in seasonalRates" :key="rate.id">
                        <th scope="row" class="text-left font-weight-bold py-3">{{ rate.name }}</th>
                        <td class="text-no-wrap">{{ dateRange(rate) }}</td>
                        <td class="text-no-wrap">{{ rate.room_type_name ?? 'Todo el hotel' }}</td>
                        <td>
                            <v-chip :color="adjustmentColor(rate)" variant="flat" class="font-weight-bold">
                                {{ formatAdjustment(rate) }}
                            </v-chip>
                        </td>
                        <td>
                            <v-chip
                                :color="rate.is_active ? 'success' : 'grey-darken-2'"
                                variant="flat"
                                size="small"
                                class="font-weight-bold"
                            >
                                {{ rate.is_active ? 'Activa' : 'Inactiva' }}
                            </v-chip>
                        </td>
                        <td v-if="can.manage_rooms" class="text-right text-no-wrap">
                            <v-btn
                                icon
                                variant="text"
                                color="primary"
                                :aria-label="`Editar la temporada ${rate.name}`"
                                @click="openEdit(rate)"
                            >
                                <v-icon icon="mdi-pencil-outline" />
                                <v-tooltip activator="parent" location="top">Editar</v-tooltip>
                            </v-btn>
                            <v-btn
                                variant="text"
                                color="secondary"
                                icon
                                :loading="togglingId === rate.id"
                                :aria-label="`${rate.is_active ? 'Desactivar' : 'Activar'} la temporada ${rate.name}`"
                                @click="toggleActive(rate)"
                            >
                                <v-icon :icon="rate.is_active ? 'mdi-pause-circle-outline' : 'mdi-play-circle-outline'" />
                                <v-tooltip activator="parent" location="top">{{ rate.is_active ? 'Desactivar' : 'Activar' }}</v-tooltip>
                            </v-btn>
                            <v-btn
                                icon
                                variant="text"
                                color="error"
                                :aria-label="`Eliminar la temporada ${rate.name}`"
                                @click="askDelete(rate)"
                            >
                                <v-icon icon="mdi-trash-can-outline" />
                                <v-tooltip activator="parent" location="top">Eliminar</v-tooltip>
                            </v-btn>
                        </td>
                    </tr>
                </tbody>
            </v-table>
        </v-card>

        <!-- Mobile: cards -->
        <div v-else class="d-flex flex-column ga-4">
            <v-card v-for="rate in seasonalRates" :key="rate.id" variant="flat" border>
                <v-card-item>
                    <v-card-title class="text-title-large font-weight-bold text-wrap">{{ rate.name }}</v-card-title>
                    <v-card-subtitle class="text-body-large">{{ dateRange(rate) }}</v-card-subtitle>
                    <template #append>
                        <v-chip
                            :color="rate.is_active ? 'success' : 'grey-darken-2'"
                            variant="flat"
                            size="small"
                            class="font-weight-bold"
                        >
                            {{ rate.is_active ? 'Activa' : 'Inactiva' }}
                        </v-chip>
                    </template>
                </v-card-item>
                <v-card-text class="d-flex flex-wrap align-center ga-3">
                    <v-chip :color="adjustmentColor(rate)" variant="flat" size="large" class="font-weight-bold">
                        {{ formatAdjustment(rate) }}
                    </v-chip>
                    <span class="text-body-large">{{ rate.room_type_name ?? 'Todo el hotel' }}</span>
                </v-card-text>
                <v-card-actions v-if="can.manage_rooms" class="px-4 pb-4 ga-2 flex-wrap">
                    <v-btn variant="tonal" color="primary" prepend-icon="mdi-pencil-outline" @click="openEdit(rate)">Editar</v-btn>
                    <v-btn variant="text" color="secondary" :loading="togglingId === rate.id" @click="toggleActive(rate)">
                        {{ rate.is_active ? 'Desactivar' : 'Activar' }}
                    </v-btn>
                    <v-btn variant="text" color="error" prepend-icon="mdi-trash-can-outline" @click="askDelete(rate)">Eliminar</v-btn>
                </v-card-actions>
            </v-card>
        </div>

        <SeasonalRateFormDialog v-model="formOpen" :seasonal-rate="editingRate" :room-types="roomTypes" />
        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar esta temporada?"
            :message="`Vas a eliminar «${deletingRate?.name ?? ''}». Las reservas que ya hiciste conservan su precio. Esta acción no se puede deshacer.`"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>
