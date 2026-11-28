<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null records a new expense; an object edits it.
    expense: { type: Object, default: null },
    categories: { type: Array, required: true },
    methods: { type: Array, required: true },
    today: { type: String, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    category: null,
    method: 'cash',
    description: '',
    amount: '',
    expense_date: '',
    reference: '',
    notes: '',
});

const isEditing = computed(() => props.expense !== null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            category: props.expense?.category ?? null,
            method: props.expense?.method ?? 'cash',
            description: props.expense?.description ?? '',
            amount: props.expense ? String(props.expense.amount) : '',
            expense_date: props.expense?.expense_date ?? props.today,
            reference: props.expense?.reference ?? '',
            notes: props.expense?.notes ?? '',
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
        form.put(`/app/expenses/${props.expense.id}`, options);
    } else {
        form.post('/app/expenses', options);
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
                {{ isEditing ? 'Editar gasto' : 'Registrar gasto' }}
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Anota lo que gasta el hotel para operar. Se resta en tu balance del mes.
            </v-card-subtitle>
            <v-card-text class="px-6 pt-4">
                <v-form id="expense-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.description"
                        label="¿Qué se pagó?"
                        placeholder="Por ejemplo: Recibo CFE noviembre"
                        maxlength="150"
                        :error-messages="form.errors.description"
                        autocomplete="off"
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
                            <v-list-item v-bind="itemProps" :prepend-icon="item.raw.icon" />
                        </template>
                    </v-select>
                    <v-row>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.amount"
                                label="Monto"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.01"
                                prefix="$"
                                suffix="MXN"
                                :error-messages="form.errors.amount"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.expense_date"
                                label="Fecha del gasto"
                                type="date"
                                :max="today"
                                :error-messages="form.errors.expense_date"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.method"
                                :items="methods"
                                item-title="label"
                                item-value="value"
                                label="¿Cómo se pagó?"
                                :error-messages="form.errors.method"
                            >
                                <template #item="{ props: itemProps, item }">
                                    <v-list-item v-bind="itemProps" :prepend-icon="item.raw.icon" />
                                </template>
                            </v-select>
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.reference"
                                label="Folio o referencia (opcional)"
                                placeholder="Recibo, factura o transferencia"
                                maxlength="100"
                                :error-messages="form.errors.reference"
                                autocomplete="off"
                            />
                        </v-col>
                    </v-row>
                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        rows="2"
                        auto-grow
                        :error-messages="form.errors.notes"
                    />
                </v-form>
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="expense-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Registrar gasto' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
