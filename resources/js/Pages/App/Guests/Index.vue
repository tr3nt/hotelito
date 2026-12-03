<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import ConfirmDialog from '../../../Components/ConfirmDialog.vue';
import GuestDetailDialog from '../../../Components/GuestDetailDialog.vue';
import GuestFormDialog from '../../../Components/GuestFormDialog.vue';
import { whatsappUrl } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const can = usePermissions();

const props = defineProps({
    guests: { type: Array, required: true },
    pagination: { type: Object, required: true },
    documentTypes: { type: Array, required: true },
    totalGuests: { type: Number, required: true },
    filters: { type: Object, required: true },
});

const headers = [
    { title: 'Huésped', key: 'full_name', sortable: false },
    { title: 'Contacto', key: 'contact', sortable: false },
    { title: 'Ciudad / País', key: 'location', sortable: false },
    { title: 'Acciones', key: 'actions', sortable: false, align: 'end' },
];

const search = ref(props.filters.search ?? '');
const vipOnly = ref(props.filters.vip ?? false);
const filtering = ref(false);

const hasFilters = computed(() => search.value.trim() !== '' || vipOnly.value);

let searchTimer = null;

function visit(page = 1) {
    const params = {};

    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (vipOnly.value) {
        params.vip = 1;
    }
    if (page > 1) {
        params.page = page;
    }

    router.get('/app/guests', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['guests', 'pagination', 'filters'],
        onStart: () => {
            filtering.value = true;
        },
        onFinish: () => {
            filtering.value = false;
        },
    });
}

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit(), 300);
});
watch(vipOnly, () => visit());

onBeforeUnmount(() => clearTimeout(searchTimer));

function clearFilters() {
    search.value = '';
    vipOnly.value = false;
}

function locationOf(guest) {
    return [guest.city, guest.country].filter(Boolean).join(', ');
}

const formOpen = ref(false);
const editingGuest = ref(null);

function openCreate() {
    editingGuest.value = null;
    formOpen.value = true;
}

function openEdit(guest) {
    editingGuest.value = guest;
    detailOpen.value = false;
    formOpen.value = true;
}

const detailOpen = ref(false);
const detailGuest = ref(null);

function openDetail(guest) {
    detailGuest.value = guest;
    detailOpen.value = true;
}

const deleteOpen = ref(false);
const deletingGuest = ref(null);
const deleting = ref(false);

function askDelete(guest) {
    deletingGuest.value = guest;
    deleteOpen.value = true;
}

