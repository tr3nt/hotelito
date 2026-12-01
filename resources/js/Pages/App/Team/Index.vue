<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import TeamMemberFormDialog from '../../../Components/TeamMemberFormDialog.vue';
import { useNotificationStore } from '../../../Stores/notification';

defineOptions({ layout: AppLayout });

const props = defineProps({
    members: { type: Array, required: true },
    roles: { type: Array, required: true },
    permissionMatrix: { type: Array, required: true },
});

const notifications = useNotificationStore();

const headers = [
    { title: 'Nombre', key: 'name', sortable: false },
    { title: 'Correo', key: 'email', sortable: false },
    { title: 'Rol', key: 'role', sortable: false },
    { title: 'Estado', key: 'status', sortable: false },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

// The role summary starts open so the differences are visible at a glance.
const openPanel = ref(0);

const formOpen = ref(false);
const editingMember = ref(null);

function openCreate() {
    editingMember.value = null;
    formOpen.value = true;
}

function openEdit(member) {
    editingMember.value = member;
    formOpen.value = true;
}

const toggleOpen = ref(false);
const togglingMember = ref(null);
const toggling = ref(false);

function askToggle(member) {
    togglingMember.value = member;
    toggleOpen.value = true;
}

const willDeactivate = computed(() => togglingMember.value?.is_active === true);

function confirmToggle() {
    toggling.value = true;

    router.patch(
        `/app/team/${togglingMember.value.id}/toggle-active`,
        {},
        {
            preserveScroll: true,
            // The server refuses, for example, to deactivate your own account; show its explanation.
            onError: (errors) => notifications.error(Object.values(errors)[0]),
            onFinish: () => {
                toggling.value = false;
                toggleOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Equipo" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Equipo</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Las personas que trabajan en tu hotel y lo que puede hacer cada una.
                </p>
            </div>
            <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-account-plus-outline" @click="openCreate">
                Agregar miembro
            </v-btn>
        </div>

        <v-card variant="flat" border class="mb-8">
            <v-data-table
                :headers="headers"
                :items="members"
                item-value="id"
                mobile-breakpoint="md"
                hide-default-footer
                :items-per-page="-1"
            >
                <template #item.name="{ item }">
                    <div class="d-flex align-center flex-wrap ga-2 py-3">
                        <span class="text-title-medium font-weight-bold">{{ item.name }}</span>
                        <v-chip v-if="item.is_current" color="secondary" variant="tonal" size="small" class="font-weight-bold">
                            Tú
                        </v-chip>
                        <v-chip
                            v-if="item.telegram_chat_id"
                            color="info"
                            variant="outlined"
                            size="small"
                            prepend-icon="mdi-send-circle-outline"
                            class="font-weight-bold"
                        >
                            Telegram
                        </v-chip>
                    </div>
                </template>

                <template #item.role="{ item }">
                    <v-chip :color="item.role_color" variant="flat" size="small" class="font-weight-bold">
                        {{ item.role_label }}
                    </v-chip>
                </template>

                <template #item.status="{ item }">
                    <v-chip
                        :color="item.is_active ? 'success' : 'grey'"
                        variant="tonal"
                        size="small"
                        :prepend-icon="item.is_active ? 'mdi-check-circle-outline' : 'mdi-cancel'"
                        class="font-weight-bold"
                    >
                        {{ item.is_active ? 'Activo' : 'Inactivo' }}
                    </v-chip>
                </template>

                <template #item.actions="{ item }">
                    <div class="d-flex justify-end flex-wrap ga-1 py-1">
                        <v-btn variant="tonal" color="primary" size="small" prepend-icon="mdi-pencil-outline" @click="openEdit(item)">
                            Editar
                        </v-btn>
                        <v-btn
                            v-if="!item.is_current"
                            variant="text"
                            size="small"
                            :color="item.is_active ? 'error' : 'success'"
                            :prepend-icon="item.is_active ? 'mdi-account-off-outline' : 'mdi-account-check-outline'"
                            @click="askToggle(item)"
                        >
                            {{ item.is_active ? 'Desactivar' : 'Activar' }}
                        </v-btn>
                    </div>
                </template>
            </v-data-table>
        </v-card>

        <v-expansion-panels v-model="openPanel" variant="accordion">
            <v-expansion-panel elevation="0" class="border rounded-xl" :value="0">
                <v-expansion-panel-title class="text-title-large font-weight-bold">
                    <v-icon icon="mdi-shield-account-outline" color="primary" class="mr-2" />
                    ¿Qué puede hacer cada rol?
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <v-row dense class="mb-4">
                        <v-col v-for="role in roles" :key="role.value" cols="12" sm="6" lg="3">
                            <v-chip :color="role.color" variant="flat" class="font-weight-bold mb-1">{{ role.label }}</v-chip>
                            <p class="text-body-medium text-medium-emphasis">{{ role.description }}</p>
                        </v-col>
                    </v-row>

                    <v-table density="comfortable" class="matrix">
                        <thead>
                            <tr>
                                <th scope="col" class="text-left">Acción</th>
                                <th v-for="role in roles" :key="role.value" scope="col" class="text-center">{{ role.label }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in permissionMatrix" :key="row.label">
                                <th scope="row" class="text-left font-weight-regular matrix__label">{{ row.label }}</th>
                                <td v-for="role in roles" :key="role.value" class="text-center">
                                    <template v-if="row[role.value]">
                                        <v-icon icon="mdi-check-circle" color="success" aria-hidden="true" />
                                        <span class="sr-only">Sí</span>
                                    </template>
                                    <template v-else>
                                        <v-icon icon="mdi-minus-circle-outline" color="grey" aria-hidden="true" />
                                        <span class="sr-only">No</span>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </v-table>
                </v-expansion-panel-text>
            </v-expansion-panel>
        </v-expansion-panels>

        <TeamMemberFormDialog v-model="formOpen" :member="editingMember" :roles="roles" />

        <ConfirmDialog
            v-model="toggleOpen"
            :title="willDeactivate ? '¿Desactivar a esta persona?' : '¿Activar a esta persona?'"
            :message="willDeactivate
                ? `${togglingMember?.name} ya no podrá entrar al sistema, aunque tenga la sesión abierta. Su historial de cobros y movimientos se conserva.`
                : `${togglingMember?.name} podrá entrar de nuevo al sistema con su correo y contraseña.`"
            :confirm-text="willDeactivate ? 'Desactivar' : 'Activar'"
            :color="willDeactivate ? 'error' : 'success'"
            :loading="toggling"
            @confirm="confirmToggle"
        />
    </div>
</template>

<style scoped>
.matrix__label {
    min-width: 260px;
}

.sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
</style>
