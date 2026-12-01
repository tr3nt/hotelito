<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    // Null adds a new member; an object edits it.
    member: { type: Object, default: null },
    roles: { type: Array, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const form = useForm({
    name: '',
    email: '',
        role: 'receptionist',
    password: '',
    telegram_chat_id: '',
});

const isEditing = computed(() => props.member !== null);
const showPassword = ref(false);

const selectedRole = computed(() => props.roles.find((role) => role.value === form.role) ?? null);

// Reload the form every time the dialog opens, so it never shows stale data.
watch(
    () => props.modelValue,
    (open) => {
        if (!open) {
            return;
        }

        form.clearErrors();
        form.defaults({
            name: props.member?.name ?? '',
            email: props.member?.email ?? '',
                        role: props.member?.role ?? 'receptionist',
            password: '',
            telegram_chat_id: props.member?.telegram_chat_id ?? '',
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
        form.put(`/app/team/${props.member.id}`, options);
    } else {
        form.post('/app/team', options);
    }
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        max-width="560"
        :fullscreen="!smAndUp"
        scrollable
        :persistent="form.processing"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card>
            <v-card-title class="text-headline-small font-weight-bold pa-6 pb-2">
                {{ isEditing ? 'Editar miembro del equipo' : 'Agregar miembro' }}
            </v-card-title>

            <v-card-text class="px-6 pt-4">
                <v-form id="team-member-form" @submit.prevent="submit">
                    <v-text-field
                        v-model="form.name"
                        label="Nombre completo"
                        autocomplete="off"
                        :error-messages="form.errors.name"
                        class="mb-2"
                    />
                    <v-text-field
                        v-model="form.email"
                        label="Correo electrónico"
                        type="email"
                        inputmode="email"
                        autocomplete="off"
                        hint="Con este correo iniciará sesión."
                        persistent-hint
                        :error-messages="form.errors.email"
                        class="mb-2"
                    />
                    <v-select
                        v-model="form.role"
                        :items="roles"
                        item-title="label"
                        item-value="value"
                        label="Rol"
                        :hint="selectedRole?.description"
                        persistent-hint
                        :error-messages="form.errors.role"
                        class="mb-2"
                    >
                        <template #item="{ props: itemProps, item }">
                            <v-list-item v-bind="itemProps" :subtitle="item.description" class="role-option" />
                        </template>
                    </v-select>
                    <v-text-field
                        v-model="form.password"
                        :label="isEditing ? 'Nueva contraseña (opcional)' : 'Contraseña temporal'"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="new-password"
                        :hint="isEditing
                            ? 'Déjala vacía para conservar la contraseña actual.'
                            : 'Mínimo 8 caracteres. Compártesela a la persona para su primer inicio de sesión.'"
                        persistent-hint
                        :append-inner-icon="showPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                        :error-messages="form.errors.password"
                        @click:append-inner="showPassword = !showPassword"
                        class="mb-2"
                    />
                    <v-text-field
                        v-model="form.telegram_chat_id"
                        label="ID de Telegram (opcional)"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="20"
                        prepend-inner-icon="mdi-send-circle-outline"
                        hint="Pídele que envíe /mi-id al bot del hotel para obtener su ID. Así el bot la reconocerá como parte del equipo."
                        persistent-hint
                        :error-messages="form.errors.telegram_chat_id"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="px-6 pb-6 ga-2">
                <v-spacer />
                <v-btn variant="text" size="large" :disabled="form.processing" @click="close">Cancelar</v-btn>
                <v-btn
                    type="submit"
                    form="team-member-form"
                    color="primary"
                    variant="flat"
                    size="large"
                    :loading="form.processing"
                >
                    {{ isEditing ? 'Guardar cambios' : 'Agregar al equipo' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.role-option :deep(.v-list-item-subtitle) {
    white-space: normal;
}
</style>
