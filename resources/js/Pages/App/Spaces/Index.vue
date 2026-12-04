<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import LinkBtn from '../../../Components/LinkBtn.vue';
import SpaceFormDialog from '../../../Components/SpaceFormDialog.vue';
import { formatMoney } from '../../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    spaces: { type: Array, required: true },
    spaceTypes: { type: Array, required: true },
    pricingTypes: { type: Array, required: true },
});

const formOpen = ref(false);
const editingSpace = ref(null);
const deleteOpen = ref(false);
const deletingSpace = ref(null);
const deleting = ref(false);

const hasTypes = computed(() => props.spaceTypes.length > 0);

function openCreate() {
    editingSpace.value = null;
    formOpen.value = true;
}

function openEdit(space) {
    editingSpace.value = space;
    formOpen.value = true;
}

function askDelete(space) {
    deletingSpace.value = space;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;
    router.delete(`/app/spaces/${deletingSpace.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}

function eventsLabel(count) {
    if (count === 0) {
        return 'Sin eventos registrados';
    }

    return count === 1 ? '1 evento registrado' : `${count} eventos registrados`;
}
</script>

<template>
    <Head title="Espacios" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Espacios para eventos</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Salones, jardines y restaurantes que rentas para bodas, fiestas y comidas privadas.
                </p>
            </div>
            <div class="d-flex flex-wrap ga-2">
                <LinkBtn href="/app/space-types" variant="outlined" color="primary" size="large" prepend-icon="mdi-shape-outline">
                    Tipos de espacio
                </LinkBtn>
                <v-btn v-if="hasTypes" color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                    Nuevo espacio
                </v-btn>
            </div>
        </div>

        <!-- A space needs a type first. -->
        <v-card v-if="!hasTypes" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="secondary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-shape-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Primero crea un tipo de espacio</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Un tipo agrupa tus lugares, por ejemplo «Salón de fiestas» o «Jardín». Después podrás registrar tus espacios.
            </p>
            <LinkBtn href="/app/space-types" color="primary" variant="flat" size="large" prepend-icon="mdi-plus">
                Crear tipos de espacio
            </LinkBtn>
        </v-card>

        <v-card v-else-if="spaces.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-view-dashboard-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes espacios</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Al registrar el primero aparecerá la sección Eventos en el menú, para agendar y cobrar tus eventos.
            </p>
            <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Registrar mi primer espacio
            </v-btn>
        </v-card>

        <v-row v-else>
            <v-col v-for="space in spaces" :key="space.id" cols="12" md="6" xl="4">
                <v-card variant="flat" border class="h-100 d-flex flex-column">
                    <v-card-item>
                        <v-card-title class="text-title-large font-weight-bold text-wrap">{{ space.name }}</v-card-title>
                        <v-card-subtitle class="text-wrap">{{ space.space_type_name }}</v-card-subtitle>
                        <template #append>
                            <v-chip v-if="!space.is_active" color="grey" variant="flat" size="small">Inactivo</v-chip>
                        </template>
                    </v-card-item>
                    <v-card-text class="flex-grow-1">
                        <div class="text-headline-small font-weight-bold text-primary mb-3">
                            {{ formatMoney(space.base_price) }}
                            <span class="text-body-large font-weight-regular text-medium-emphasis">{{ space.pricing_unit }}</span>
                        </div>
                        <div class="d-flex flex-column ga-2 text-body-large">
                            <div class="d-flex align-center ga-2">
                                <v-icon icon="mdi-account-multiple-outline" color="secondary" />
                                Capacidad para {{ space.capacity }} {{ space.capacity === 1 ? 'persona' : 'personas' }}
                            </div>
                            <div class="d-flex align-center ga-2">
                                <v-icon icon="mdi-calendar-star" color="secondary" />
                                {{ eventsLabel(space.bookings_count) }}
                            </div>
                        </div>
                        <p v-if="space.description" class="text-body-medium text-medium-emphasis mt-3">
                            {{ space.description }}
                        </p>
                    </v-card-text>
                    <v-card-actions class="px-4 pb-4 ga-2">
                        <v-btn variant="tonal" color="primary" prepend-icon="mdi-pencil-outline" @click="openEdit(space)">
                            Editar
                        </v-btn>
                        <v-btn variant="text" color="error" prepend-icon="mdi-trash-can-outline" @click="askDelete(space)">
                            Eliminar
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>

        <SpaceFormDialog v-model="formOpen" :space="editingSpace" :space-types="spaceTypes" :pricing-types="pricingTypes" />
        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este espacio?"
            :message="`Vas a eliminar «${deletingSpace?.name ?? ''}». Esta acción no se puede deshacer.`"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>
