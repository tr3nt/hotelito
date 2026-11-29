<script setup>
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import AiAssistantCard from '../../Components/AiAssistantCard.vue';
import LinkBtn from '../../Components/LinkBtn.vue';
import { formatMoney } from '../../utils/format';
import { usePermissions } from '../../utils/permissions';

defineOptions({ layout: AppLayout });

const props = defineProps({
    stats: { type: Object, required: true },
    arrivals: { type: Array, required: true },
    departures: { type: Array, required: true },
    ai_assistant: { type: Object, required: true },
});

const page = usePage();
const can = usePermissions();

// Supplies that are out or running low, only for who manages them.
const suppliesAlert = computed(() => {
    const out = props.stats.supplies_out_of_stock;
    const low = props.stats.supplies_low;

    if (!can.value.manage_supplies || out + low === 0) {
        return null;
    }

    const parts = [];

    if (out > 0) {
        parts.push(`${out} ${out === 1 ? 'agotado' : 'agotados'}`);
    }
    if (low > 0) {
        parts.push(`${low} por terminarse`);
    }

    return {
        type: out > 0 ? 'error' : 'warning',
        text: `Hay ${out + low} ${out + low === 1 ? 'insumo' : 'insumos'} por revisar: ${parts.join(' y ')}.`,
    };
});

const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);
const hotel = computed(() => page.props.auth.hotel);
const hotelName = computed(() => hotel.value.name);

const roomsDetail = computed(() => {
    if (props.stats.active_rooms === 0) {
        return 'Aún no has agregado habitaciones';
    }

    return [
        `${props.stats.available_rooms} limpias y listas`,
        `${props.stats.cleaning_rooms} en limpieza`,
        `${props.stats.maintenance_rooms} en mantenimiento`,
    ].join(' · ');
});

const guestsDetail = computed(() => {
    if (props.stats.registered_guests === 0) {
        return 'Aún no has registrado huéspedes';
    }

    return props.stats.vip_guests === 1 ? '1 es VIP' : `${props.stats.vip_guests} son VIP`;
});

const checkInsDetail = computed(() => {
    if (props.stats.check_ins_today === 0) {
        return 'Hoy no llega nadie';
    }

    return props.stats.check_ins_today === 1 ? 'Llega 1 reserva hoy' : `Llegan ${props.stats.check_ins_today} reservas hoy`;
});

const occupancyDetail = computed(() => {
    const rooms = props.stats.occupied_rooms;

    return rooms === 1 ? '1 habitación ocupada esta noche' : `${rooms} habitaciones ocupadas esta noche`;
});

const incomeDetail = computed(
    () => `Cobrado ${formatMoney(props.stats.collected_today)} · Devuelto ${formatMoney(props.stats.refunded_today)}`,
);

const kpis = computed(() => [
    {
        title: 'Habitaciones activas',
        value: String(props.stats.active_rooms),
        detail: roomsDetail.value,
        icon: 'mdi-bed-double-outline',
        color: 'primary',
    },
    {
        title: 'Check-ins hoy',
        value: String(props.stats.check_ins_today),
        detail: checkInsDetail.value,
        icon: 'mdi-login',
        color: 'secondary',
    },
    {
        title: 'Ocupación del día',
        value: `${props.stats.occupancy_percent}%`,
        detail: occupancyDetail.value,
        icon: 'mdi-chart-donut',
        color: 'accent',
    },
    {
        title: 'Ingresos de hoy',
        value: formatMoney(props.stats.income_today),
        detail: incomeDetail.value,
        icon: 'mdi-cash-multiple',
        color: 'success',
        // Long amounts need a smaller number to fit five cards in a row.
        compact: true,
    },
    {
        title: 'Huéspedes registrados',
        value: String(props.stats.registered_guests),
        detail: guestsDetail.value,
        icon: 'mdi-account-group-outline',
        color: 'info',
    },
]);

const movements = computed(() => [
    {
        key: 'arrivals',
        title: 'Llegadas',
        icon: 'mdi-login',
        // Turquoise: people coming in.
        color: 'secondary',
        hint: `Entran desde las ${hotel.value?.check_in_time} h`,
        empty: 'No hay llegadas programadas para hoy.',
        items: props.arrivals,
    },
    {
        key: 'departures',
        title: 'Salidas',
        icon: 'mdi-logout',
        // Marigold: people leaving.
        color: 'accent',
        hint: `Salen antes de las ${hotel.value?.check_out_time} h`,
        empty: 'No hay salidas programadas para hoy.',
        items: props.departures,
    },
]);
</script>

