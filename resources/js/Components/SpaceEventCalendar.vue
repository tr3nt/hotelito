<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { addDays, diffDays, formatDay, isWeekend, monthShort, weekdayShort } from '../utils/dates';
import EventDetailDialog from './EventDetailDialog.vue';

const props = defineProps({
    calendar: { type: Object, required: true },
    spaces: { type: Array, required: true },
    spaceBookings: { type: Array, required: true },
    today: { type: String, required: true },
});

const emit = defineEmits(['navigate']);

const detailOpen = ref(false);
const detailId = ref(null);

const detailEvent = computed(
    () => props.spaceBookings.find((item) => item.id === detailId.value) ?? null,
);

function openDetail(booking) {
    detailId.value = booking.id;
    detailOpen.value = true;
}

/**
 * Navigate to SpaceBookings to create a new event with prefill params.
 */
function createEventForCell(spaceId, date) {
    router.visit('/app/space-bookings', {
        data: {
            new_event: 1,
            prefill_space_id: spaceId,
            prefill_date: date,
        },
    });
}

const days = computed(() =>
    Array.from({ length: props.calendar.days }, (_, index) => {
        const date = addDays(props.calendar.start_date, index);

        return {
            date,
            index,
            weekday: weekdayShort(date),
            dayNumber: Number(date.slice(8)),
            month: monthShort(date),
            isToday: date === props.today,
            isWeekend: isWeekend(date),
        };
    }),
);

const lastDay = computed(() => addDays(props.calendar.end_date, -1));

/**
 * Group bookings by space_id and date for easy rendering
 */
const bookingsBySpaceAndDate = computed(() => {
    const grouped = {};

    for (const booking of props.spaceBookings) {
        const key = `${booking.space_id}:${booking.event_date}`;
        (grouped[key] ??= []).push(booking);
    }

    return grouped;
});

function getBookingsForCell(spaceId, date) {
    const key = `${spaceId}:${date}`;
    return bookingsBySpaceAndDate.value[key] ?? [];
}

const gridStyle = computed(() => ({ '--halves': props.calendar.days * 2 }));

function eventLabel(booking) {
    return `${booking.event_name}, ${booking.client_name}, ${booking.start_time}–${booking.end_time}, ${booking.status_label}`;
}
</script>

<template>
    <div>
        <div class="d-flex flex-column flex-md-row align-md-center justify-space-between ga-3 mb-4">
            <div class="d-flex flex-wrap ga-2">
                <v-btn variant="outlined" color="primary" prepend-icon="mdi-chevron-left" @click="emit('navigate', 'previous')">
                    Semana anterior
                </v-btn>
                <v-btn variant="tonal" color="primary" prepend-icon="mdi-calendar-today" @click="emit('navigate', 'today')">
                    Hoy
                </v-btn>
                <v-btn variant="outlined" color="primary" append-icon="mdi-chevron-right" @click="emit('navigate', 'next')">
                    Semana siguiente
                </v-btn>
            </div>
            <div class="text-title-medium font-weight-bold">
                {{ formatDay(calendar.start_date) }} – {{ formatDay(lastDay) }}
            </div>
        </div>

        <div v-if="spaces.length === 0" class="d-flex flex-column align-center justify-center pa-8">
            <v-icon icon="mdi-party-popper" size="48" color="medium-emphasis" class="mb-3" />
            <h2 class="text-title-large font-weight-bold mb-2">Aún no tienes espacios</h2>
            <p class="text-body-large text-medium-emphasis">Crea salones, jardines o espacios para eventos.</p>
        </div>

        <v-card v-else variant="flat" border class="rack-scroll">
            <div class="rack" :style="gridStyle" role="table" aria-label="Calendario de eventos">
                <div class="rack-row rack-header" role="row">
                    <div class="rack-label rack-label--header text-title-small font-weight-bold" role="columnheader">
                        Espacio
                    </div>
                    <div
                        v-for="day in days"
                        :key="day.date"
                        class="rack-day-head"
                        :class="{ 'is-today': day.isToday, 'is-weekend': day.isWeekend }"
                        :style="{ gridColumn: `${day.index * 2 + 2} / span 2` }"
                        role="columnheader"
                        :aria-label="day.isToday ? `Hoy, ${formatDay(day.date)}` : formatDay(day.date)"
                    >
                        <span class="rack-day-head__weekday">{{ day.weekday }}</span>
                        <strong class="rack-day-head__number">{{ day.dayNumber }}</strong>
                        <span class="rack-day-head__month">{{ day.month }}</span>
                    </div>
                </div>

                <div v-for="space in spaces" :key="space.id" class="rack-row" role="row">
                    <div class="rack-label" role="rowheader">
                        <strong class="text-title-medium">{{ space.name }}</strong>
                        <span class="text-body-medium text-medium-emphasis rack-label__type">
                            {{ space.spaceTypeName }}
                        </span>
                    </div>

                    <div
                        v-for="day in days"
                        :key="day.date"
                        class="rack-cell"
                        :class="{ 'is-today': day.isToday, 'is-weekend': day.isWeekend }"
                        :style="{ gridColumn: `${day.index * 2 + 2} / span 2` }"
                    >
                        <button
                            v-for="booking in getBookingsForCell(space.id, day.date)"
                            :key="booking.id"
                            type="button"
                            class="event-chip text-white"
                            :class="`bg-${booking.status_color}`"
                            :title="eventLabel(booking)"
                            :aria-label="eventLabel(booking)"
                            @click="openDetail(booking)"
                        >
                            <span class="event-chip__time">{{ booking.start_time }}–{{ booking.end_time }}</span>
                            <span class="event-chip__name">{{ booking.event_name }}</span>
                        </button>
                        <button
                            v-if="getBookingsForCell(space.id, day.date).length === 0"
                            type="button"
                            class="rack-cell-empty-trigger"
                            :aria-label="`Crear evento para ${space.name} el ${formatDay(day.date)}`"
                            @click="createEventForCell(space.id, day.date)"
                        />
                    </div>
                </div>
            </div>
        </v-card>

        <EventDetailDialog
            v-model="detailOpen"
            :event="detailEvent"
        />
    </div>
