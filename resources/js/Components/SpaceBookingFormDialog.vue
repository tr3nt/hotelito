<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';
import { getJson } from '../utils/http';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new event; an object edits it.
    booking: { type: Object, default: null },
    spaces: { type: Array, required: true },
    today: { type: String, required: true },
    initialSpaceId: { type: Number, default: null },
    initialEventDate: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);
const { smAndUp } = useDisplay();

const form = useForm({
    space_id: null,
    event_name: '',
    event_date: '',
    start_time: '',
    end_time: '',
    guest_id: null,
    client_name: '',
    client_phone: '',
    client_email: '',
    guests_count: '',
    total_amount: '',
    notes: '',
});

const isEditing = computed(() => props.booking !== null);

// Inactive spaces are not offered for a new event, but an event keeps the one it already has.
const spaceItems = computed(() =>
    props.spaces
        .filter((space) => space.is_active || space.id === props.booking?.space_id)
        .map((space) => ({
            title: space.is_active ? space.name : `${space.name} (inactivo)`,
            subtitle: `${space.space_type_name} · hasta ${space.capacity} personas · ${formatMoney(space.base_price)} ${space.pricing_unit}`,
            value: space.id,
        })),
);

const selectedSpace = computed(() => props.spaces.find((space) => space.id === form.space_id) ?? null);

// The price is suggested from the space; the person can type another one (a negotiated price, extras).
const totalEdited = ref(false);

function minutesOf(time) {
    const [hours, minutes] = time.split(':').map(Number);

    return hours * 60 + minutes;
}

const hours = computed(() => {
    if (!form.start_time || !form.end_time) {
        return null;
    }

    const minutes = minutesOf(form.end_time) - minutesOf(form.start_time);

    return minutes > 0 ? minutes / 60 : null;
});

const suggestedTotal = computed(() => {
    const space = selectedSpace.value;

    if (space === null) {
        return null;
    }

    if (space.pricing_type !== 'per_hour') {
        return space.base_price;
    }

    return hours.value === null ? null : Math.round(space.base_price * hours.value * 100) / 100;
});

const suggestionHint = computed(() => {
    if (suggestedTotal.value === null || selectedSpace.value === null) {
        return 'Elige el espacio y el horario para sugerirte un precio.';
    }

    const space = selectedSpace.value;
    const detail = space.pricing_type === 'per_hour'
        ? `${formatMoney(space.base_price)} por hora × ${hours.value} h`
        : `${formatMoney(space.base_price)} ${space.pricing_unit}`;

    return `Precio sugerido: ${formatMoney(suggestedTotal.value)} (${detail}). Puedes cambiarlo si negociaste otro o hay extras.`;
});

watch(suggestedTotal, (suggested) => {
    if (suggested !== null && !totalEdited.value) {
        form.total_amount = suggested;
    }
});

function useSuggestedTotal() {
    if (suggestedTotal.value !== null) {
        form.total_amount = suggestedTotal.value;
        totalEdited.value = false;
    }
}

// Guest autocomplete, backed by /app/guests/search. Linking a guest fills in the client's data.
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

        if (selectedGuest.value === null) {
            return;
        }

        form.client_name = form.client_name || selectedGuest.value.full_name;
        form.client_phone = form.client_phone || selectedGuest.value.phone || '';
        form.client_email = form.client_email || selectedGuest.value.email || '';
    },
);

onBeforeUnmount(() => clearTimeout(guestTimer));

