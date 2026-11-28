<script setup>
import { computed } from 'vue';
import { useDisplay } from 'vuetify';
import { formatDate, whatsappUrl } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    guest: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue', 'edit']);

const { smAndUp } = useDisplay();

const whatsapp = computed(() => whatsappUrl(props.guest?.phone));

const location = computed(() => [props.guest?.city, props.guest?.country].filter(Boolean).join(', '));

const identification = computed(() => {
    if (!props.guest?.document_type_label && !props.guest?.document_number) {
        return null;
    }

    return [props.guest.document_type_label, props.guest.document_number].filter(Boolean).join(' · ');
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

                <h3 class="text-title-medium font-weight-bold mt-6 mb-2">Historial de estancias</h3>
                <v-card variant="tonal" color="secondary" class="pa-4 d-flex align-center ga-3">
                    <v-icon icon="mdi-history" size="32" />
                    <p class="text-body-large">
                        Aquí verás las visitas de este huésped en cuanto activemos las reservaciones.
                    </p>
                </v-card>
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
