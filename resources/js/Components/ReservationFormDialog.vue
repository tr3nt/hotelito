<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { addDays, diffDays, isValidStay } from '../utils/dates';
import { formatMoney, formatNightlyRate } from '../utils/format';
import { getJson } from '../utils/http';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new reservation; an object edits it.
    reservation: { type: Object, default: null },
    // Optional room and check-in date chosen by clicking an empty calendar cell.
    prefill: { type: Object, default: null },
    sources: { type: Array, required: true },
    paymentMethods: { type: Array, required: true },
    today: { type: String, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    guest_id: null,
    room_id: null,
    check_in_date: '',
    check_out_date: '',
    adults: 2,
    children: 0,
    nightly_rate: '',
    paid_amount: '',
    payment_method: 'cash',
    source: 'direct',
    notes: '',
});

const isEditing = computed(() => props.reservation !== null);

// Rooms that are free for the chosen dates.
const availableRooms = ref([]);
const loadingRooms = ref(false);
let roomsRequest = 0;

const roomItems = computed(() =>
    availableRooms.value.map((room) => ({
        title: `${room.name} · ${room.room_type_name}`,
        subtitle: `${formatNightlyRate(room.average_nightly_rate ?? room.base_price)}${room.has_seasonal_rates ? ` · ${room.applied_seasons.join(', ')}` : ''}`,
        value: room.id,
    })),
);

const selectedRoom = computed(() => availableRooms.value.find((room) => room.id === form.room_id) ?? null);

async function refreshAvailableRooms() {
    if (!isValidStay(form.check_in_date, form.check_out_date)) {
        availableRooms.value = [];
        return;
    }

    const request = ++roomsRequest;
    loadingRooms.value = true;

    try {
        const rooms = await getJson('/app/reservations/available-rooms', {
            check_in_date: form.check_in_date,
            check_out_date: form.check_out_date,
            ignore_reservation_id: props.reservation?.id,
        });

        // Ignore answers of older requests that arrive late.
        if (request !== roomsRequest) {
            return;
        }

        availableRooms.value = rooms;

        const chosen = rooms.find((room) => room.id === form.room_id);

        if (!chosen) {
            form.room_id = null;
        } else {
            followCalculatedRate(chosen);
        }
    } catch {
        if (request === roomsRequest) {
            availableRooms.value = [];
        }
    } finally {
        if (request === roomsRequest) {
            loadingRooms.value = false;
        }
    }
}

// The rate calculated for the stay (seasonal rates included) is suggested in the field. Typing a different
// number is a manual price: only then the server prices every night at that rate.
const lastCalculatedRate = ref('');

function sameAmount(a, b) {
    return Math.abs((Number(a) || 0) - (Number(b) || 0)) < 0.005;
}

const isManualRate = computed(
    () => form.nightly_rate !== '' && form.nightly_rate !== null && !sameAmount(form.nightly_rate, lastCalculatedRate.value),
);

// While editing, a stay whose room and dates did not change keeps the amounts it already has.
const stayChanged = computed(
    () => !isEditing.value
        || form.room_id !== props.reservation.room_id
        || form.check_in_date !== props.reservation.check_in_date
        || form.check_out_date !== props.reservation.check_out_date,
);

function setCalculatedRate(room) {
    lastCalculatedRate.value = String(room.average_nightly_rate);
    form.nightly_rate = lastCalculatedRate.value;
}

// New dates or prices arrived: update the suggestion unless the receptionist already typed a price.
function followCalculatedRate(room) {
    if (!stayChanged.value || isManualRate.value) {
        return;
    }
    setCalculatedRate(room);
}

// Choosing another room suggests its own calculated rate, which can still be edited.
function onRoomChange(roomId) {
    const room = availableRooms.value.find((item) => item.id === roomId);
    if (room) {
        setCalculatedRate(room);
    }
}

watch(
    () => form.check_in_date,
    (checkIn, previous) => {
        if (!checkIn || !previous) {
            return;
        }

        // Keep the stay length when the arrival moves, and never leave check-out before check-in.
        if (!isValidStay(checkIn, form.check_out_date)) {
            form.check_out_date = addDays(checkIn, 1);
        }
    },
);

