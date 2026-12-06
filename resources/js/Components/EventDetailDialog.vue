<script setup>
import { computed } from 'vue';
import { formatMoney } from '../utils/format';
import { formatDay } from '../utils/dates';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    event: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);

const isOpen = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
});

function goToEvent() {
    if (props.event) {
        router.visit(`/app/space-bookings/${props.event.id}`);
    }
}
</script>

<template>
    <v-dialog v-model="isOpen" max-width="500">
        <v-card v-if="event" variant="flat">
            <v-card-title class="d-flex align-center ga-2 pb-2">
                <v-icon :icon="`mdi-${event.status === 'pending' ? 'clock-outline' : event.status === 'confirmed' ? 'check-circle-outline' : event.status === 'completed' ? 'flag-checkered' : 'close-circle-outline'}`" />
                {{ event.event_name }}
            </v-card-title>

            <v-card-text class="pt-4">
                <div class="detail-row mb-4">
                    <span class="detail-label">Fecha</span>
                    <span class="detail-value">{{ formatDay(event.event_date) }}</span>
                </div>

                <div class="detail-row mb-4">
                    <span class="detail-label">Horario</span>
                    <span class="detail-value">{{ event.start_time }}–{{ event.end_time }}</span>
                </div>

                <div class="detail-row mb-4">
                    <span class="detail-label">Cliente</span>
                    <span class="detail-value">{{ event.client_name }}</span>
                </div>

                <v-divider class="my-3" />

                <div class="detail-row mb-2">
                    <span class="detail-label">Total</span>
                    <span class="detail-value font-weight-bold">{{ formatMoney(event.total_amount) }}</span>
                </div>

                <div class="detail-row mb-2">
                    <span class="detail-label">Abonado</span>
                    <span class="detail-value">{{ formatMoney(event.paid_amount) }}</span>
                </div>

                <div class="detail-row">
                    <span class="detail-label">Saldo pendiente</span>
                    <span class="detail-value" :class="event.balance_due > 0 ? 'text-error' : 'text-success'">
                        {{ formatMoney(event.balance_due) }}
                    </span>
                </div>

                <div class="mt-4 pt-3 border-t">
                    <v-chip :color="event.status_color" variant="flat" class="font-weight-bold">
                        {{ event.status_label }}
                    </v-chip>
                </div>
            </v-card-text>

            <v-card-actions class="pa-4">
                <v-spacer />
                <v-btn variant="text" @click="isOpen = false">Cerrar</v-btn>
                <v-btn color="primary" variant="flat" prepend-icon="mdi-pencil-outline" @click="goToEvent">
                    Editar evento
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.detail-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    align-items: center;
}

.detail-label {
    font-size: 0.875rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: rgb(var(--v-theme-on-surface-variant));
    font-weight: 600;
}

.detail-value {
    font-size: 1rem;
    font-weight: 500;
}

.border-t {
    border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>
