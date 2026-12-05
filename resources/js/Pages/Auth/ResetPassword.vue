<script setup>
import { nextTick, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';

defineOptions({ layout: PublicLayout });

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const formRef = ref(null);
const showPassword = ref(false);

const rules = {
    email: [
        (value) => !!value?.trim() || 'Escribe tu correo electrónico.',
        (value) => /^\S+@\S+\.\S+$/.test(value.trim()) || 'Revisa tu correo, parece que le falta algo (por ejemplo, nombre@correo.com).',
    ],
    password: [
        (value) => !!value || 'Escribe tu nueva contraseña.',
        (value) => value.length >= 8 || 'La contraseña debe tener al menos 8 caracteres.',
    ],
    confirmation: [
        (value) => !!value || 'Escribe de nuevo tu nueva contraseña.',
        (value) => value === form.password || 'Las contraseñas no coinciden. Escríbelas otra vez.',
    ],
};

async function submit() {
    const { valid } = await formRef.value.validate();

    if (!valid) {
        return;
    }

    form.post('/reset-password', {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
            nextTick(() => formRef.value?.resetValidation());
        },
    });
}
</script>

<template>
    <Head title="Nueva contraseña" />

    <v-main class="auth-page d-flex align-center">
        <v-container class="py-8">
            <v-row justify="center">
                <v-col cols="12" sm="9" md="6" lg="5" xl="4">
                    <div class="text-center mb-6">
                        <BrandLogo size="large" />
                    </div>

                    <v-card elevation="10" class="overflow-hidden">
                        <div class="accent-bar" aria-hidden="true" />

                        <v-card-text class="pa-6 pa-sm-8">
                            <h1 class="text-headline-medium font-weight-bold mb-2">Elige tu nueva contraseña</h1>
                            <p class="text-body-large text-medium-emphasis mb-6">
                                Usa al menos 8 caracteres. Después podrás entrar a tu hotel con ella.
                            </p>

                            <v-alert
                                v-if="form.errors.email"
                                type="error"
                                variant="tonal"
                                class="mb-6"
                            >
                                {{ form.errors.email }}
                                <div class="mt-2">
                                    <Link href="/forgot-password" class="text-secondary font-weight-bold">Pedir un enlace nuevo</Link>
                                </div>
                            </v-alert>

                            <v-form ref="formRef" novalidate @submit.prevent="submit">
                                <v-text-field
                                    v-model="form.email"
                                    label="Correo electrónico"
                                    type="email"
                                    name="email"
                                    autocomplete="email"
                                    inputmode="email"
                                    prepend-inner-icon="mdi-email-outline"
                                    :rules="rules.email"
                                />

                                <v-text-field
                                    v-model="form.password"
                                    label="Nueva contraseña"
                                    name="password"
                                    autocomplete="new-password"
                                    prepend-inner-icon="mdi-lock-outline"
                                    :type="showPassword ? 'text' : 'password'"
                                    :append-inner-icon="showPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                                    :rules="rules.password"
                                    :error-messages="form.errors.password"
                                    @update:model-value="form.clearErrors('password')"
                                    @click:append-inner="showPassword = !showPassword"
                                />

                                <v-text-field
                                    v-model="form.password_confirmation"
                                    label="Repite la nueva contraseña"
                                    name="password_confirmation"
                                    autocomplete="new-password"
                                    prepend-inner-icon="mdi-lock-check-outline"
                                    :type="showPassword ? 'text' : 'password'"
                                    :rules="rules.confirmation"
                                    class="mb-2"
                                />

                                <v-btn
                                    type="submit"
                                    color="primary"
                                    variant="flat"
                                    size="x-large"
                                    block
                                    :loading="form.processing"
                                    prepend-icon="mdi-lock-reset"
                                >
                                    Guardar contraseña
                                </v-btn>
                            </v-form>
                        </v-card-text>
                    </v-card>

                    <div class="text-center mt-6">
                        <Link href="/login" class="back-link text-secondary font-weight-bold d-inline-flex align-center ga-1">
                            <v-icon icon="mdi-arrow-left" size="20" />
                            Volver a iniciar sesión
                        </Link>
                    </div>
                </v-col>
            </v-row>
        </v-container>
    </v-main>
</template>

<style scoped>
.auth-page {
    min-height: 100vh;
    background:
        radial-gradient(circle at 8% 12%, rgba(var(--v-theme-accent), 0.18), transparent 40%),
        radial-gradient(circle at 92% 88%, rgba(var(--v-theme-secondary), 0.18), transparent 45%),
        linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08) 0%, rgb(var(--v-theme-background)) 55%, rgba(var(--v-theme-secondary), 0.08) 100%);
}

.accent-bar {
    height: 8px;
    background: linear-gradient(
        90deg,
        rgb(var(--v-theme-primary)) 0%,
        rgb(var(--v-theme-accent)) 50%,
        rgb(var(--v-theme-secondary)) 100%
    );
}

.back-link {
    text-decoration: none;
}

.back-link:hover {
    text-decoration: underline;
}
</style>
