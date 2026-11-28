<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import RoomsSectionTabs from '../../../Components/RoomsSectionTabs.vue';
import RoomTypeFormDialog from '../../../Components/RoomTypeFormDialog.vue';
import { formatNightlyRate } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const can = usePermissions();

defineProps({
    roomTypes: { type: Array, required: true },
});

const formOpen = ref(false);
const editingRoomType = ref(null);

const deleteOpen = ref(false);
const deletingRoomType = ref(null);
const deleting = ref(false);

function openCreate() {
    editingRoomType.value = null;
    formOpen.value = true;
}

function openEdit(roomType) {
    editingRoomType.value = roomType;
    formOpen.value = true;
}

function askDelete(roomType) {
    deletingRoomType.value = roomType;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/room-types/${deletingRoomType.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}

function roomsLabel(count) {
    if (count === 0) {
        return 'Sin habitaciones';
    }

    return count === 1 ? '1 habitación' : `${count} habitaciones`;
}
</script>

<template>
    <Head title="Tipos de habitación" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-4">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Habitaciones</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Crea tipos de habitación para definir tarifa, capacidad y camas.
                </p>
            </div>
            <v-btn v-if="can.manage_rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Nuevo tipo de habitación
            </v-btn>
        </div>

        <RoomsSectionTabs current="room-types" />

        <v-card v-if="roomTypes.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-shape-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes tipos de habitación</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Empieza con uno, por ejemplo «Habitación Estándar» o «Suite». Después podrás agregar tus habitaciones.
            </p>
            <v-btn v-if="can.manage_rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Crear mi primer tipo
            </v-btn>
        </v-card>

        <v-row v-else>
            <v-col v-for="roomType in roomTypes" :key="roomType.id" cols="12" md="6" xl="4">
                <v-card variant="flat" border class="h-100 d-flex flex-column">
                    <v-card-item>
                        <v-card-title class="text-title-large font-weight-bold text-wrap">
                            {{ roomType.name }}
                        </v-card-title>
                        <template #append>
                            <v-chip v-if="!roomType.is_active" color="grey" variant="flat" size="small">
                                Inactivo
                            </v-chip>
                        </template>
                    </v-card-item>

                    <v-card-text class="flex-grow-1">
                        <div class="text-headline-small font-weight-bold text-primary mb-3">
                            {{ formatNightlyRate(roomType.base_price) }}
                        </div>
                        <div class="d-flex flex-column ga-2 text-body-large">
                            <div class="d-flex align-center ga-2">
                                <v-icon icon="mdi-account-multiple-outline" color="secondary" />
                                Hasta {{ roomType.max_guests }}
                                {{ roomType.max_guests === 1 ? 'persona' : 'personas' }}
                            </div>
                            <div v-if="roomType.bed_configuration" class="d-flex align-center ga-2">
                                <v-icon icon="mdi-bed-king-outline" color="secondary" />
                                {{ roomType.bed_configuration }}
                            </div>
                            <div class="d-flex align-center ga-2">
                                <v-icon icon="mdi-door-closed" color="secondary" />
                                {{ roomsLabel(roomType.rooms_count) }}
                            </div>
                        </div>
                        <p v-if="roomType.description" class="text-body-medium text-medium-emphasis mt-3">
                            {{ roomType.description }}
                        </p>
                    </v-card-text>

                    <v-card-actions v-if="can.manage_rooms" class="px-4 pb-4 ga-2">
                        <v-btn variant="tonal" color="primary" prepend-icon="mdi-pencil-outline" @click="openEdit(roomType)">
                            Editar
                        </v-btn>
                        <v-btn variant="text" color="error" prepend-icon="mdi-trash-can-outline" @click="askDelete(roomType)">
                            Eliminar
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>

        <RoomTypeFormDialog v-model="formOpen" :room-type="editingRoomType" />

        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este tipo de habitación?"
            :message="`Vas a eliminar «${deletingRoomType?.name ?? ''}». Esta acción no se puede deshacer.`"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>
