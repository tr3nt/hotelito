<script setup>
import { computed } from 'vue';
import { addDays, diffDays, formatDay, isWeekend, monthShort, weekdayShort } from '../utils/dates';

const props = defineProps({
    calendar: { type: Object, required: true },
    rooms: { type: Array, required: true },
    reservations: { type: Array, required: true },
    statuses: { type: Array, required: true },
    today: { type: String, required: true },
});

const emit = defineEmits(['navigate', 'create', 'select']);

const calendarStatuses = ['pending', 'confirmed', 'checked_in', 'checked_out'];

const legend = computed(() => props.statuses.filter((status) => calendarStatuses.includes(status.value)));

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

const reservationsByRoom = computed(() => {
    const grouped = {};

    for (const reservation of props.reservations) {
        (grouped[reservation.room_id] ??= []).push(reservation);
    }

    return grouped;
});

const gridStyle = computed(() => ({ '--halves': props.calendar.days * 2 }));

/**
 * Each day has two half columns. A stay starts in the second half of its check-in day and ends in the
 * first half of its check-out day, so a check-out and a check-in on the same day sit side by side.
 */
function barPlacement(reservation) {
    const totalDays = props.calendar.days;
    const checkInIndex = diffDays(props.calendar.start_date, reservation.check_in_date);
    const checkOutIndex = diffDays(props.calendar.start_date, reservation.check_out_date);

    const startsBefore = checkInIndex < 0;
    const endsAfter = checkOutIndex > totalDays;

    const startHalf = startsBefore ? 0 : checkInIndex * 2 + 1;
    const endHalf = endsAfter ? totalDays * 2 : checkOutIndex * 2 + 1;

    return {
        style: { gridColumn: `${startHalf + 2} / ${endHalf + 2}` },
        startsBefore,
        endsAfter,
    };
}

function barLabel(reservation) {
    return `${reservation.code}, ${reservation.guest?.full_name}, habitación ${reservation.room?.name}, `
        + `del ${formatDay(reservation.check_in_date)} al ${formatDay(reservation.check_out_date)}, ${reservation.status_label}`;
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

        <div class="d-flex flex-wrap align-center ga-4 mb-3" aria-label="Significado de los colores">
            <span v-for="status in legend" :key="status.value" class="d-inline-flex align-center ga-2 text-body-medium">
                <span class="legend-dot" :class="`bg-${status.color}`" />
                {{ status.label }}
            </span>
        </div>

        <v-card variant="flat" border class="rack-scroll">
            <div class="rack" :style="gridStyle" role="table" aria-label="Calendario de reservas">
                <div class="rack-row rack-header" role="row">
                    <div class="rack-label rack-label--header text-title-small font-weight-bold" role="columnheader">
                        Habitación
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

                <div v-for="room in rooms" :key="room.id" class="rack-row" role="row">
                    <div class="rack-label" role="rowheader">
                        <strong class="text-title-medium">{{ room.name }}</strong>
                        <span class="text-body-medium text-medium-emphasis rack-label__type">
                            {{ room.room_type?.name }}
                        </span>
                    </div>

                    <button
                        v-for="day in days"
                        :key="day.date"
                        type="button"
                        class="rack-cell"
                        :class="{ 'is-today': day.isToday, 'is-weekend': day.isWeekend }"
                        :style="{ gridColumn: `${day.index * 2 + 2} / span 2` }"
                        :aria-label="`Nueva reserva en la habitación ${room.name} el ${formatDay(day.date)}`"
                        @click="emit('create', { room_id: room.id, check_in_date: day.date })"
                    />

                    <button
                        v-for="reservation in reservationsByRoom[room.id] ?? []"
                        :key="reservation.id"
                        type="button"
                        class="rack-bar text-white"
                        :class="[
                            `bg-${reservation.status_color}`,
                            {
                                'rack-bar--cut-start': barPlacement(reservation).startsBefore,
                                'rack-bar--cut-end': barPlacement(reservation).endsAfter,
                            },
                        ]"
                        :style="barPlacement(reservation).style"
                        :title="barLabel(reservation)"
                        :aria-label="barLabel(reservation)"
                        @click="emit('select', reservation)"
                    >
                        <span class="rack-bar__name">{{ reservation.guest?.full_name }}</span>
                        <span class="rack-bar__status">{{ reservation.status_label }}</span>
                    </button>
                </div>
            </div>
        </v-card>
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
    padding: 0;
    cursor: pointer;
    background: transparent;
    border: 0;
    border-left: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    transition: background-color 0.15s ease;
}

.rack-cell.is-weekend {
    background: rgba(var(--v-theme-surface-variant), 0.5);
}

.rack-cell.is-today {
    background: rgba(var(--v-theme-primary), 0.1);
}

.rack-cell:hover,
.rack-cell:focus-visible {
    background: rgba(var(--v-theme-secondary), 0.16);
    outline: none;
}

.rack-bar {
    grid-row: 1;
    z-index: 2;
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
    margin: 8px 0;
    padding: 2px 10px;
    overflow: hidden;
    text-align: left;
    cursor: pointer;
    border: 0;
    border-radius: 10px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.rack-bar:hover,
.rack-bar:focus-visible {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(0, 0, 0, 0.3);
    outline: 2px solid rgb(var(--v-theme-on-surface));
    outline-offset: 1px;
}

.rack-bar--cut-start {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}

.rack-bar--cut-end {
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.rack-bar__name {
    overflow: hidden;
    font-size: 0.875rem;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rack-bar__status {
    overflow: hidden;
    font-size: 0.75rem;
    text-overflow: ellipsis;
    white-space: nowrap;
    opacity: 0.95;
}

.legend-dot {
    display: inline-block;
    width: 14px;
    height: 14px;
    border-radius: 4px;
}

@media (prefers-reduced-motion: reduce) {
    .rack-bar,
    .rack-cell {
        transition: none;
    }
}
</style>