<template>
    <Head title="Inicio" />

    <div>
        <h1 class="text-headline-large font-weight-bold mb-1">¡Hola, {{ firstName }}!</h1>
        <p class="text-title-large font-weight-regular text-medium-emphasis mb-8">
            Te damos la bienvenida a {{ hotelName }}
        </p>

        <AiAssistantCard :assistant="ai_assistant" class="mb-6" />

        <v-row>
            <v-col v-for="kpi in kpis" :key="kpi.title" cols="12" sm="6" lg>
                <v-card :color="kpi.color" variant="flat" class="h-100 pa-2">
                    <v-card-item>
                        <template #prepend>
                            <v-avatar color="white" rounded="lg" size="48">
                                <v-icon :icon="kpi.icon" :color="kpi.color" size="28" />
                            </v-avatar>
                        </template>
                    </v-card-item>
                    <v-card-text>
                        <div class="font-weight-bold" :class="kpi.compact ? 'text-headline-medium' : 'text-display-small'">{{ kpi.value }}</div>
                        <div class="text-title-medium">{{ kpi.title }}</div>
                        <div v-if="kpi.detail" class="text-body-medium mt-1">{{ kpi.detail }}</div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-alert
            v-if="suppliesAlert"
            :type="suppliesAlert.type"
            variant="tonal"
            border="start"
            icon="mdi-package-variant-closed"
            class="mt-6"
            title="Insumos por revisar"
        >
            <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-3">
                <span class="text-body-large">{{ suppliesAlert.text }}</span>
                <LinkBtn
                    href="/app/housekeeping?tab=supplies"
                    :color="suppliesAlert.type"
                    variant="flat"
                    prepend-icon="mdi-package-variant-closed"
                >
                    Revisar insumos
                </LinkBtn>
            </div>
        </v-alert>

        <v-card v-if="stats.active_rooms === 0" class="mt-8 welcome-card" variant="flat" border>
            <v-card-text class="pa-6 pa-md-8 d-flex flex-column flex-md-row align-md-center ga-6">
                <v-avatar color="primary" rounded="xl" size="72" class="flex-shrink-0">
                    <v-icon icon="mdi-flag-checkered" color="white" size="40" />
                </v-avatar>
                <div>
                    <h2 class="text-headline-small font-weight-bold mb-2">Empecemos a preparar tu hotel</h2>
                    <p class="text-body-large text-medium-emphasis mb-4">
                        El siguiente paso es dar de alta tus habitaciones, con su nombre, capacidad y tarifa.
                        En cuanto las tengas, podrás registrar reservaciones y ver todo en el calendario.
                    </p>
                    <LinkBtn href="/app/rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-bed-double-outline">
                        Agregar habitaciones
                    </LinkBtn>
                </div>
            </v-card-text>
        </v-card>

        <v-card v-else class="mt-8" variant="flat" border>
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-headline-small font-weight-bold">Llegadas y salidas de hoy</v-card-title>
                <template #append>
                    <LinkBtn href="/app/reservations" variant="tonal" color="primary" prepend-icon="mdi-calendar-month-outline">
                        Ver calendario
                    </LinkBtn>
                </template>
            </v-card-item>
            <v-card-text class="px-6 pb-6">
                <v-row>
                    <v-col v-for="group in movements" :key="group.key" cols="12" md="6">
                        <v-card :color="group.color" variant="tonal" class="h-100 pa-2" :aria-labelledby="`movements-${group.key}`">
                            <div class="d-flex align-center ga-3 pa-3">
                                <v-avatar :color="group.color" variant="flat" size="48">
                                    <v-icon :icon="group.icon" color="white" size="28" />
                                </v-avatar>
                                <div class="flex-grow-1">
                                    <h3 :id="`movements-${group.key}`" class="text-title-large font-weight-bold">
                                        {{ group.title }} de hoy
                                    </h3>
                                    <div class="text-body-medium">{{ group.hint }}</div>
                                </div>
                                <v-chip :color="group.color" variant="flat" class="font-weight-bold" size="large">
                                    {{ group.items.length }}
                                </v-chip>
                            </div>

                            <v-card-text class="pt-0">
                                <p v-if="group.items.length === 0" class="text-body-large pa-2">{{ group.empty }}</p>
                                <v-card
                                    v-for="reservation in group.items"
                                    :key="reservation.id"
                                    variant="flat"
                                    class="movement-item mb-2"
                                    :style="{ '--movement-color': `var(--v-theme-${group.color})` }"
                                    @click="router.visit('/app/reservations')"
                                >
                                    <div class="d-flex align-center flex-wrap ga-3 pa-3">
                                        <div class="flex-grow-1 min-width-0">
                                            <div class="text-title-medium font-weight-bold text-high-emphasis">
                                                {{ reservation.guest?.full_name }}
                                            </div>
                                            <div class="d-flex align-center flex-wrap ga-2 mt-1">
                                                <v-chip size="small" variant="outlined" prepend-icon="mdi-bed-double-outline" class="font-weight-bold">
                                                    Habitación {{ reservation.room?.name }}
                                                </v-chip>
                                                <span class="text-body-medium text-medium-emphasis">{{ reservation.code }}</span>
                                            </div>
                                        </div>
                                        <v-chip :color="reservation.status_color" variant="flat" size="small" class="font-weight-bold">
                                            {{ reservation.status_label }}
                                        </v-chip>
                                    </div>
                                </v-card>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>
    </div>
</template>

<style scoped>
.movement-item {
    cursor: pointer;
    border-inline-start: 6px solid rgb(var(--movement-color));
}

.min-width-0 {
    min-width: 0;
}

.welcome-card {
    background: linear-gradient(
        135deg,
        rgba(var(--v-theme-accent), 0.1) 0%,
        rgb(var(--v-theme-surface)) 55%,
        rgba(var(--v-theme-secondary), 0.12) 100%
    );
}
</style>
