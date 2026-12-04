<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new space; an object edits it.
    space: { type: Object, default: null },
    spaceTypes: { type: Array, required: true },
    pricingTypes: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);
const { smAndUp } = useDisplay();

const form = useForm({
    space_type_id: null,
    name: '',
    capacity: '',
    pricing_type: 'per_event',
    base_price: '',
    description: '',
    is_active: true,
});

const isEditing = computed(() => props.space !== null);

// Inactive types are not offered for a new space, but a space keeps the one it already has.
const typeItems = computed(() =>
    props.spaceTypes
        .filter((type) => type.is_active || type.id === props.space?.space_type_id)
        .map((type) => ({ title: type.is_active ? type.name : `${type.name} (inactivo)`, value: type.id })),
);

const selectedPricing = computed(() => props.pricingTypes.find((type) => type.value === form.pricing_type) ?? null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            space_type_id: props.space?.space_type_id ?? (typeItems.value.length === 1 ? typeItems.value[0].value : null),
            name: props.space?.name ?? '',
            capacity: props.space?.capacity ?? '',
            pricing_type: props.space?.pricing_type ?? 'per_event',
            base_price: props.space?.base_price ?? '',
            description: props.space?.description ?? '',
            is_active: props.space?.is_active ?? true,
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
        form.put(`/app/spaces/${props.space.id}`, options);
    } else {
        form.post('/app/spaces', options);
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
                {{ isEditing ? 'Editar espacio' : 'Nuevo espacio' }}
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Un lugar de tu hotel que puedes rentar para bodas, fiestas o comidas privadas.
            </v-card-subtitle>
            <v-card-text class="px-6 pt-4">
                <v-form id="space-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.name"
                        label="Nombre"
                        placeholder="Por ejemplo: Jardín Los Arcos"
                        :error-messages="form.errors.name"
                        autocomplete="off"
                        class="mb-2"
                    />
                    <v-select
                        v-model="form.space_type_id"
                        :items="typeItems"
                        label="Tipo de espacio"
                        no-data-text="Primero crea un tipo de espacio."
                        :error-messages="form.errors.space_type_id"
                        class="mb-2"
                    />
                    <v-row>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.capacity"
                                label="Capacidad"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                suffix="personas"
                                :error-messages="form.errors.capacity"
                            />
                        </v-col>
                        <v-col cols="12" sm="7">
                            <v-select
                                v-model="form.pricing_type"
                                :items="pricingTypes"
                                item-title="label"
                                item-value="value"
                                label="¿Cómo se cobra?"
                                :error-messages="form.errors.pricing_type"
                            />
                        </v-col>
                    </v-row>
                    <v-text-field
                        v-model="form.base_price"
                        :label="`Precio base ${selectedPricing?.unit ?? ''}`.trim()"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        step="0.01"
                        prefix="$"
                        suffix="MXN"
                        :error-messages="form.errors.base_price"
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
                        label="Espacio activo"
                        hint="Si lo desactivas, ya no se podrán registrar eventos nuevos en él."
                        persistent-hint
                        :error-messages="form.errors.is_active"
                    />
                </v-form>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn type="submit" form="space-form" color="primary" variant="flat" size="large" :loading="form.processing">
                    {{ isEditing ? 'Guardar cambios' : 'Crear espacio' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
