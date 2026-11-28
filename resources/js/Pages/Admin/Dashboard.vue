<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import LinkBtn from '../../Components/LinkBtn.vue';
import { formatDay } from '../../utils/dates';
import { formatMoney } from '../../utils/format';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    metrics: { type: Object, required: true },
    recentHotels: { type: Array, required: true },
    expiringHotels: { type: Array, required: true },
    plans: { type: Array, required: true },
});

const kpis = computed(() => [
    {
        title: 'Hoteles activos',
        value: String(props.metrics.hotels_active),
        detail: `${props.metrics.hotels_suspended} suspendidos · ${props.metrics.hotels_total} en total`,
        icon: 'mdi-domain',
        color: 'platform',
    },
    {
        title: 'Ingreso mensual estimado',
        value: formatMoney(props.metrics.monthly_revenue),
        detail: 'Suma de los planes de los hoteles activos',
        icon: 'mdi-cash-multiple',
        color: 'success',
        compact: true,
    },
    {
        title: 'Habitaciones en plataforma',
        value: String(props.metrics.active_rooms),
        detail: 'Habitaciones activas de todos los hoteles',
        icon: 'mdi-bed-double-outline',
        color: 'primary',
    },
    {
        title: 'Reservas del mes',
        value: String(props.metrics.reservations_this_month),
        detail: 'Creadas este mes en todos los hoteles',
        icon: 'mdi-calendar-check-outline',
        color: 'secondary',
    },
]);

function renewalText(days) {
    if (days === null) {
        return 'Sin fecha';
    }
    if (days < 0) {
        return `Venció hace ${Math.abs(days)} ${Math.abs(days) === 1 ? 'día' : 'días'}`;
    }
    if (days === 0) {
        return 'Vence hoy';
    }

    return `Vence en ${days} ${days === 1 ? 'día' : 'días'}`;
}
</script>

<template>
    <Head title="Resumen de la plataforma" />

    <div>
        <h1 class="text-headline-large font-weight-bold mb-1">Resumen de la plataforma</h1>
        <p class="text-title-large font-weight-regular text-medium-emphasis mb-8">
            Los hoteles que usan Hotelito, de un vistazo.
        </p>

        <v-row>
            <v-col v-for="kpi in kpis" :key="kpi.title" cols="12" sm="6" lg="3">
                <v-card :color="kpi.color" variant="flat" class="h-100 pa-2">
                    <v-card-item>
                        <template #prepend>
                            <v-avatar color="white" rounded="lg" size="48">
                                <v-icon :icon="kpi.icon" :color="kpi.color" size="28" />
                            </v-avatar>
                        </template>
                    </v-card-item>
                    <v-card-text>
                        <div class="font-weight-bold" :class="kpi.compact ? 'text-headline-medium' : 'text-display-small'">
                            {{ kpi.value }}
                        </div>
                        <div class="text-title-medium">{{ kpi.title }}</div>
                        <div class="text-body-medium mt-1">{{ kpi.detail }}</div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-row class="mt-4">
            <v-col cols="12" lg="6">
                <v-card variant="flat" border class="h-100">
                    <v-card-item class="pa-6 pb-2">
                        <v-card-title class="text-headline-small font-weight-bold">Hoteles recientes</v-card-title>
                        <template #append>
                            <LinkBtn href="/admin/hotels" variant="tonal" color="platform" prepend-icon="mdi-domain">
                                Ver todos
                            </LinkBtn>
                        </template>
                    </v-card-item>
                    <v-card-text class="px-6 pb-6">
                        <p v-if="recentHotels.length === 0" class="text-body-large text-medium-emphasis">
                            Todavía no hay hoteles registrados.
                        </p>
                        <v-list v-else lines="two" class="pa-0" bg-color="transparent">
                            <v-list-item v-for="hotel in recentHotels" :key="hotel.id" class="px-0">
                                <v-list-item-title class="font-weight-bold">{{ hotel.name }}</v-list-item-title>
                                <v-list-item-subtitle>
                                    {{ hotel.city }}, {{ hotel.state }}
                                    <template v-if="hotel.owner"> · {{ hotel.owner.email }}</template>
                                </v-list-item-subtitle>
                                <template #append>
                                    <div class="text-right">
                                        <v-chip :color="hotel.plan_color" variant="flat" size="small" class="font-weight-bold">
                                            {{ hotel.plan_label }}
                                        </v-chip>
                                        <div v-if="!hotel.is_active" class="text-body-medium text-error mt-1">Suspendido</div>
                                    </div>
                                </template>
                            </v-list-item>
                        </v-list>
                    </v-card-text>
                </v-card>
            </v-col>

            <v-col cols="12" lg="6">
                <v-card variant="flat" border class="h-100">
                    <v-card-item class="pa-6 pb-2">
                        <v-card-title class="text-headline-small font-weight-bold">Próximos vencimientos</v-card-title>
                        <v-card-subtitle class="text-wrap">Suscripciones que vencen en 7 días o ya vencieron.</v-card-subtitle>
                    </v-card-item>
                    <v-card-text class="px-6 pb-6">
                        <p v-if="expiringHotels.length === 0" class="text-body-large text-medium-emphasis">
                            Ninguna suscripción vence esta semana.
                        </p>
                        <v-list v-else lines="two" class="pa-0" bg-color="transparent">
                            <v-list-item v-for="hotel in expiringHotels" :key="hotel.id" class="px-0">
                                <v-list-item-title class="font-weight-bold">{{ hotel.name }}</v-list-item-title>
                                <v-list-item-subtitle>
                                    {{ hotel.plan_label }} · {{ formatMoney(hotel.plan_price) }} al mes
                                    <template v-if="hotel.owner"> · {{ hotel.owner.email }}</template>
                                </v-list-item-subtitle>
                                <template #append>
                                    <div class="text-right">
                                        <v-chip
                                            :color="hotel.days_until_renewal < 0 ? 'error' : 'warning'"
                                            variant="flat"
                                            size="small"
                                            class="font-weight-bold"
                                        >
                                            {{ renewalText(hotel.days_until_renewal) }}
                                        </v-chip>
                                        <div class="text-body-medium mt-1">{{ formatDay(hotel.subscription_ends_at) }}</div>
                                    </div>
                                </template>
                            </v-list-item>
                        </v-list>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>