const capacityHint = computed(() =>
    selectedSpace.value ? `Capacidad del espacio: ${selectedSpace.value.capacity} personas` : 'Opcional',
);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        const booking = props.booking;

        form.clearErrors();
        
        // For new events, use initial values from prefill if provided
        const prefillSpaceId = booking?.space_id ?? props.initialSpaceId ?? (spaceItems.value.length === 1 ? spaceItems.value[0].value : null);
        const prefillEventDate = booking?.event_date ?? props.initialEventDate ?? props.today;

        form.defaults({
            space_id: prefillSpaceId,
            event_name: booking?.event_name ?? '',
            event_date: prefillEventDate,
            start_time: booking?.start_time ?? '',
            end_time: booking?.end_time ?? '',
            guest_id: booking?.guest_id ?? null,
            client_name: booking?.client_name ?? '',
            client_phone: booking?.client_phone ?? '',
            client_email: booking?.client_email ?? '',
            guests_count: booking?.guests_count ?? '',
            total_amount: booking?.total_amount ?? '',
            notes: booking?.notes ?? '',
        });
        form.reset();

        // An event that already has a total keeps it until the person asks for the suggestion again.
        totalEdited.value = booking !== null;
        selectedGuest.value = booking?.guest_id ? { id: booking.guest_id, full_name: booking.guest_name ?? booking.client_name } : null;
        guestResults.value = selectedGuest.value ? [selectedGuest.value] : [];
        guestSearch.value = selectedGuest.value?.full_name ?? '';

        if (booking === null && suggestedTotal.value !== null) {
            form.total_amount = suggestedTotal.value;
        }
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    const options = { preserveScroll: true, onSuccess: close };

    if (isEditing.value) {
        form.put(`/app/space-bookings/${props.booking.id}`, options);
    } else {
        form.post('/app/space-bookings', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="760"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar evento' : 'Nuevo evento' }}
            </v-card-title>
            <v-card-text class="px-6 pt-4">
                <v-form id="space-booking-form" @submit.prevent="submit">
                    <h3 class="text-title-medium font-weight-bold mb-3">
                        <v-icon icon="mdi-calendar-star" color="primary" class="mr-1" /> El evento
                    </h3>
                    <v-text-field
                        v-model="form.event_name"
                        label="Nombre del evento"
                        placeholder="Por ejemplo: Boda Familia López"
                        :error-messages="form.errors.event_name"
                        autocomplete="off"
                        class="mb-2"
                    />
                    <v-select
                        v-model="form.space_id"
                        :items="spaceItems"
                        label="Espacio"
                        no-data-text="No hay espacios activos."
                        :error-messages="form.errors.space_id"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :subtitle="item.subtitle" />
                        </template>
                    </v-select>
                    <v-row dense>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.event_date"
                                label="Fecha"
                                type="date"
                                :error-messages="form.errors.event_date"
                            />
                        </v-col>
                        <v-col cols="6" sm="3">
                            <v-text-field
                                v-model="form.start_time"
                                label="Hora de inicio"
                                type="time"
                                :error-messages="form.errors.start_time"
                            />
                        </v-col>
                        <v-col cols="6" sm="4">
                            <v-text-field
                                v-model="form.end_time"
                                label="Hora de fin"
                                type="time"
                                :error-messages="form.errors.end_time"
                            />
                        </v-col>
                    </v-row>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-account-outline" color="primary" class="mr-1" /> El cliente
                    </h3>
                    <v-autocomplete
                        v-model="form.guest_id"
                        v-model:search="guestSearch"
                        :items="guestItems"
                        item-title="full_name"
                        item-value="id"
                        label="Vincular un huésped (opcional)"
                        variant="outlined"
                        placeholder="Escribe nombre, teléfono o correo"
                        no-filter
                        clearable
                        :loading="loadingGuests"
                        no-data-text="No encontramos huéspedes. Puedes escribir los datos del cliente abajo."
                        :error-messages="form.errors.guest_id"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :subtitle="[item.phone, item.email].filter(Boolean).join(' · ')">
                                <template v-if="item.is_vip" #append>
                                    <v-chip color="accent" variant="flat" size="x-small" prepend-icon="mdi-star">VIP</v-chip>
                                </template>
                            </v-list-item>
                        </template>
                    </v-autocomplete>
                    <v-text-field
                        v-model="form.client_name"
                        label="Nombre del cliente"
                        :error-messages="form.errors.client_name"
                        autocomplete="off"
                        class="mb-2"
                    />
                    <v-row dense>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.client_phone"
                                label="Teléfono (opcional)"
                                type="tel"
                                inputmode="tel"
                                placeholder="55 1234 5678"
                                :error-messages="form.errors.client_phone"
                            />
                        </v-col>
                        <v-col cols="12" sm="7">
                            <v-text-field
                                v-model="form.client_email"
                                label="Correo electrónico (opcional)"
                                type="email"
                                inputmode="email"
                                placeholder="nombre@correo.com"
                                :error-messages="form.errors.client_email"
                            />
                        </v-col>
                    </v-row>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-cash-multiple" color="primary" class="mr-1" /> Invitados y precio
                    </h3>
                    <v-row dense>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.guests_count"
                                label="Número de invitados"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                :hint="capacityHint"
                                persistent-hint
                                :error-messages="form.errors.guests_count"
                            />
                        </v-col>
                        <v-col cols="12" sm="7">
                            <v-text-field
                                v-model="form.total_amount"
                                label="Total del evento"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.01"
                                prefix="$"
                                suffix="MXN"
                                :error-messages="form.errors.total_amount"
                                @update:model-value="totalEdited = true"
                            />
                        </v-col>
                    </v-row>
                    <div class="d-flex flex-wrap align-center ga-2 mt-1 mb-2">
                        <span class="text-body-medium text-medium-emphasis flex-grow-1">{{ suggestionHint }}</span>
                        <v-btn
                            v-if="totalEdited && suggestedTotal !== null && Number(form.total_amount) !== suggestedTotal"
                            variant="tonal"
                            color="secondary"
                            size="small"
                            prepend-icon="mdi-auto-fix"
                            @click="useSuggestedTotal"
                        >
                            Usar el sugerido
                        </v-btn>
                    </div>
                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        placeholder="Por ejemplo: montaje desde las 10 am, menú vegetariano para 5"
                        rows="2"
                        auto-grow
                        :error-messages="form.errors.notes"
                    />
                </v-form>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn type="submit" form="space-booking-form" color="primary" variant="flat" size="large" :loading="form.processing">
                    {{ isEditing ? 'Guardar cambios' : 'Registrar evento' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
