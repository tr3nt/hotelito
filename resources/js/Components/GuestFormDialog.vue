<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null creates a new guest; an object edits it.
    guest: { type: Object, default: null },
    documentTypes: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    document_type: null,
    document_number: '',
    country: 'México',
    city: '',
    notes: '',
    is_vip: false,
    rfc: '',
    business_name: '',
    fiscal_zip_code: '',
    tax_regime: '',
    cfdi_use: '',
});

const isEditing = computed(() => props.guest !== null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            first_name: props.guest?.first_name ?? '',
            last_name: props.guest?.last_name ?? '',
            email: props.guest?.email ?? '',
            phone: props.guest?.phone ?? '',
            document_type: props.guest?.document_type ?? null,
            document_number: props.guest?.document_number ?? '',
            country: props.guest?.country ?? 'México',
            city: props.guest?.city ?? '',
            notes: props.guest?.notes ?? '',
            is_vip: props.guest?.is_vip ?? false,
            rfc: props.guest?.rfc ?? '',
            business_name: props.guest?.business_name ?? '',
            fiscal_zip_code: props.guest?.fiscal_zip_code ?? '',
            tax_regime: props.guest?.tax_regime ?? '',
            cfdi_use: props.guest?.cfdi_use ?? '',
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
        form.put(`/app/guests/${props.guest.id}`, options);
    } else {
        form.post('/app/guests', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="680"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar huésped' : 'Nuevo huésped' }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-form id="guest-form" @submit.prevent="submit">
                    <h3 class="text-title-medium font-weight-bold mb-3">
                        <v-icon icon="mdi-account-outline" color="primary" class="mr-1" /> Datos personales
                    </h3>
                    <v-row dense>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.first_name"
                                label="Nombre(s)"
                                autocomplete="off"
                                :error-messages="form.errors.first_name"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.last_name"
                                label="Apellidos"
                                autocomplete="off"
                                :error-messages="form.errors.last_name"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.country"
                                label="País"
                                autocomplete="off"
                                :error-messages="form.errors.country"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.city"
                                label="Ciudad (opcional)"
                                autocomplete="off"
                                :error-messages="form.errors.city"
                            />
                        </v-col>
                    </v-row>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-phone-outline" color="primary" class="mr-1" /> Contacto
                    </h3>
                    <v-row dense>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.phone"
                                label="Teléfono (opcional)"
                                type="tel"
                                inputmode="tel"
                                placeholder="55 1234 5678"
                                :error-messages="form.errors.phone"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.email"
                                label="Correo electrónico (opcional)"
                                type="email"
                                inputmode="email"
                                placeholder="nombre@correo.com"
                                :error-messages="form.errors.email"
                            />
                        </v-col>
                    </v-row>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-card-account-details-outline" color="primary" class="mr-1" /> Identificación
                    </h3>
                    <v-row dense>
                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="form.document_type"
                                :items="documentTypes"
                                item-title="label"
                                item-value="value"
                                label="Tipo de identificación (opcional)"
                                clearable
                                :error-messages="form.errors.document_type"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.document_number"
                                label="Número (opcional)"
                                autocomplete="off"
                                :error-messages="form.errors.document_number"
                            />
                        </v-col>
                    </v-row>

                    <h3 class="text-title-medium font-weight-bold mt-4 mb-3">
                        <v-icon icon="mdi-note-text-outline" color="primary" class="mr-1" /> Preferencias y notas
                    </h3>
                    <v-textarea
                        v-model="form.notes"
                        label="Notas (opcional)"
                        placeholder="Por ejemplo: prefiere planta baja, alergia a las plumas"
                        rows="3"
                        auto-grow
                        :error-messages="form.errors.notes"
                    />
                    <v-switch
                        v-model="form.is_vip"
                        color="accent"
                        label="Huésped VIP"
                        hint="Aparecerá marcado con una insignia VIP en el directorio."
                        persistent-hint
                        :error-messages="form.errors.is_vip"
                    />

                    <v-expansion-panels class="mt-6">
                        <v-expansion-panel
                            title="Datos fiscales (opcional)"
                            prepend-icon="mdi-receipt-text-outline"
                            value="fiscal"
                        >
                            <template #text>
                                <v-row dense>
                                    <v-col cols="12" sm="6">
                                        <v-text-field
                                            v-model="form.rfc"
                                            label="RFC"
                                            placeholder="AAA000000XXX0"
                                            hint="Registro Federal del Contribuyente"
                                            persistent-hint
                                            :error-messages="form.errors.rfc"
                                        />
                                    </v-col>
                                    <v-col cols="12" sm="6">
                                        <v-text-field
                                            v-model="form.business_name"
                                            label="Razón social"
                                            placeholder="Empresa S.A. de C.V."
                                            :error-messages="form.errors.business_name"
                                        />
                                    </v-col>
                                    <v-col cols="12" sm="6">
                                        <v-text-field
                                            v-model="form.fiscal_zip_code"
                                            label="Código postal fiscal"
                                            placeholder="28001"
                                            :error-messages="form.errors.fiscal_zip_code"
                                        />
                                    </v-col>
                                    <v-col cols="12" sm="6">
                                        <v-text-field
                                            v-model="form.tax_regime"
                                            label="Régimen fiscal"
                                            placeholder="Ej: PF, PM, PM (opcional)"
                                            hint="PF=Persona Física, PM=Persona Moral"
                                            persistent-hint
                                            :error-messages="form.errors.tax_regime"
                                        />
                                    </v-col>
                                    <v-col cols="12">
                                        <v-text-field
                                            v-model="form.cfdi_use"
                                            label="Uso de CFDI"
                                            placeholder="Ej: G03, S01, etc."
                                            hint="Código de uso del CFDI (opcional)"
                                            persistent-hint
                                            :error-messages="form.errors.cfdi_use"
                                        />
                                    </v-col>
                                </v-row>
                            </template>
                        </v-expansion-panel>
                    </v-expansion-panels>
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="guest-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Registrar huésped' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
