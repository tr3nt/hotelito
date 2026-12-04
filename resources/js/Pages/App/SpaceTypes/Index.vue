<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import LinkBtn from '../../../Components/LinkBtn.vue';
import SpaceTypeFormDialog from '../../../Components/SpaceTypeFormDialog.vue';

defineOptions({ layout: AppLayout });

defineProps({
    spaceTypes: { type: Array, required: true },
});

const formOpen = ref(false);
const editingSpaceType = ref(null);
const deleteOpen = ref(false);
const deletingSpaceType = ref(null);
const deleting = ref(false);

function openCreate() {
    editingSpaceType.value = null;
    formOpen.value = true;
}

function openEdit(spaceType) {
    editingSpaceType.value = spaceType;
    formOpen.value = true;
}

function askDelete(spaceType) {
    deletingSpaceType.value = spaceType;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;
    router.delete(`/app/space-types/${deletingSpaceType.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}

function spacesLabel(count) {
    if (count === 0) {
        return 'Sin espacios';
    }

    return count === 1 ? '1 espacio' : `${count} espacios`;
}
</script>

<template>
    <Head title="Tipos de espacio" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Tipos de espacio</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Organiza los lugares que rentas para eventos: salones, jardines, el restaurante.
                </p>
            </div>
            <div class="d-flex flex-wrap ga-2">
                <LinkBtn href="/app/spaces" variant="outlined" color="primary" size="large" prepend-icon="mdi-view-dashboard-outline">
                    Ver espacios
                </LinkBtn>
                <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                    Nuevo tipo de espacio
                </v-btn>
            </div>
        </div>

        <v-card v-if="spaceTypes.length === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-shape-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes tipos de espacio</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Empieza con uno, por ejemplo «Salón de fiestas» o «Jardín». Después registra tus espacios.
            </p>
            <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-plus" @click="openCreate">
                Crear mi primer tipo
            </v-btn>
        </v-card>

        <v-row v-else>
            <v-col v-for="spaceType in spaceTypes" :key="spaceType.id" cols="12" md="6" xl="4">
                <v-card variant="flat" border class="h-100 d-flex flex-column">
                    <v-card-item>
                        <v-card-title class="text-title-large font-weight-bold text-wrap">
                            {{ spaceType.name }}
                        </v-card-title>
                        <template #append>
                            <v-chip v-if="!spaceType.is_active" color="grey" variant="flat" size="small">Inactivo</v-chip>
                        </template>
                    </v-card-item>
                    <v-card-text class="flex-grow-1">
                        <div class="d-flex align-center ga-2 text-body-large">
                            <v-icon icon="mdi-view-dashboard-outline" color="secondary" />
                            {{ spacesLabel(spaceType.spaces_count) }}
                        </div>
                        <p v-if="spaceType.description" class="text-body-medium text-medium-emphasis mt-3">
                            {{ spaceType.description }}
                        </p>
                    </v-card-text>
                    <v-card-actions class="px-4 pb-4 ga-2">
                        <v-btn variant="tonal" color="primary" prepend-icon="mdi-pencil-outline" @click="openEdit(spaceType)">
                            Editar
                        </v-btn>
                        <v-btn variant="text" color="error" prepend-icon="mdi-trash-can-outline" @click="askDelete(spaceType)">
                            Eliminar
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>

        <SpaceTypeFormDialog v-model="formOpen" :space-type="editingSpaceType" />
        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar este tipo de espacio?"
            :message="`Vas a eliminar «${deletingSpaceType?.name ?? ''}». Esta acción no se puede deshacer.`"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>