watch(() => [form.check_in_date, form.check_out_date], refreshAvailableRooms);

// Guest autocomplete, backed by /app/guests/search.
const guestSearch = ref('');
const guestResults = ref([]);
const selectedGuest = ref(null);
const loadingGuests = ref(false);
let guestTimer = null;
let guestsRequest = 0;

const guestItems = computed(() => {
    const items = [...guestResults.value];

    if (selectedGuest.value && !items.some((guest) => guest.id === selectedGuest.value.id)) {
        items.unshift(selectedGuest.value);
    }

    return items;
});

async function searchGuests(term) {
    const request = ++guestsRequest;
    loadingGuests.value = true;

    try {
        const guests = await getJson('/app/guests/search', { search: term });

        if (request === guestsRequest) {
            guestResults.value = guests;
        }
    } catch {
        if (request === guestsRequest) {
            guestResults.value = [];
        }
    } finally {
        if (request === guestsRequest) {
            loadingGuests.value = false;
        }
    }
}

watch(guestSearch, (term) => {
    clearTimeout(guestTimer);

    // The field repeats the chosen guest's name; there is nothing new to look up.
    if (selectedGuest.value && term === selectedGuest.value.full_name) {
        return;
    }

    guestTimer = setTimeout(() => searchGuests(term ?? ''), 250);
});

watch(
    () => form.guest_id,
    (guestId) => {
        selectedGuest.value = guestItems.value.find((guest) => guest.id === guestId) ?? null;
    },
);

onBeforeUnmount(() => clearTimeout(guestTimer));

// Live amounts in MXN.
const nights = computed(() => (isValidStay(form.check_in_date, form.check_out_date) ? diffDays(form.check_in_date, form.check_out_date) : 0));
// Consumptions already charged to the room stay on top of the lodging when editing.
const extrasAmount = computed(() => (isEditing.value ? Number(props.reservation.extras_amount ?? 0) : 0));
const totalAmount = computed(() => {
    if (isManualRate.value) {
        return Math.round((nights.value * (Number(form.nightly_rate) || 0) + extrasAmount.value) * 100) / 100;
    }
    if (!stayChanged.value) {
        return Number(props.reservation.total_amount);
    }
    return Math.round(((selectedRoom.value?.calculated_total ?? 0) + extrasAmount.value) * 100) / 100;
});

// Night-by-night summary of the calculated price, e.g. "2 noches × $1,282.50 (Temporada Navideña)".
const priceSummary = computed(() => {
    const groups = [];
    for (const night of selectedRoom.value?.breakdown ?? []) {
        const last = groups.at(-1);
        if (last && last.rate === night.rate && last.season_name === night.season_name) {
            last.nights += 1;
        } else {
            groups.push({ rate: night.rate, season_name: night.season_name, nights: 1 });
        }
    }
    return groups.map(
        (group) => `${group.nights} ${group.nights === 1 ? 'noche' : 'noches'} × ${formatMoney(group.rate)} (${group.season_name ?? 'tarifa base'})`,
    );
});

const showSeasonNotice = computed(
    () => Boolean(selectedRoom.value?.has_seasonal_rates) && !isManualRate.value && stayChanged.value,
);

