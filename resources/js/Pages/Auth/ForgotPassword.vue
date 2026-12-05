<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';

defineOptions({ layout: PublicLayout });

const form = useForm({
    email: '',
});

const formRef = ref(null);
const sent = ref(false);

const rules = {
    email: [
        (value) => !!value?.trim() || 'Escribe tu correo electrónico.',
        (value) => /^\S+@\S+\.\S+$/.test(value.trim()) || 'Revisa tu correo, parece que le falta algo (por ejemplo, nombre@correo.com).',
    ],
};

async function submit() {
    const { valid } = await formRef.value.validate();

    if (!valid) {
        return;
    }

    form.post('/forgot-password', {
        preserveScroll: true,
        onSuccess: () => {
            sent.value = true;
        },
    });
}
</script>

<template>
    <Head title="Recuperar contraseña" />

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
                            <h1 class="text-headline-medium font-weight-bold mb-2">¿Olvidaste tu contraseña?</h1>
                            <p class="text-body-large text-medium-emphasis mb-6">
                                No te preocupes. Escribe el correo con el que entras y te enviaremos un enlace para elegir una nueva.
                            </p>

                            <v-alert
                                v-if="sent"
                                type="success"
                                variant="tonal"
                                icon="mdi-email-check-outline"
                                class="mb-6"
                                title="Revisa tu correo"
                            >
                                Si existe una cuenta activa con ese correo, te enviaremos un enlace para restablecer tu contraseña.
                                El enlace vence en 60 minutos.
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
                                    placeholder="nombre@correo.com"
                                    :rules="rules.email"
                                    :error-messages="form.errors.email"
                                    class="mb-2"
                                    @update:model-value="form.clearErrors('email')"
                                />

                                <v-btn
                                    type="submit"
                                    color="primary"
                                    variant="flat"
                                    size="x-large"
                                    block
                                    :loading="form.processing"
                                    prepend-icon="mdi-email-fast-outline"
                                >
                                    Enviar enlace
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
