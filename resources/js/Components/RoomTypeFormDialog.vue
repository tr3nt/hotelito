<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new room type; an object edits it.
    roomType: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    name: '',
    description: '',
    base_price: '',
    max_guests: 2,
    bed_configuration: '',
    is_active: true,
});

const isEditing = computed(() => props.roomType !== null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            name: props.roomType?.name ?? '',
            description: props.roomType?.description ?? '',
            base_price: props.roomType?.base_price ?? '',
            max_guests: props.roomType?.max_guests ?? 2,
            bed_configuration: props.roomType?.bed_configuration ?? '',
            is_active: props.roomType?.is_active ?? true,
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
        form.put(`/app/room-types/${props.roomType.id}`, options);
    } else {
        form.post('/app/room-types', options);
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
                {{ isEditing ? 'Editar tipo de habitación' : 'Nuevo tipo de habitación' }}
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Agrupa habitaciones parecidas para que compartan tarifa y capacidad.
            </v-card-subtitle>

            <v-card-text class="px-6 pt-4">
                <v-form id="room-type-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.name"
                        label="Nombre"
                        placeholder="Por ejemplo: Suite Bugambilia"
                        :error-messages="form.errors.name"
                        autocomplete="off"
                        class="mb-2"
                    />
                    <v-row>
                        <v-col cols="12" sm="7">
                            <v-text-field
                                v-model="form.base_price"
                                label="Tarifa base por noche"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.01"
                                prefix="$"
                                suffix="MXN"
                                :error-messages="form.errors.base_price"
                            />
                        </v-col>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.max_guests"
                                label="Máximo de personas"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                max="20"
                                :error-messages="form.errors.max_guests"
                            />
                        </v-col>
                    </v-row>
                    <v-text-field
                        v-model="form.bed_configuration"
                        label="Camas (opcional)"
                        placeholder="Por ejemplo: 1 cama King"
                        :error-messages="form.errors.bed_configuration"
                        class="mb-2"
                    />
                    <v-textarea
                        v-model="form.description"
                        label="Descripción (opcional)"
                        rows="3"
                        auto-grow
                        :error-messages="form.errors.description"
                    />
                    <v-switch
                        v-model="form.is_active"
                        color="secondary"
                        label="Tipo activo"
                        hint="Si lo desactivas, ya no lo ofrecerás para nuevas habitaciones."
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
                    form="room-type-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Crear tipo' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
