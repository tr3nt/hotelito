<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import { addMonths } from '../utils/dates';
import { formatMoney } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null onboards a new hotel with its owner; an object edits the hotel.
    hotel: { type: Object, default: null },
    plans: { type: Array, required: true },
    today: { type: String, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    name: '',
    city: '',
    state: '',
    phone: '',
    email: '',
    plan: 'posada',
    subscription_ends_at: '',
    owner_name: '',
    owner_email: '',
    owner_password: '',
});

const isEditing = computed(() => props.hotel !== null);
const showPassword = ref(false);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            name: props.hotel?.name ?? '',
            city: props.hotel?.city ?? '',
            state: props.hotel?.state ?? '',
            phone: props.hotel?.phone ?? '',
            email: props.hotel?.email ?? '',
            plan: props.hotel?.plan ?? 'posada',
            // A new hotel starts with a month of subscription.
            subscription_ends_at: props.hotel ? (props.hotel.subscription_ends_at ?? '') : addMonths(props.today, 1),
            owner_name: '',
            owner_email: '',
            owner_password: '',
        });
        form.reset();
        showPassword.value = false;
    },
    { immediate: true },
);

function close() {
    emit('update:modelValue', false);
}

function submit() {
    const options = { preserveScroll: true, onSuccess: close };

    if (isEditing.value) {
        form
            .transform((data) => ({
                name: data.name,
                city: data.city,
                state: data.state,
                phone: data.phone,
                email: data.email,
                plan: data.plan,
                subscription_ends_at: data.subscription_ends_at,
            }))
            .put(`/admin/hotels/${props.hotel.id}`, options);
    } else {
        form.transform((data) => data).post('/admin/hotels', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="720"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar hotel' : 'Dar de alta hotel' }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-form id="hotel-form" @submit.prevent="submit">
                    <h3 class="text-title-medium font-weight-bold mb-3">
                        <v-icon icon="mdi-domain" color="platform" class="mr-1" /> Datos del hotel
                    </h3>
                    <v-row dense>
                        <v-col cols="12">
                            <v-text-field
                                v-model="form.name"
                                label="Nombre del hotel"
                                autocomplete="off"
                                :error-messages="form.errors.name"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field v-model="form.city" label="Ciudad" autocomplete="off" :error-messages="form.errors.city" />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field v-model="form.state" label="Estado" autocomplete="off" :error-messages="form.errors.state" />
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
                                v-model="form.email"
                                label="Correo del hotel (opcional)"
                                type="email"
                                inputmode="email"
                                :error-messages="form.errors.email"
                            />
                        </v-col>
                        <v-col cols="12" sm="7">
                            <v-select
                                v-model="form.plan"
                                :items="plans"
                                item-title="label"
                                item-value="value"
                                label="Plan"
                                :error-messages="form.errors.plan"
                            >
                                <template #item="{ props: itemProps, item }">
                                    <v-list-item
                                        v-bind="itemProps"
                                        :subtitle="`${formatMoney(item.price)} al mes · hasta ${item.room_limit} habitaciones`"
                                    />
                                </template>
                            </v-select>
                        </v-col>
                        <v-col cols="12" sm="5">
                            <v-text-field
                                v-model="form.subscription_ends_at"
                                label="Vencimiento"
                                type="date"
                                hint="Próximo pago mensual"
                                persistent-hint
                                :error-messages="form.errors.subscription_ends_at"
                            />
                        </v-col>
                    </v-row>

                    <template v-if="!isEditing">
                        <h3 class="text-title-medium font-weight-bold mt-6 mb-3">
                            <v-icon icon="mdi-account-key-outline" color="platform" class="mr-1" /> Cuenta del dueño
                        </h3>
                        <v-row dense>
                            <v-col cols="12" sm="6">
                                <v-text-field
                                    v-model="form.owner_name"
                                    label="Nombre del dueño"
                                    autocomplete="off"
                                    :error-messages="form.errors.owner_name"
                                />
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-text-field
                                    v-model="form.owner_email"
                                    label="Correo del dueño"
                                    type="email"
                                    inputmode="email"
                                    autocomplete="off"
                                    :error-messages="form.errors.owner_email"
                                />
                            </v-col>
                            <v-col cols="12">
                                <v-text-field
                                    v-model="form.owner_password"
                                    label="Contraseña inicial"
                                    :type="showPassword ? 'text' : 'password'"
                                    autocomplete="new-password"
                                    hint="Mínimo 8 caracteres. Compártesela al dueño para su primer inicio de sesión."
                                    persistent-hint
                                    :append-inner-icon="showPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                                    :error-messages="form.errors.owner_password"
                                    @click:append-inner="showPassword = !showPassword"
                                />
                            </v-col>
                        </v-row>
                    </template>
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn type="submit" form="hotel-form" color="platform" variant="flat" size="large" :loading="form.processing">
                    {{ isEditing ? 'Guardar cambios' : 'Dar de alta' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
