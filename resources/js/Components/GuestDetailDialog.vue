<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { formatDay } from '../utils/dates';
import { formatDate, formatMoney, whatsappUrl } from '../utils/format';
import { getJson } from '../utils/http';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    guest: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue', 'edit']);

const { smAndUp } = useDisplay();

const whatsapp = computed(() => whatsappUrl(props.guest?.phone));

const location = computed(() => [props.guest?.city, props.guest?.country].filter(Boolean).join(', '));

// Stays of the guest, loaded from the server every time the detail opens.
const stays = ref([]);
const staysLoading = ref(false);
const staysFailed = ref(false);
let staysRequest = 0;

watch(
    () => [props.modelValue, props.guest?.id],
    async ([open, guestId]) => {
        if (!open || !guestId) {
            return;
        }

        const request = ++staysRequest;
        stays.value = [];
        staysFailed.value = false;
        staysLoading.value = true;

        try {
            const data = await getJson(`/app/guests/${guestId}/stays`);

            if (request === staysRequest) {
                stays.value = data;
            }
        } catch {
            if (request === staysRequest) {
                staysFailed.value = true;
            }
        } finally {
            if (request === staysRequest) {
                staysLoading.value = false;
            }
        }
    },
    { immediate: true },
);

const identification = computed(() => {
    if (!props.guest?.document_type_label && !props.guest?.document_number) {
        return null;
    }

    return [props.guest.document_type_label, props.guest.document_number].filter(Boolean).join(' · ');
});

const hasFiscalData = computed(() => {
    return !!(props.guest?.rfc || props.guest?.business_name || props.guest?.fiscal_zip_code || 
        props.guest?.tax_regime || props.guest?.cfdi_use);
});
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="640"
        :fullscreen="!smAndUp"
        scrollable
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card v-if="guest">
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-headline-small font-weight-bold text-wrap d-flex align-center ga-2 flex-wrap">
                    {{ guest.full_name }}
                    <v-chip v-if="guest.is_vip" color="accent" variant="flat" size="small" prepend-icon="mdi-star">
                        VIP
                    </v-chip>
                </v-card-title>
                <v-card-subtitle class="text-body-large">
                    Registrado el {{ formatDate(guest.created_at) }}
                </v-card-subtitle>
            </v-card-item>

            <v-card-text class="px-6">
                <v-list lines="two" class="pa-0" bg-color="transparent">
                    <v-list-item prepend-icon="mdi-phone-outline" title="Teléfono">
                        <template #subtitle>
                            <span v-if="guest.phone" class="text-body-large">{{ guest.phone }}</span>
                            <span v-else>Sin registrar</span>
                        </template>
                        <template v-if="whatsapp" #append>
                            <v-btn
                                :href="whatsapp"
                                target="_blank"
                                rel="noopener noreferrer"
                                color="success"
                                variant="tonal"
                                prepend-icon="mdi-whatsapp"
                            >
                                WhatsApp
                            </v-btn>
                        </template>
                    </v-list-item>
                    <v-list-item
                        prepend-icon="mdi-email-outline"
                        title="Correo electrónico"
                        :subtitle="guest.email ?? 'Sin registrar'"
                    />
                    <v-list-item
                        prepend-icon="mdi-card-account-details-outline"
                        title="Identificación"
                        :subtitle="identification ?? 'Sin registrar'"
                    />
                    <v-list-item
                        prepend-icon="mdi-map-marker-outline"
                        title="Ciudad y país"
                        :subtitle="location"
                    />
                </v-list>

                <h3 class="text-title-medium font-weight-bold mt-4 mb-2">Preferencias y notas</h3>
                <p v-if="guest.notes" class="text-body-large notes-text">{{ guest.notes }}</p>
                <p v-else class="text-body-large text-medium-emphasis">Aún no hay notas para este huésped.</p>

                <v-expansion-panels v-if="hasFiscalData" class="mt-6">
                    <v-expansion-panel
                        title="Datos fiscales"
                        prepend-icon="mdi-receipt-text-outline"
                        value="fiscal"
                    >
                        <template #text>
                            <v-list lines="two" class="pa-0" bg-color="transparent">
                                <v-list-item
                                    v-if="guest.rfc"
                                    prepend-icon="mdi-identifier"
                                    title="RFC"
                                    :subtitle="guest.rfc"
                                />
                                <v-list-item
                                    v-if="guest.business_name"
                                    prepend-icon="mdi-domain"
                                    title="Razón social"
                                    :subtitle="guest.business_name"
                                />
                                <v-list-item
                                    v-if="guest.fiscal_zip_code"
                                    prepend-icon="mdi-mailbox-outline"
                                    title="Código postal fiscal"
                                    :subtitle="guest.fiscal_zip_code"
                                />
                                <v-list-item
                                    v-if="guest.tax_regime"
                                    prepend-icon="mdi-file-document-outline"
                                    title="Régimen fiscal"
                                    :subtitle="guest.tax_regime"
                                />
                                <v-list-item
                                    v-if="guest.cfdi_use"
                                    prepend-icon="mdi-receipt-text-check-outline"
                                    title="Uso de CFDI"
                                    :subtitle="guest.cfdi_use"
                                />
                            </v-list>
                        </template>
                    </v-expansion-panel>
                </v-expansion-panels>

                <h3 class="text-title-medium font-weight-bold mt-6 mb-2">Historial de estancias</h3>
                <v-skeleton-loader v-if="staysLoading" type="list-item-two-line, list-item-two-line" />
                <v-alert v-else-if="staysFailed" type="warning" variant="tonal">
                    No pudimos cargar el historial. Cierra esta ventana y vuelve a abrirla.
                </v-alert>
                <v-card v-else-if="stays.length === 0" variant="tonal" color="secondary" class="pa-4 d-flex align-center ga-3">
                    <v-icon icon="mdi-history" size="32" />
                    <p class="text-body-large">Este huésped todavía no tiene estancias. Aquí aparecerán sus reservas.</p>
                </v-card>
                <v-list v-else lines="two" class="pa-0 stays-list" bg-color="transparent">
                    <v-list-item v-for="stay in stays" :key="stay.id" class="px-0">
                        <v-list-item-title class="font-weight-bold">
                            {{ stay.code }} · Habitación {{ stay.room?.name }}
                        </v-list-item-title>
                        <v-list-item-subtitle>
                            {{ formatDay(stay.check_in_date) }} → {{ formatDay(stay.check_out_date) }}
                            · {{ stay.nights }} {{ stay.nights === 1 ? 'noche' : 'noches' }}
                        </v-list-item-subtitle>
                        <template #append>
                            <div class="text-right">
                                <v-chip :color="stay.status_color" variant="flat" size="small" class="font-weight-bold">
                                    {{ stay.status_label }}
                                </v-chip>
                                <div class="text-body-medium font-weight-bold mt-1">{{ formatMoney(stay.total_amount) }}</div>
                            </div>
                        </template>
                    </v-list-item>
                </v-list>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-btn variant="text" size="large" @click="emit('update:modelValue', false)">Cerrar</v-btn>
                <v-spacer />
                <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-pencil-outline" @click="emit('edit', guest)">
                    Editar
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.notes-text {
    white-space: pre-line;
}
</style>
