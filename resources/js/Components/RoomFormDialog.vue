<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatNightlyRate } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new room; an object edits it.
    room: { type: Object, default: null },
    roomTypes: { type: Array, required: true },
    statuses: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    room_type_id: null,
    name: '',
    floor: '',
    status: 'available',
    notes: '',
    is_active: true,
});

const isEditing = computed(() => props.room !== null);

// Inactive types are not offered for new rooms, but an existing room keeps showing its own type.
const roomTypeItems = computed(() =>
    props.roomTypes
        .filter((roomType) => roomType.is_active || roomType.id === props.room?.room_type_id)
        .map((roomType) => ({
            title: roomType.is_active ? roomType.name : `${roomType.name} (inactivo)`,
            subtitle: formatNightlyRate(roomType.base_price),
            value: roomType.id,
        })),
);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            room_type_id: props.room?.room_type_id ?? (roomTypeItems.value.length === 1 ? roomTypeItems.value[0].value : null),
            name: props.room?.name ?? '',
            floor: props.room?.floor ?? '',
            status: props.room?.status ?? 'available',
            notes: props.room?.notes ?? '',
            is_active: props.room?.is_active ?? true,
        });
        form.reset();
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    const options = { preserveScroll: true, onSuccess: close };

    if (isEditing.value) {
        form.put(`/app/rooms/${props.room.id}`, options);
    } else {
        form.post('/app/rooms', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="620"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar habitación' : 'Nueva habitación' }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-form id="room-form" @submit.prevent="submit">
                    <v-row>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.name"
                                label="Número o nombre"
                                placeholder="Por ejemplo: 101 o Cabaña Copal"
                                :error-messages="form.errors.name"
                                autocomplete="off"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.floor"
                                label="Piso (opcional)"
                                placeholder="Por ejemplo: Planta baja"
                                :error-messages="form.errors.floor"
                                autocomplete="off"
                            />
                        </v-col>
                    </v-row>
                    <v-select
                        v-model="form.room_type_id"
                        :items="roomTypeItems"
                        label="Tipo de habitación"
                        :error-messages="form.errors.room_type_id"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :subtitle="item.raw.subtitle" />
                        </template>
                    </v-select>
                    <v-select
                        v-model="form.status"
                        :items="statuses"
                        item-title="label"
                        item-value="value"
                        label="Estado"
                        :error-messages="form.errors.status"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :prepend-icon="item.raw.icon" />
                        </template>
                    </v-select>
                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        placeholder="Por ejemplo: Vista al jardín, la regadera necesita revisión"
                        rows="2"
                        auto-grow
                        :error-messages="form.errors.notes"
                    />
                    <v-switch
                        v-model="form.is_active"
                        color="secondary"
                        label="Habitación activa"
                        hint="Si la desactivas, ya no cuenta en el total de habitaciones activas."
                        persistent-hint
                        :error-messages="form.errors.is_active"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="room-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Crear habitación' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
