<script setup>
import { nextTick, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import { useNotificationStore } from '../../Stores/notification';

defineOptions({ layout: PublicLayout });

const notifications = useNotificationStore();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const formRef = ref(null);
const showPassword = ref(false);

const rules = {
    email: [
        (value) => !!value?.trim() || 'Escribe tu correo electrónico.',
        (value) => /^\S+@\S+\.\S+$/.test(value.trim()) || 'Revisa tu correo, parece que le falta algo (por ejemplo, nombre@correo.com).',
    ],
    password: [(value) => !!value || 'Escribe tu contraseña.'],
};

async function submit() {
    const { valid } = await formRef.value.validate();

    if (!valid) {
        notifications.warning('Revisa los campos marcados para poder continuar.');
        return;
    }

    form.post('/login', {
        onFinish: () => {
            form.reset('password');
            nextTick(() => formRef.value?.resetValidation());
        },
    });
}
</script>

<template>
    <Head title="Iniciar sesión" />

    <v-main class="login-page d-flex align-center">
        <v-container class="py-8">
            <v-row justify="center">
                <v-col cols="12" sm="9" md="6" lg="5" xl="4">
                    <div class="text-center mb-6">
                        <BrandLogo size="large" />
                    </div>

                    <v-card elevation="10" class="login-card overflow-hidden">
                        <div class="accent-bar" aria-hidden="true" />

                        <v-card-text class="pa-6 pa-sm-8">
                            <h1 class="text-headline-medium font-weight-bold mb-2">Bienvenido de vuelta</h1>
                            <p class="text-body-large text-medium-emphasis mb-6">
                                Entra con tu cuenta para ver las reservaciones y habitaciones de tu hotel.
                            </p>

                            <v-form ref="formRef" novalidate @submit.prevent="submit">
                                <v-text-field
                                    v-model="form.email"
                                    label="Correo electrónico"
                                    type="email"
                                    name="email"
                                    autocomplete="email"
                                    inputmode="email"
                                    prepend-inner-icon="mdi-email-outline"
                                    placeholder="nombre@correo.com"
                                    :rules="rules.email"
                                    :error-messages="form.errors.email"
                                    class="mb-1"
                                    @update:model-value="form.clearErrors('email')"
                                />

                                <v-text-field
                                    v-model="form.password"
                                    label="Contraseña"
                                    name="password"
                                    autocomplete="current-password"
                                    prepend-inner-icon="mdi-lock-outline"
                                    :type="showPassword ? 'text' : 'password'"
                                    :append-inner-icon="showPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                                    :rules="rules.password"
                                    :error-messages="form.errors.password"
                                    @update:model-value="form.clearErrors('password')"
                                    @click:append-inner="showPassword = !showPassword"
                                />

                                <div class="d-flex justify-end mt-n2 mb-3">
                                    <Link href="/forgot-password" class="forgot-link text-secondary font-weight-bold">
                                        ¿Olvidaste tu contraseña?
                                    </Link>
                                </div>

                                <v-checkbox
                                    v-model="form.remember"
                                    label="Recordar sesión"
                                    name="remember"
                                    density="comfortable"
                                    hide-details
                                    class="mb-4"
                                />

                                <v-btn
                                    type="submit"
                                    color="primary"
                                    variant="flat"
                                    size="x-large"
                                    block
                                    :loading="form.processing"
                                    prepend-icon="mdi-login"
                                >
                                    Entrar a mi hotel
                                </v-btn>
                            </v-form>
                        </v-card-text>
                    </v-card>

                    <div class="text-center mt-6">
                        <Link href="/" class="back-link text-secondary font-weight-bold d-inline-flex align-center ga-1">
                            <v-icon icon="mdi-arrow-left" size="20" />
                            Volver al inicio
                        </Link>
                    </div>
                </v-col>
            </v-row>
        </v-container>
    </v-main>
</template>

<style scoped>
.login-page {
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

.back-link,
.forgot-link {
    text-decoration: none;
}

.back-link:hover,
.forgot-link:hover {
    text-decoration: underline;
}
</style>
