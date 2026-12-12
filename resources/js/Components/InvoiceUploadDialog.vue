<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { useNotificationStore } from '../Stores/notification';
import { postFormJson } from '../utils/http';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // 'income' (issued by the hotel) or 'expense' (received from a supplier).
    type: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue', 'saved']);

const MAX_SIZE_MB = 2;

const { smAndUp } = useDisplay();
const notifications = useNotificationStore();

const file = ref(null);
const notes = ref('');
const errors = ref({});
const saving = ref(false);

const isIncome = computed(() => props.type === 'income');
const clientError = computed(() => {
    if (file.value && file.value.size > MAX_SIZE_MB * 1024 * 1024) {
        return `El archivo pesa demasiado. El XML de una factura debe pesar máximo ${MAX_SIZE_MB} MB.`;
    }

    return undefined;
});

// Every time the dialog opens it starts clean.
watch(
    () => props.modelValue,
    (open) => {
        if (open) {
            file.value = null;
            notes.value = '';
            errors.value = {};
        }
    },
);

async function save() {
    saving.value = true;
    errors.value = {};

    const form = new FormData();
    form.append('xml', file.value);
    form.append('type', props.type);

    if (notes.value.trim() !== '') {
        form.append('notes', notes.value.trim());
    }

    try {
        const response = await postFormJson('/app/invoices', form);

        notifications.success(response.message);
        emit('saved');
        emit('update:modelValue', false);
    } catch (error) {
        if (error.status === 422) {
            errors.value = error.payload?.errors ?? {};
        } else {
            notifications.error(`No pudimos guardar la factura (${error.status ? `error ${error.status}` : 'sin conexión con el servidor'}). Inténtalo de nuevo.`);
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="560"
        :fullscreen="!smAndUp"
        :persistent="saving"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isIncome ? 'Subir XML de ingreso' : 'Subir XML de egreso' }}
            </v-card-title>
            <v-card-text class="px-6 pt-4">
                <p class="text-body-large text-medium-emphasis mb-4">
                    {{ isIncome
                        ? 'Factura que tu hotel expidió a un cliente. Guardamos el XML tal como lo recibes, sin modificarlo.'
                        : 'Factura que te expidió un proveedor por una compra, insumos o un gasto. Guardamos el XML tal como lo recibes, sin modificarlo.' }}
                </p>
                <v-file-input
                    v-model="file"
                    label="Archivo XML"
                    accept=".xml,text/xml,application/xml"
                    prepend-icon=""
                    prepend-inner-icon="mdi-file-code-outline"
                    show-size
                    clearable
                    :hint="`Máximo ${MAX_SIZE_MB} MB. Debe ser un CFDI 3.3 o 4.0 ya timbrado.`"
                    persistent-hint
                    :error-messages="clientError ?? errors.xml"
                    class="mb-4"
                />
                <v-text-field
                    v-model="notes"
                    label="Nota (opcional)"
                    :placeholder="isIncome ? 'Por ejemplo: evento de la familia López' : 'Por ejemplo: compra de blancos y toallas'"
                    counter="300"
                    maxlength="300"
                    :error-messages="errors.notes"
                />
            </v-card-text>
            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="saving" @click="emit('update:modelValue', false)">Cancelar</v-btn>
                <v-btn
                    color="primary"
                    variant="flat"
                    size="large"
                    prepend-icon="mdi-content-save-outline"
                    :loading="saving"
                    :disabled="!file || !!clientError"
                    @click="save"
                >
                    Guardar factura
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
