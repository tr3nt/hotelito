<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new season; an object edits it.
    seasonalRate: { type: Object, default: null },
    roomTypes: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    name: '',
    room_type_id: null,
    start_date: '',
    end_date: '',
    type: 'percentage',
    value: '',
    is_active: true,
});

const isEditing = computed(() => props.seasonalRate !== null);
const isPercentage = computed(() => form.type === 'percentage');

const roomTypeItems = computed(() => [
    { title: 'Todo el hotel', value: null },
    ...props.roomTypes.map((roomType) => ({ title: roomType.name, value: roomType.id })),
]);

const selectedRoomType = computed(() => props.roomTypes.find((roomType) => roomType.id === form.room_type_id) ?? null);

const typeItems = computed(() => [
    { title: 'Porcentaje sobre tarifa base', value: 'percentage', disabled: false },
    {
        title: 'Precio fijo por noche (MXN)',
        value: 'fixed_price',
        disabled: form.room_type_id === null,
        subtitle: form.room_type_id === null ? 'Elige un tipo de habitación para usarlo' : undefined,
    },
]);

// Whole hotel can only use a percentage: a single fixed price would not fit a standard room and a suite.
watch(
    () => form.room_type_id,
    (roomTypeId) => {
        if (roomTypeId === null && form.type === 'fixed_price') {
            form.type = 'percentage';
            form.value = '';
        }
    },
);

watch(
    () => form.type,
    (type, previous) => {
        if (previous !== undefined && type !== previous) {
            form.value = '';
            form.clearErrors('value');
        }
    },
);

// A live example so nobody has to do the math: "+40%" over the room type's base price.
const example = computed(() => {
    const value = Number(form.value);

    if (!isPercentage.value || form.value === '' || Number.isNaN(value) || selectedRoomType.value === null) {
        return null;
    }

    const rate = Math.max(0, Math.round(selectedRoomType.value.base_price * (1 + value / 100) * 100) / 100);

    return `${selectedRoomType.value.name}: ${formatMoney(selectedRoomType.value.base_price)} pasa a ${formatMoney(rate)} por noche.`;
});

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            name: props.seasonalRate?.name ?? '',
            room_type_id: props.seasonalRate?.room_type_id ?? null,
            start_date: props.seasonalRate?.start_date ?? '',
            end_date: props.seasonalRate?.end_date ?? '',
            type: props.seasonalRate?.type ?? 'percentage',
            value: props.seasonalRate ? String(props.seasonalRate.value) : '',
            is_active: props.seasonalRate?.is_active ?? true,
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
        form.put(`/app/seasonal-rates/${props.seasonalRate.id}`, options);
    } else {
        form.post('/app/seasonal-rates', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="640"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar temporada' : 'Nueva temporada' }}
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Cambia el precio de las noches que caen entre estas fechas. Las demás noches siguen con la tarifa base.
            </v-card-subtitle>
            <v-card-text class="px-6 pt-4">
                <v-form id="seasonal-rate-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.name"
                        label="Nombre de la temporada"
                        placeholder="Por ejemplo: Día de Muertos"
                        :error-messages="form.errors.name"
                        autocomplete="off"
                        class="mb-2"
                    />
                    <v-row>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.start_date"
                                label="Desde (inclusive)"
                                type="date"
                                :error-messages="form.errors.start_date"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.end_date"
                                label="Hasta (inclusive)"
                                type="date"
                                :min="form.start_date || undefined"
                                :error-messages="form.errors.end_date"
                            />
                        </v-col>
                    </v-row>
                    <v-select
                        v-model="form.room_type_id"
                        :items="roomTypeItems"
                        label="¿A qué habitaciones aplica?"
                        :error-messages="form.errors.room_type_id"
                        class="mb-2"
                    />
                    <v-select
                        v-model="form.type"
                        :items="typeItems"
                        item-props
                        label="¿Cómo se calcula el precio?"
                        :error-messages="form.errors.type"
                        class="mb-2"
                    />
                    <v-alert
                        v-if="form.room_type_id === null"
                        type="info"
                        variant="tonal"
                        density="comfortable"
                        class="mb-4"
                    >
                        Para todo el hotel solo se puede usar un porcentaje. Si quieres un precio fijo, elige primero un tipo de habitación.
                    </v-alert>
                    <v-text-field
                        v-model="form.value"
                        :label="isPercentage ? 'Porcentaje de ajuste' : 'Precio por noche'"
                        type="number"
                        inputmode="decimal"
                        step="0.01"
                        :prefix="isPercentage ? undefined : '$'"
                        :suffix="isPercentage ? '%' : 'MXN'"
                        :hint="isPercentage
                            ? 'Un número positivo sube el precio (40 es +40%) y uno negativo lo baja (-15 es -15%).'
                            : 'Cada noche de la temporada costará exactamente este precio.'"
                        persistent-hint
                        :error-messages="form.errors.value"
                    />
                    <p v-if="example" class="text-body-large text-secondary font-weight-bold mt-3" aria-live="polite">
                        {{ example }}
                    </p>
                    <v-switch
                        v-model="form.is_active"
                        color="secondary"
                        label="Temporada activa"
                        hint="Si la desactivas, deja de aplicarse a las reservas nuevas."
                        persistent-hint
                        class="mt-2"
                        :error-messages="form.errors.is_active"
                    />
                </v-form>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="seasonal-rate-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Crear temporada' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
