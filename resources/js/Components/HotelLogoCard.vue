<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import ConfirmDialog from './ConfirmDialog.vue';

const MAX_SIZE_MB = 2;
const ALLOWED_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

const page = usePage();
const currentLogoUrl = computed(() => page.props.auth?.hotel?.logo_url ?? null);

const form = useForm({ logo: null });

// Checked in the browser first so a wrong file gets an answer right away; the server checks it again.
const clientError = computed(() => {
    const file = form.logo;

    if (!file) {
        return undefined;
    }

    if (!ALLOWED_TYPES.includes(file.type)) {
        return 'El logo debe ser una imagen PNG, JPG o WebP.';
    }

    if (file.size > MAX_SIZE_MB * 1024 * 1024) {
        return `El logo pesa demasiado. Usa una imagen de máximo ${MAX_SIZE_MB} MB.`;
    }

    return undefined;
});

// Preview of the chosen image before it is saved.
const previewUrl = ref(null);

watch(
    () => form.logo,
    (file) => {
        if (previewUrl.value) {
            URL.revokeObjectURL(previewUrl.value);
        }

        previewUrl.value = file && !clientError.value ? URL.createObjectURL(file) : null;
        form.clearErrors();
    },
);

onBeforeUnmount(() => {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});

const shownUrl = computed(() => previewUrl.value ?? currentLogoUrl.value);
const canSave = computed(() => form.logo !== null && !clientError.value);

function save() {
    form.post('/app/settings/logo', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

// Removing the logo asks first.
const confirmOpen = ref(false);
const removing = ref(false);

function remove() {
    router.delete('/app/settings/logo', {
        preserveScroll: true,
        onStart: () => {
            removing.value = true;
        },
        onFinish: () => {
            removing.value = false;
            confirmOpen.value = false;
        },
    });
}
</script>

<template>
    <v-card variant="flat" border class="mb-6" data-tour="card-hotel-logo">
        <v-card-item class="pa-6 pb-2">
            <template #prepend>
                <v-avatar color="primary" variant="tonal" rounded="lg">
                    <v-icon icon="mdi-image-outline" />
                </v-avatar>
            </template>
            <v-card-title class="text-headline-small font-weight-bold">Logo del hotel</v-card-title>
            <v-card-subtitle class="text-body-large text-wrap">
                Aparece en el menú lateral, en lugar del ícono de Hotelito.
            </v-card-subtitle>
        </v-card-item>

        <v-card-text class="px-6 pb-6">
            <v-row>
                <v-col cols="12" sm="4" md="3">
                    <div class="logo-preview d-flex align-center justify-center rounded-lg border bg-surface-variant pa-3">
                        <img
                            v-if="shownUrl"
                            :src="shownUrl"
                            alt="Logo del hotel"
                            class="logo-preview__image"
                            data-testid="logo-preview"
                        >
                        <div v-else class="text-center text-medium-emphasis">
                            <v-icon icon="mdi-bed-double-outline" size="40" />
                            <div class="text-body-medium mt-1">Sin logo</div>
                        </div>
                    </div>
                    <p v-if="previewUrl" class="text-body-medium text-medium-emphasis mt-2 mb-0">
                        Vista previa. Aún no se ha guardado.
                    </p>
                </v-col>

                <v-col cols="12" sm="8" md="9">
                    <v-file-input
                        v-model="form.logo"
                        label="Selecciona una imagen"
                        accept=".png,.jpg,.jpeg,.webp"
                        prepend-icon=""
                        prepend-inner-icon="mdi-image-plus-outline"
                        show-size
                        clearable
                        hint="PNG, JPG o WebP, máximo 2 MB. Se ve mejor una imagen cuadrada o con fondo transparente."
                        persistent-hint
                        :error-messages="clientError ?? form.errors.logo"
                        class="mb-4"
                    />

                    <div class="d-flex flex-column flex-sm-row ga-3">
                        <v-btn
                            color="primary"
                            variant="flat"
                            size="large"
                            prepend-icon="mdi-content-save-outline"
                            :loading="form.processing"
                            :disabled="!canSave"
                            @click="save"
                        >
                            Guardar logo
                        </v-btn>
                        <v-btn
                            v-if="currentLogoUrl"
                            color="error"
                            variant="outlined"
                            size="large"
                            prepend-icon="mdi-image-remove-outline"
                            :disabled="form.processing"
                            @click="confirmOpen = true"
                        >
                            Quitar logo
                        </v-btn>
                    </div>
                </v-col>
            </v-row>
        </v-card-text>

        <ConfirmDialog
            v-model="confirmOpen"
            title="¿Quitar el logo del hotel?"
            message="Se borrará la imagen y el menú volverá a mostrar el ícono de Hotelito. Puedes subir otro logo cuando quieras."
            confirm-text="Sí, quitar"
            cancel-text="Cancelar"
            :loading="removing"
            @confirm="remove"
        />
    </v-card>
</template>

<style scoped>
.logo-preview {
    min-height: 120px;
}

.logo-preview__image {
    max-width: 100%;
    max-height: 96px;
    object-fit: contain;
    border-radius: 8px;
}
</style>
