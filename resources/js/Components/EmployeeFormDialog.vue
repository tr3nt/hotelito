<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null adds a new employee; an object edits it.
    employee: { type: Object, default: null },
    frequencies: { type: Array, required: true },
    linkableUsers: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    full_name: '',
    position: '',
    phone: '',
    pay_frequency: 'weekly',
    base_pay: '',
    hired_at: '',
    user_id: null,
    notes: '',
});

const isEditing = computed(() => props.employee !== null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            full_name: props.employee?.full_name ?? '',
            position: props.employee?.position ?? '',
            phone: props.employee?.phone ?? '',
            pay_frequency: props.employee?.pay_frequency ?? 'weekly',
            base_pay: props.employee ? String(props.employee.base_pay) : '',
            hired_at: props.employee?.hired_at ?? '',
            user_id: props.employee?.user_id ?? null,
            notes: props.employee?.notes ?? '',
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
        form.put(`/app/staff/${props.employee.id}`, options);
    } else {
        form.post('/app/staff', options);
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
                {{ isEditing ? 'Editar empleado' : 'Nuevo empleado' }}
            </v-card-title>
            <v-card-subtitle class="px-6 text-wrap">
                Una persona puede trabajar en el hotel y recibir pagos sin tener acceso al sistema.
            </v-card-subtitle>

            <v-card-text class="px-6 pt-4">
                <v-form id="employee-form" @submit.prevent="submit">
                    <v-row dense>
                        <v-col cols="12" sm="7">
                            <v-text-field
                                v-model="form.full_name"
                                label="Nombre completo"
                                autocomplete="off"
                                :error-messages="form.errors.full_name"
                            />
                        </v-col>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.position"
                                label="Puesto"
                                placeholder="Recamarera, Velador…"
                                autocomplete="off"
                                :error-messages="form.errors.position"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.phone"
                                label="Teléfono (opcional)"
                                type="tel"
                                inputmode="tel"
                                :error-messages="form.errors.phone"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.hired_at"
                                label="Fecha de ingreso (opcional)"
                                type="date"
                                :error-messages="form.errors.hired_at"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.pay_frequency"
                                :items="frequencies"
                                item-title="label"
                                item-value="value"
                                label="Se le paga"
                                :error-messages="form.errors.pay_frequency"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.base_pay"
                                label="Sueldo base"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                step="0.01"
                                prefix="$"
                                suffix="MXN"
                                hint="Lo acordado por cada periodo de pago."
                                persistent-hint
                                :error-messages="form.errors.base_pay"
                            />
                        </v-col>
                        <v-col cols="12">
                            <v-select
                                v-model="form.user_id"
                                :items="linkableUsers"
                                item-title="name"
                                item-value="id"
                                label="Cuenta de acceso al sistema (opcional)"
                                hint="Solo si esta persona también entra a Hotelito."
                                persistent-hint
                                clearable
                                :error-messages="form.errors.user_id"
                            />
                        </v-col>
                        <v-col cols="12">
                            <v-textarea
                                v-model="form.notes"
                                label="Notas (opcional)"
                                rows="2"
                                auto-grow
                                :error-messages="form.errors.notes"
                            />
                        </v-col>
                    </v-row>
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="employee-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Agregar empleado' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
