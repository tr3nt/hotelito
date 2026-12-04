<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new space type; an object edits it.
    spaceType: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);
const { smAndUp } = useDisplay();

const form = useForm({
    name: '',
    description: '',
    is_active: true,
});

const isEditing = computed(() => props.spaceType !== null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            name: props.spaceType?.name ?? '',
            description: props.spaceType?.description ?? '',
            is_active: props.spaceType?.is_active ?? true,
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
        form.put(`/app/space-types/${props.spaceType.id}`, options);
    } else {
        form.post('/app/space-types', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="560"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar tipo de espacio' : 'Nuevo tipo de espacio' }}
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Agrupa los lugares que rentas para eventos, por ejemplo salones, jardines o el restaurante.
            </v-card-subtitle>
            <v-card-text class="px-6 pt-4">
                <v-form id="space-type-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.name"
                        label="Nombre"
                        placeholder="Por ejemplo: Salón de fiestas"
                        :error-messages="form.errors.name"
                        autocomplete="off"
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
                        hint="Si lo desactivas, ya no lo ofrecerás para nuevos espacios."
                        persistent-hint
                        :error-messages="form.errors.is_active"
                    />
                </v-form>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn type="submit" form="space-type-form" color="primary" variant="flat" size="large" :loading="form.processing">
                    {{ isEditing ? 'Guardar cambios' : 'Crear tipo' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