// The server only gets a nightly rate when the receptionist typed their own; otherwise it prices the stay.
form.transform((data) => ({
    ...data,
    nightly_rate: isManualRate.value ? data.nightly_rate : null,
}));
// While editing, the paid amount comes from the reservation's payments and cannot be typed here.
const paidAmount = computed(() => (isEditing.value ? Number(props.reservation.paid_amount) : Number(form.paid_amount) || 0));
const balanceDue = computed(() => Math.round((totalAmount.value - paidAmount.value) * 100) / 100);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        const reservation = props.reservation;
        const checkIn = reservation?.check_in_date ?? props.prefill?.check_in_date ?? props.today;

        form.clearErrors();
        form.defaults({
            guest_id: reservation?.guest_id ?? null,
            room_id: reservation?.room_id ?? props.prefill?.room_id ?? null,
            check_in_date: checkIn,
            check_out_date: reservation?.check_out_date ?? addDays(checkIn, 1),
            adults: reservation?.adults ?? 2,
            children: reservation?.children ?? 0,
            nightly_rate: reservation ? String(reservation.nightly_rate) : '',
            paid_amount: '',
            payment_method: 'cash',
            source: reservation?.source ?? 'direct',
            notes: reservation?.notes ?? '',
        });
        form.reset();
        lastCalculatedRate.value = reservation ? String(reservation.nightly_rate) : '';
        selectedGuest.value = reservation?.guest ?? null;
        guestResults.value = reservation?.guest ? [reservation.guest] : [];
        guestSearch.value = reservation?.guest?.full_name ?? '';

        if (!reservation) {
            searchGuests('');
        }

        refreshAvailableRooms();
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    const options = { preserveScroll: true, onSuccess: close };

    if (isEditing.value) {
        form.put(`/app/reservations/${props.reservation.id}`, options);
    } else {
        form.post('/app/reservations', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="720"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? `Editar reserva ${reservation.code}` : 'Nueva reserva' }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-alert v-if="form.errors.status" type="error" variant="tonal" class="mb-4">
                    {{ form.errors.status }}
                </v-alert>

                <v-form id="reservation-form" @submit.prevent="submit">
                    <h3 class="text-title-medium font-weight-bold mb-3">
                        <v-icon icon="mdi-calendar-range" color="primary" class="mr-1" /> Fechas y habitación
                    </h3>
                    <v-row dense>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.check_in_date"
                                label="Entrada"
                                type="date"
                                :error-messages="form.errors.check_in_date"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.check_out_date"
                                label="Salida"
                                type="date"
                                :min="form.check_in_date ? addDays(form.check_in_date, 1) : undefined"
                                :error-messages="form.errors.check_out_date"
                            />
                        </v-col>
                        <v-col cols="12">
                            <v-select
                                v-model="form.room_id"
                                :items="roomItems"
                                label="Habitación disponible"
                                :loading="loadingRooms"
                                :no-data-text="nights > 0
                                    ? 'No hay habitaciones libres en esas fechas. Prueba con otras fechas.'
                                    : 'Elige primero las fechas de entrada y salida.'"
                                :error-messages="form.errors.room_id"
                                @update:model-value="onRoomChange"
                            >
                                <template #item="{ props: itemProps, item }">
                                    <v-list-item v-bind="itemProps" :subtitle="item.subtitle" />
                                </template>
                            </v-select>
                        </v-col>
                    </v-row>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-account-outline" color="primary" class="mr-1" /> Huésped
                    </h3>
                    <v-autocomplete
                        v-model="form.guest_id"
                        v-model:search="guestSearch"
                        :items="guestItems"
                        item-title="full_name"
                        item-value="id"
                        label="Buscar huésped"
                        placeholder="Escribe nombre, teléfono o correo"
                        no-filter
                        :loading="loadingGuests"
                        no-data-text="No encontramos huéspedes. Si es nuevo, regístralo primero en la sección Huéspedes."
                        :error-messages="form.errors.guest_id"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item
                                v-bind="itemProps"
                                :subtitle="[item.phone, item.email].filter(Boolean).join(' · ')"
                            >
                                <template v-if="item.is_vip" #append>
                                    <v-chip color="accent" variant="flat" size="x-small" prepend-icon="mdi-star">VIP</v-chip>
                                </template>
                            </v-list-item>
                        </template>
                    </v-autocomplete>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-cash-multiple" color="primary" class="mr-1" /> Personas y pagos
                    </h3>
                    <v-row dense>
                        <v-col cols="6" sm="3">
                            <v-text-field
                                v-model="form.adults"
                                label="Adultos"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                max="20"
                                :error-messages="form.errors.adults"
                            />
                        </v-col>
                        <v-col cols="6" sm="3">
                            <v-text-field
                                v-model="form.children"
                                label="Niños"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="20"
                                :error-messages="form.errors.children"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.source"
                                :items="sources"
                                item-title="label"
                                item-value="value"
                                label="¿Cómo llegó la reserva?"
                                :error-messages="form.errors.source"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.nightly_rate"
                                label="Tarifa por noche"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.01"
                                prefix="$"
                                suffix="MXN"
                                :hint="selectedRoom
                                    ? `${selectedRoom.has_seasonal_rates ? 'Promedio con tarifa de temporada. ' : ''}Tarifa base: ${formatNightlyRate(selectedRoom.base_price)}`
                                    : 'Se llena al elegir la habitación'"
                                persistent-hint
                                :error-messages="form.errors.nightly_rate"
                            />
                        </v-col>
                        <template v-if="!isEditing">
                            <v-col cols="12" sm="6">
                                <v-text-field
                                    v-model="form.paid_amount"
                                    label="Anticipo pagado"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.01"
                                    prefix="$"
                                    suffix="MXN"
                                    hint="Déjalo vacío si aún no pagan."
                                    persistent-hint
                                    :error-messages="form.errors.paid_amount"
                                />
                            </v-col>
                            <v-col v-if="paidAmount > 0" cols="12" sm="6">
                                <v-select
                                    v-model="form.payment_method"
                                    :items="paymentMethods"
                                    item-title="label"
                                    item-value="value"
                                    label="¿Cómo pagó el anticipo?"
                                    :error-messages="form.errors.payment_method"
                                />
                            </v-col>
                        </template>
                    </v-row>
                    <v-alert
                        v-if="showSeasonNotice"
                        type="info"
                        variant="tonal"
                        density="comfortable"
                        icon="mdi-calendar-star"
                        class="mt-3"
                    >
                        <strong>Incluye tarifa especial: {{ selectedRoom.applied_seasons.join(', ') }}</strong>
                        <ul class="ps-4 mt-1">
                            <li v-for="line in priceSummary" :key="line">{{ line }}</li>
                        </ul>
                        <div class="text-body-medium mt-1">Si quieres dar un precio especial, cambia la tarifa por noche.</div>
                    </v-alert>
                    <p v-else-if="isManualRate && selectedRoom" class="text-body-medium text-medium-emphasis mt-3">
                        Precio ajustado a mano. La tarifa calculada era {{ formatNightlyRate(selectedRoom.average_nightly_rate) }}
                        (total {{ formatMoney(selectedRoom.calculated_total) }}).
                    </p>
                    <v-alert v-if="isEditing" type="info" variant="tonal" density="comfortable" class="mt-3">
                        Los pagos se registran desde el detalle de la reserva.
                        Pagado hasta ahora: {{ formatMoney(paidAmount) }}.
                    </v-alert>

                    <v-card variant="tonal" color="secondary" class="pa-4 mt-4" aria-live="polite">
                        <div class="d-flex justify-space-between text-body-large">
                            <span>Noches</span>
                            <strong>{{ nights }}</strong>
                        </div>
                        <div v-if="extrasAmount > 0" class="d-flex justify-space-between text-body-large">
                            <span>Consumos y extras</span>
                            <strong>{{ formatMoney(extrasAmount) }}</strong>
                        </div>
                        <div class="d-flex justify-space-between text-body-large">
                            <span>Total</span>
                            <strong>{{ formatMoney(totalAmount) }}</strong>
                        </div>
                        <div class="d-flex justify-space-between text-body-large">
                            <span>Pagado</span>
                            <strong>{{ formatMoney(paidAmount) }}</strong>
                        </div>
                        <v-divider class="my-2" />
                        <div class="d-flex justify-space-between text-title-medium font-weight-bold">
                            <span>Saldo pendiente</span>
                            <span>{{ formatMoney(balanceDue) }}</span>
                        </div>
                        <p v-if="balanceDue < 0" class="text-body-medium text-error mt-2">
                            El anticipo es mayor al total. Revisa los montos.
                        </p>
                    </v-card>

                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        placeholder="Por ejemplo: llegan después de las 9 pm"
                        rows="2"
                        auto-grow
                        class="mt-4"
                        :error-messages="form.errors.notes"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="reservation-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Crear reserva' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