</template>

<style scoped>
.rack-scroll {
    overflow-x: auto;
}

.rack {
    --label-width: 150px;
    --day-width: 64px;
    min-width: calc(var(--label-width) + var(--halves) / 2 * var(--day-width));
}

.rack-row {
    display: grid;
    grid-template-columns: var(--label-width) repeat(var(--halves), minmax(calc(var(--day-width) / 2), 1fr));
    border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.rack-row:last-child {
    border-bottom: 0;
}

.rack-label {
    grid-column: 1;
    grid-row: 1;
    position: sticky;
    left: 0;
    z-index: 3;
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
    padding: 8px 12px;
    background: rgb(var(--v-theme-surface));
    border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.rack-label__type {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rack-label--header {
    flex-direction: row;
    align-items: center;
}

.rack-header {
    background: rgb(var(--v-theme-surface-variant));
}

.rack-header .rack-label {
    background: rgb(var(--v-theme-surface-variant));
}

.rack-day-head {
    grid-row: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 6px 0;
    line-height: 1.2;
    border-left: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.rack-day-head__weekday,
.rack-day-head__month {
    font-size: 0.75rem;
    text-transform: uppercase;
}

.rack-day-head__number {
    font-size: 1.125rem;
}

.rack-day-head.is-today {
    background: rgb(var(--v-theme-primary));
    color: rgb(var(--v-theme-on-primary));
}

.rack-cell {
    grid-row: 1;
    min-height: 60px;
    padding: 4px 2px;
    display: flex;
    flex-direction: column;
    gap: 3px;
    align-content: flex-start;
    overflow-y: auto;
    border-left: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    position: relative;
}

.rack-cell.is-weekend {
    background: rgba(var(--v-theme-surface-variant), 0.5);
}

.rack-cell.is-today {
    background: rgba(var(--v-theme-primary), 0.1);
}

.event-chip {
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
    padding: 2px 6px;
    overflow: hidden;
    text-align: left;
    cursor: pointer;
    border: 0;
    border-radius: 6px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
    font-size: 0.75rem;
    font-weight: 600;
    position: relative;
    z-index: 2;
}

.event-chip:hover,
.event-chip:focus-visible {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(0, 0, 0, 0.3);
    outline: 2px solid rgb(var(--v-theme-on-surface));
    outline-offset: 1px;
}

.event-chip__time {
    font-size: 0.65rem;
    opacity: 0.95;
}

.event-chip__name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rack-cell-empty-trigger {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border: 0;
    background: transparent;
    cursor: pointer;
    padding: 0;
    z-index: 1;
}

.rack-cell-empty-trigger:hover,
.rack-cell-empty-trigger:focus-visible {
    background: rgba(var(--v-theme-primary), 0.08);
    outline: 2px dashed rgb(var(--v-theme-primary));
    outline-offset: -1px;
}

@media (prefers-reduced-motion: reduce) {
    .event-chip {
        transition: none;
    }
}
</style>