function confirmDelete() {
    deleting.value = true;

    router.delete(`/app/guests/${deletingGuest.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            deleteOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Huéspedes" />

    <div>
        <div class="d-flex flex-column flex-sm-row align-sm-center justify-space-between ga-4 mb-6">
            <div>
                <h1 class="text-headline-large font-weight-bold mb-1">Huéspedes</h1>
                <p class="text-title-medium font-weight-regular text-medium-emphasis">
                    Tu directorio de personas que se han hospedado o se hospedarán contigo.
                </p>
            </div>
            <v-btn
                data-tour="btn-new-guest"
                color="primary"
                variant="flat"
                size="large"
                prepend-icon="mdi-account-plus-outline"
                @click="openCreate"
            >
                Nuevo huésped
            </v-btn>
        </div>

        <v-card v-if="totalGuests === 0" variant="flat" border class="text-center pa-8 pa-md-12">
            <v-avatar color="primary" variant="tonal" size="88" class="mb-4">
                <v-icon icon="mdi-account-group-outline" size="48" />
            </v-avatar>
            <h2 class="text-headline-small font-weight-bold mb-2">Aún no tienes huéspedes registrados</h2>
            <p class="text-body-large text-medium-emphasis mb-6">
                Registra a tu primer huésped con su nombre y un teléfono. Lo demás es opcional.
            </p>
            <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-account-plus-outline" @click="openCreate">
                Registrar mi primer huésped
            </v-btn>
        </v-card>

        <template v-else>
            <v-card variant="flat" border class="filter-card pa-4 mb-6">
                <v-progress-linear
                    :active="filtering"
                    indeterminate
                    color="primary"
                    height="3"
                    absolute
                    location="bottom"
                />
                <v-row dense align="center">
                    <v-col cols="12" md="7">
                        <v-text-field
                            v-model="search"
                            data-tour="guests-search"
                            label="Buscar por nombre, teléfono, correo o identificación"
                            prepend-inner-icon="mdi-magnify"
                            clearable
                            hide-details
                            autocomplete="off"
                        />
                    </v-col>
                    <v-col cols="6" md="3">
                        <v-switch
                            v-model="vipOnly"
                            color="accent"
                            label="Solo VIP"
                            hide-details
                            inset
                        />
                    </v-col>
                    <v-col cols="6" md="2">
                        <v-btn
                            v-if="hasFilters"
                            variant="text"
                            color="primary"
                            block
                            prepend-icon="mdi-filter-off-outline"
                            @click="clearFilters"
                        >
                            Limpiar
                        </v-btn>
                    </v-col>
                </v-row>
            </v-card>

            <v-card v-if="guests.length === 0" variant="flat" border class="text-center pa-8">
                <v-icon icon="mdi-magnify-close" size="48" color="medium-emphasis" class="mb-3" />
                <h2 class="text-title-large font-weight-bold mb-2">No encontramos huéspedes</h2>
                <p class="text-body-large text-medium-emphasis mb-4">Prueba con otra búsqueda o quita los filtros.</p>
                <v-btn variant="tonal" color="primary" @click="clearFilters">Limpiar filtros</v-btn>
            </v-card>

            <v-card v-else variant="flat" border>
                <v-data-table-server
                    :headers="headers"
                    :items="guests"
                    :items-length="pagination.total"
                    :items-per-page="pagination.per_page"
                    :loading="filtering"
                    item-value="id"
                    mobile-breakpoint="md"
                    hide-default-footer
                    class="guest-table"
                >
                    <template #item.full_name="{ item }">
                        <div class="d-flex align-center ga-2 py-3 flex-wrap">
                            <a
                                href="#"
                                class="text-title-medium font-weight-bold text-high-emphasis guest-name"
                                @click.prevent="openDetail(item)"
                            >
                                {{ item.full_name }}
                            </a>
                            <v-chip v-if="item.is_vip" color="accent" variant="flat" size="small" prepend-icon="mdi-star">
                                VIP
                            </v-chip>
                        </div>
                    </template>

                    <template #item.contact="{ item }">
                        <div class="py-2">
                            <div v-if="item.phone" class="d-flex align-center ga-1">
                                <span class="text-body-large">{{ item.phone }}</span>
                                <v-btn
                                    v-if="whatsappUrl(item.phone)"
                                    :href="whatsappUrl(item.phone)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    icon="mdi-whatsapp"
                                    size="small"
                                    variant="text"
                                    color="success"
                                    :aria-label="`Abrir WhatsApp con ${item.full_name}`"
                                />
                            </div>
                            <div v-if="item.email" class="text-body-medium text-medium-emphasis">{{ item.email }}</div>
                            <span v-if="!item.phone && !item.email" class="text-medium-emphasis">Sin contacto</span>
                        </div>
                    </template>

                    <template #item.location="{ item }">
                        {{ locationOf(item) }}
                    </template>

                    <template #item.actions="{ item }">
                        <div class="d-flex justify-end ga-1">
                            <v-btn
                                icon="mdi-eye-outline"
                                variant="text"
                                color="secondary"
                                :aria-label="`Ver detalle de ${item.full_name}`"
                                @click="openDetail(item)"
                            />
                            <v-btn
                                icon="mdi-pencil-outline"
                                variant="text"
                                color="primary"
                                :aria-label="`Editar a ${item.full_name}`"
                                @click="openEdit(item)"
                            />
                            <v-btn
                                v-if="can.delete_guests"
                                icon="mdi-trash-can-outline"
                                variant="text"
                                color="error"
                                :aria-label="`Eliminar a ${item.full_name}`"
                                @click="askDelete(item)"
                            />
                        </div>
                    </template>
                </v-data-table-server>

                <v-divider />
                <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3 pa-4">
                    <span class="text-body-large text-medium-emphasis">
                        Mostrando {{ pagination.from }}–{{ pagination.to }} de {{ pagination.total }}
                        {{ pagination.total === 1 ? 'huésped' : 'huéspedes' }}
                    </span>
                    <v-pagination
                        v-if="pagination.last_page > 1"
                        :model-value="pagination.current_page"
                        :length="pagination.last_page"
                        :total-visible="5"
                        density="comfortable"
                        color="primary"
                        @update:model-value="visit"
                    />
                </div>
            </v-card>
        </template>

        <GuestFormDialog v-model="formOpen" :guest="editingGuest" :document-types="documentTypes" />
        <GuestDetailDialog v-model="detailOpen" :guest="detailGuest" @edit="openEdit" />

        <ConfirmDialog
            v-model="deleteOpen"
            title="¿Eliminar a este huésped?"
            :message="`Vas a eliminar a «${deletingGuest?.full_name ?? ''}» del directorio. Su historial de estancias se conserva.`"
            :loading="deleting"
            @confirm="confirmDelete"
        />
    </div>
</template>

<style scoped>
.filter-card {
    position: relative;
    overflow: hidden;
}

.guest-name {
    text-decoration: none;
}

.guest-name:hover {
    text-decoration: underline;
}
</style>
