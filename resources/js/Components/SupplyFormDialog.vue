<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null adds a new supply; an object edits it.
    supply: { type: Object, default: null },
    categories: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    name: '',
    category: 'bathroom',
    sale_price: '',
    notes: '',
    purchase_quantity: '',
    is_active: true,
});

const isEditing = computed(() => props.supply !== null);
const isMinibar = computed(() => form.category === 'minibar');

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            name: props.supply?.name ?? '',
            category: props.supply?.category ?? 'bathroom',
            sale_price: props.supply?.sale_price != null ? String(props.supply.sale_price) : '',
            notes: props.supply?.notes ?? '',
            purchase_quantity: props.supply?.purchase_quantity ?? '',
            is_active: props.supply?.is_active ?? true,
        });
        form.reset();
    },
    { immediate: true },
);

// Only minibar products have a sale price.
watch(
    () => form.category,
    (category) => {
        if (category !== 'minibar') {
            form.sale_price = '';
            form.clearErrors('sale_price');
        }
    },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    const options = { preserveScroll: true, onSuccess: close };

    if (isEditing.value) {
        form.put(`/app/supplies/${props.supply.id}`, options);
    } else {
        form.post('/app/supplies', options);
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
                {{ isEditing ? 'Editar insumo' : 'Nuevo insumo' }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-form id="supply-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.name"
                        label="Nombre"
                        placeholder="Por ejemplo: Papel higiénico"
                        autocomplete="off"
                        :error-messages="form.errors.name"
                        class="mb-2"
                    />
                    <v-select
                        v-model="form.category"
                        :items="categories"
                        item-title="label"
                        item-value="value"
                        label="Categoría"
                        :error-messages="form.errors.category"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :prepend-icon="item.icon" />
                        </template>
                    </v-select>
                    <v-text-field
                        v-if="isMinibar"
                        v-model="form.sale_price"
                        label="Precio de venta"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        step="0.01"
                        prefix="$"
                        suffix="MXN"
                        hint="Es lo que se le cobra al huésped por pieza. Sin precio, el producto no se puede cargar a la habitación."
                        persistent-hint
                        :error-messages="form.errors.sale_price"
                        class="mb-2"
                    />
                    <v-text-field
                        v-model="form.notes"
                        label="Nota (opcional)"
                        placeholder="Por ejemplo: quedan 2 paquetes en bodega"
                        counter="255"
                        maxlength="255"
                        :error-messages="form.errors.notes"
                        class="mb-2"
                    />
                    <v-text-field
                        v-model="form.purchase_quantity"
                        label="Cantidad a comprar"
                        placeholder="Ej. 2 cajas, 10 litros, 3 paquetes"
                        counter="100"
                        maxlength="100"
                        hint="Opcional. Referencia para cuando toque resurtir."
                        persistent-hint
                        :error-messages="form.errors.purchase_quantity"
                        class="mb-2"
                    />
                    <v-switch
                        v-model="form.is_active"
                        color="secondary"
                        label="Insumo activo"
                        hint="Si lo desactivas, deja de aparecer para el personal de limpieza."
                        persistent-hint
                        :error-messages="form.errors.is_active"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn type="submit" form="supply-form" color="primary" variant="flat" size="large" :loading="form.processing">
                    {{ isEditing ? 'Guardar cambios' : 'Agregar insumo' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
