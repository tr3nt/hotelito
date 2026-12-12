<script setup>
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import HotelLogoCard from '../../../Components/HotelLogoCard.vue';
import PublicApiSettingsCard from '../../../Components/PublicApiSettingsCard.vue';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const props = defineProps({
    hotel: { type: Object, required: true },
    timezones: { type: Array, required: true },
    // Public API of the hotel's website; null for those who cannot manage it.
    publicApi: { type: Object, default: null },
});

const can = usePermissions();
const page = usePage();
const hasSpaces = computed(() => page.props.auth?.hotel?.has_spaces === true);

const form = useForm({
    name: props.hotel.name ?? '',
    address: props.hotel.address ?? '',
    city: props.hotel.city ?? '',
    state: props.hotel.state ?? '',
    phone: props.hotel.phone ?? '',
    whatsapp: props.hotel.whatsapp ?? '',
    email: props.hotel.email ?? '',
    timezone: props.hotel.timezone,
    check_in_time: props.hotel.check_in_time,
    check_out_time: props.hotel.check_out_time,
    default_deposit_percent: props.hotel.default_deposit_percent ?? '',
    cancellation_policy: props.hotel.cancellation_policy ?? '',
    house_rules: props.hotel.house_rules ?? '',
});

function submit() {
    // The server answers with a redirect and the global snackbar shows the success message.
    form.put('/app/settings', {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    });
}
</script>

<template>
    <Head title="Configuración" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold mb-1">Configuración del hotel</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Estos datos aparecen en tus mensajes a huéspedes y definen los horarios de tu operación.
            </p>
        </div>

        <v-form @submit.prevent="submit">
            <v-card variant="flat" border class="mb-6">
                <v-card-item class="pa-6 pb-2">
                    <template #prepend>
                        <v-avatar color="primary" variant="tonal" rounded="lg">
                            <v-icon icon="mdi-domain" />
                        </v-avatar>
                    </template>
                    <v-card-title class="text-headline-small font-weight-bold">Datos generales y contacto</v-card-title>
                </v-card-item>
                <v-card-text class="px-6 pb-6">
                    <v-row dense>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.name"
                                label="Nombre del hotel"
                                autocomplete="off"
                                :error-messages="form.errors.name"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.address"
                                label="Dirección (opcional)"
                                placeholder="Calle, número y colonia"
                                autocomplete="off"
                                :error-messages="form.errors.address"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.city"
                                label="Ciudad"
                                autocomplete="off"
                                :error-messages="form.errors.city"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.state"
                                label="Estado"
                                autocomplete="off"
                                :error-messages="form.errors.state"
                            />
                        </v-col>
                        <v-col cols="12" md="4">
                            <v-text-field
                                v-model="form.phone"
                                label="Teléfono (opcional)"
                                type="tel"
                                inputmode="tel"
                                placeholder="488 887 2031"
                                :error-messages="form.errors.phone"
                            />
                        </v-col>
                        <v-col cols="12" md="4">
                            <v-text-field
                                v-model="form.whatsapp"
                                label="WhatsApp del hotel (opcional)"
                                type="tel"
                                inputmode="tel"
                                placeholder="+52 488 123 4567"
                                prepend-inner-icon="mdi-whatsapp"
                                :error-messages="form.errors.whatsapp"
                            />
                        </v-col>
                        <v-col cols="12" md="4">
                            <v-text-field
                                v-model="form.email"
                                label="Correo electrónico (opcional)"
                                type="email"
                                inputmode="email"
                                placeholder="reservas@tuhotel.com"
                                :error-messages="form.errors.email"
                            />
                        </v-col>
                    </v-row>
                </v-card-text>
            </v-card>

            <v-card variant="flat" border class="mb-6">
                <v-card-item class="pa-6 pb-2">
                    <template #prepend>
                        <v-avatar color="secondary" variant="tonal" rounded="lg">
                            <v-icon icon="mdi-clock-outline" />
                        </v-avatar>
                    </template>
                    <v-card-title class="text-headline-small font-weight-bold">Horarios y operación</v-card-title>
                </v-card-item>
                <v-card-text class="px-6 pb-6">
                    <v-row dense>
                        <v-col cols="12" sm="6" md="3">
                            <v-text-field
                                v-model="form.check_in_time"
                                label="Hora de check-in"
                                type="time"
                                prepend-inner-icon="mdi-login"
                                :error-messages="form.errors.check_in_time"
                            />
                        </v-col>
                        <v-col cols="12" sm="6" md="3">
                            <v-text-field
                                v-model="form.check_out_time"
                                label="Hora de check-out"
                                type="time"
                                prepend-inner-icon="mdi-logout"
                                :error-messages="form.errors.check_out_time"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-select
                                v-model="form.timezone"
                                :items="timezones"
                                item-title="label"
                                item-value="value"
                                label="Zona horaria"
                                hint="Define qué día es «hoy» para tus llegadas, salidas y corte de caja."
                                persistent-hint
                                :error-messages="form.errors.timezone"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <v-text-field
                                v-model="form.default_deposit_percent"
                                label="Anticipo sugerido (opcional)"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="100"
                                step="1"
                                suffix="%"
                                hint="Porcentaje del total que sueles pedir al reservar, por ejemplo 30."
                                persistent-hint
                                :error-messages="form.errors.default_deposit_percent"
                            />
                        </v-col>
                    </v-row>
                </v-card-text>
            </v-card>

            <v-card variant="flat" border class="mb-6">
                <v-card-item class="pa-6 pb-2">
                    <template #prepend>
                        <v-avatar color="accent" variant="tonal" rounded="lg">
                            <v-icon icon="mdi-file-document-outline" />
                        </v-avatar>
                    </template>
                    <v-card-title class="text-headline-small font-weight-bold">Políticas del hotel</v-card-title>
                </v-card-item>
                <v-card-text class="px-6 pb-6">
                    <v-textarea
                        v-model="form.cancellation_policy"
                        label="Política de cancelación (opcional)"
                        placeholder="Por ejemplo: cancelación gratuita hasta 3 días antes de la llegada."
                        rows="3"
                        auto-grow
                        counter="2000"
                        :error-messages="form.errors.cancellation_policy"
                        class="mb-2"
                    />
                    <v-textarea
                        v-model="form.house_rules"
                        label="Reglamento interno y notas para huéspedes (opcional)"
                        placeholder="Por ejemplo: mascotas pequeñas con aviso, no fumar, silencio de 10 pm a 8 am."
                        rows="3"
                        auto-grow
                        counter="2000"
                        :error-messages="form.errors.house_rules"
                    />
                </v-card-text>
            </v-card>

            <div class="d-flex justify-end">
                <v-btn
                    type="submit"
                    color="primary"
                    variant="flat"
                    size="large"
                    prepend-icon="mdi-content-save-outline"
                    :loading="form.processing"
                    :disabled="!form.isDirty"
                >
                    Guardar cambios
                </v-btn>
            </div>
        </v-form>

        <HotelLogoCard v-if="can.manage_logo" class="mt-6" />

        <PublicApiSettingsCard
            v-if="publicApi && can.manage_public_api"
            class="mt-6"
            :settings="publicApi"
            :has-spaces="hasSpaces"
        />
    </div>
</template>
