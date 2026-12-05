<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import PublicLayout from '../Layouts/PublicLayout.vue';
import BrandLogo from '../Components/BrandLogo.vue';
import LinkBtn from '../Components/LinkBtn.vue';

defineOptions({ layout: PublicLayout });

const { mdAndUp } = useDisplay();

const navLinks = [
    { title: 'Beneficios', href: '#beneficios' },
    { title: 'Funciones', href: '#funciones' },
    { title: 'Precios', href: '#precios' },
];

const dayStats = [
    { label: 'Llegadas', value: '2', icon: 'mdi-login', color: 'accent' },
    { label: 'Salidas', value: '1', icon: 'mdi-logout', color: 'info' },
    { label: 'Libres', value: '3', icon: 'mdi-door-open', color: 'secondary' },
];

const previewRooms = [
    {
        name: 'Suite Bugambilia',
        detail: 'Familia Hernández · sale mañana',
        status: 'Ocupada',
        color: 'primary',
        icon: 'mdi-bed-king-outline',
    },
    {
        name: 'Cabaña Copal',
        detail: 'Lista para recibir huéspedes',
        status: 'Disponible',
        color: 'secondary',
        icon: 'mdi-home-variant-outline',
    },
    {
        name: 'Habitación Talavera',
        detail: 'Llega Mariana a las 3:00 pm',
        status: 'Check-in hoy',
        color: 'accent',
        icon: 'mdi-bed-double-outline',
    },
    {
        name: 'Habitación Cempasúchil',
        detail: 'Camarista en camino',
        status: 'En limpieza',
        color: 'warning',
        icon: 'mdi-broom',
    },
];

const benefits = [
    {
        icon: 'mdi-cash-multiple',
        title: 'Cero comisiones por reserva',
        text: 'Pagas una mensualidad fija. Lo que cobras por tus habitaciones es tuyo.',
    },
    {
        icon: 'mdi-school-outline',
        title: 'Se aprende en una tarde',
        text: 'Pantallas claras y botones grandes. No necesitas ser experto en computadoras.',
    },
    {
        icon: 'mdi-cellphone-link',
        title: 'En el celular, la tableta o la compu',
        text: 'Revisa tu hotel desde recepción o desde donde estés, sin instalar nada.',
    },
];

const features = [
    {
        icon: 'mdi-calendar-month-outline',
        color: 'primary',
        title: 'Calendario visual sin overbooking',
        text: 'Mira de un vistazo qué habitaciones están ocupadas y cuáles libres. Si una fecha ya está tomada, HotelITo te avisa antes de que prometas lo imposible.',
    },
    {
        icon: 'mdi-tag-multiple-outline',
        color: 'secondary',
        title: 'Habitaciones y tarifas por temporada',
        text: 'Registra tus cuartos, cabañas y suites, y ajusta el precio para puentes, vacaciones y temporada baja sin hacer cuentas a mano.',
    },
    {
        icon: 'mdi-account-check-outline',
        color: 'accent',
        title: 'Huéspedes y operación diaria',
        text: 'Registra llegadas y salidas en pocos pasos, guarda los datos de tus huéspedes y ten a la mano lo que sigue en el día.',
    },
    {
        icon: 'mdi-wallet-outline',
        color: 'info',
        title: 'Precio fijo mensual en pesos',
        text: 'Pagas en pesos mexicanos (MXN) un monto claro cada mes. Sin comisiones ocultas ni cobros sorpresa.',
    },
];

const plans = [
    {
        name: 'Plan Posada',
        tagline: 'Para posadas, cabañas y casas de huéspedes',
        price: '$499',
        rooms: 'Hasta 10 habitaciones',
        color: 'secondary',
        featured: false,
        includes: [
            'Calendario visual de reservaciones',
            'Control de habitaciones y tarifas por temporada',
            'Registro de huéspedes, llegadas y salidas',
            'Acceso desde celular, tableta y computadora',
            'Sin comisiones por reserva',
        ],
    },
    {
        name: 'Plan Boutique',
        tagline: 'Para hoteles boutique que están creciendo',
        price: '$899',
        rooms: 'Hasta 30 habitaciones',
        color: 'primary',
        featured: true,
        includes: [
            'Todo lo del Plan Posada',
            'Más habitaciones, cabañas y suites',
            'Varios usuarios para tu equipo de recepción',
            'Resumen diario de operación del hotel',
            'Sin comisiones por reserva',
        ],
    },
];

// Decorative "papel picado" garland colors.
const flagColors = ['primary', 'secondary', 'accent', 'info', 'primary', 'secondary', 'accent', 'info'];
const flags = computed(() => Array.from({ length: mdAndUp.value ? 24 : 12 }, (_, i) => flagColors[i % flagColors.length]));

const year = new Date().getFullYear();
</script>

<template>
    <Head title="Tu hotel organizado" />

    <v-app-bar flat border="b" color="surface" height="72">
        <v-container class="d-flex align-center py-0">
            <BrandLogo />

            <v-spacer />

            <nav v-if="mdAndUp" class="d-flex align-center ga-1 mr-4" aria-label="Secciones de la página">
                <v-btn v-for="link in navLinks" :key="link.href" :href="link.href" variant="text" size="large">
                    {{ link.title }}
                </v-btn>
            </nav>

            <LinkBtn href="/login" color="primary" variant="flat" :size="mdAndUp ? 'large' : 'default'" prepend-icon="mdi-login">
                Iniciar sesión
            </LinkBtn>

            <v-menu v-if="!mdAndUp">
                <template #activator="{ props }">
                    <v-btn v-bind="props" icon="mdi-menu" variant="text" class="ml-1" aria-label="Abrir menú de secciones" />
                </template>
                <v-list rounded="lg" min-width="200">
                    <v-list-item v-for="link in navLinks" :key="link.href" :href="link.href" :title="link.title" />
                </v-list>
            </v-menu>
        </v-container>
    </v-app-bar>

    <v-main>
        <!-- Hero -->
        <section class="hero position-relative overflow-hidden">
            <div class="garland d-flex justify-space-between" aria-hidden="true">
                <span v-for="(color, i) in flags" :key="i" class="flag" :class="`bg-${color}`" />
            </div>

            <v-container class="hero__content py-12 py-md-16">
                <v-row align="center">
                    <v-col cols="12" md="7">
                        <v-chip color="secondary" variant="flat" prepend-icon="mdi-map-marker-outline" class="mb-6">
                            Para hoteles de Pueblos Mágicos
                        </v-chip>

                        <h1 class="hero__title font-weight-bold mb-5">
                            Tu hotel organizado, sin hojas de cálculo ni comisiones por reserva
                        </h1>

                        <p class="text-title-large font-weight-regular text-medium-emphasis mb-8 hero__lead">
                            HotelITo es el sistema sencillo para dueños de posadas, cabañas y hoteles boutique en México.
                            Reservaciones, habitaciones y huéspedes en un solo lugar, con un precio fijo en pesos.
                        </p>

                        <div class="d-flex flex-wrap ga-3">
                            <LinkBtn href="/login" color="primary" variant="flat" size="x-large" prepend-icon="mdi-login">
                                Iniciar sesión
                            </LinkBtn>
                            <v-btn href="#precios" color="secondary" variant="outlined" size="x-large" append-icon="mdi-arrow-down">
                                Conocer planes
                            </v-btn>
                        </div>
                    </v-col>

                    <v-col cols="12" md="5">
                        <v-card elevation="8" class="pa-2" aria-label="Vista de ejemplo de las habitaciones del día">
                            <v-card-item>
                                <template #prepend>
                                    <v-avatar color="primary" rounded="lg">
                                        <v-icon icon="mdi-view-dashboard-outline" color="white" />
                                    </v-avatar>
                                </template>
                                <v-card-title class="font-weight-bold">Hoy en tu hotel</v-card-title>
                                <v-card-subtitle>Vista de ejemplo</v-card-subtitle>
                            </v-card-item>

                            <v-card-text class="pb-2">
                                <v-row dense class="mb-4">
                                    <v-col v-for="stat in dayStats" :key="stat.label" cols="4">
                                        <div class="rounded-lg pa-3 text-center" :class="`bg-${stat.color}`">
                                            <v-icon :icon="stat.icon" size="20" />
                                            <div class="text-headline-small font-weight-bold">{{ stat.value }}</div>
                                            <div class="text-label-medium">{{ stat.label }}</div>
                                        </div>
                                    </v-col>
                                </v-row>

                                <v-list lines="three" bg-color="transparent" class="pa-0">
                                    <v-list-item
                                        v-for="room in previewRooms"
                                        :key="room.name"
                                        rounded="lg"
                                        class="room-item mb-2 px-3"
                                    >
                                        <template #prepend>
                                            <v-avatar :color="room.color" rounded="lg" size="44">
                                                <v-icon :icon="room.icon" color="white" />
                                            </v-avatar>
                                        </template>
                                        <v-list-item-title class="text-wrap font-weight-bold">{{ room.name }}</v-list-item-title>
                                        <v-list-item-subtitle class="text-wrap">{{ room.detail }}</v-list-item-subtitle>
                                        <template #append>
                                            <v-chip :color="room.color" variant="flat" size="small" class="font-weight-bold ml-2 flex-shrink-0">
                                                {{ room.status }}
                                            </v-chip>
                                        </template>
                                    </v-list-item>
                                </v-list>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>
            </v-container>
        </section>

        <!-- Benefits -->
        <section id="beneficios" class="py-12 py-md-16 bg-surface">
            <v-container>
                <div class="text-center mx-auto mb-10 section-heading">
                    <h2 class="text-headline-large font-weight-bold mb-3">Todo lo que necesitas, nada de lo que sobra</h2>
                    <p class="text-title-medium font-weight-regular text-medium-emphasis">
                        Pensado para hoteles pequeños, donde cada reservación cuenta y el tiempo de tu equipo vale oro.
                    </p>
                </div>

                <v-row>
                    <v-col v-for="benefit in benefits" :key="benefit.title" cols="12" md="4">
                        <div class="d-flex ga-4">
                            <v-avatar color="secondary" rounded="lg" size="52" class="flex-shrink-0">
                                <v-icon :icon="benefit.icon" color="white" size="28" />
                            </v-avatar>
                            <div>
                                <h3 class="text-title-large font-weight-bold mb-1">{{ benefit.title }}</h3>
                                <p class="text-body-large text-medium-emphasis">{{ benefit.text }}</p>
                            </div>
                        </div>
                    </v-col>
                </v-row>
            </v-container>
        </section>

        <!-- Features -->
        <section id="funciones" class="py-12 py-md-16">
            <v-container>
                <div class="text-center mx-auto mb-10 section-heading">
                    <h2 class="text-headline-large font-weight-bold mb-3">Funciones que usarás todos los días</h2>
                    <p class="text-title-medium font-weight-regular text-medium-emphasis">
                        Lo esencial para operar tu hotel con calma, de la reservación al check-out.
                    </p>
                </div>

                <v-row>
                    <v-col v-for="feature in features" :key="feature.title" cols="12" sm="6" lg="3">
                        <v-card :color="feature.color" variant="flat" class="h-100 pa-3 feature-card">
                            <v-card-item>
                                <v-avatar color="white" rounded="lg" size="56" class="mb-3">
                                    <v-icon :icon="feature.icon" :color="feature.color" size="32" />
                                </v-avatar>
                                <v-card-title class="text-wrap text-title-large font-weight-bold">
                                    {{ feature.title }}
                                </v-card-title>
                            </v-card-item>
                            <v-card-text class="text-body-large">{{ feature.text }}</v-card-text>
                        </v-card>
                    </v-col>
                </v-row>
            </v-container>
        </section>

        <!-- Pricing -->
        <section id="precios" class="py-12 py-md-16 pricing">
            <v-container>
                <div class="text-center mx-auto mb-10 section-heading">
                    <h2 class="text-headline-large font-weight-bold mb-3">Un precio claro, en pesos mexicanos</h2>
                    <p class="text-title-medium font-weight-regular text-medium-emphasis">
                        Elige según el tamaño de tu hotel. Sin comisiones por reserva ni cargos escondidos.
                    </p>
                </div>

                <v-row justify="center">
                    <v-col v-for="plan in plans" :key="plan.name" cols="12" md="6" lg="5">
                        <v-card
                            :border="plan.featured ? 'primary md' : 'md'"
                            :elevation="plan.featured ? 8 : 2"
                            class="h-100 pa-3 d-flex flex-column"
                        >
                            <v-card-item>
                                <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-1">
                                    <v-card-title class="text-headline-small font-weight-bold pa-0">
                                        {{ plan.name }}
                                    </v-card-title>
                                    <v-chip v-if="plan.featured" color="primary" variant="flat" prepend-icon="mdi-star">
                                        Recomendado para crecer
                                    </v-chip>
                                </div>
                                <v-card-subtitle class="pa-0 text-wrap">{{ plan.tagline }}</v-card-subtitle>
                            </v-card-item>

                            <v-card-text class="flex-grow-1">
                                <div class="d-flex align-baseline ga-2 mb-2">
                                    <span class="price font-weight-bold" :class="`text-${plan.color}`">{{ plan.price }}</span>
                                    <span class="text-title-medium text-medium-emphasis">MXN / mes</span>
                                </div>

                                <v-chip :color="plan.color" variant="flat" class="mb-4" prepend-icon="mdi-door-open">
                                    {{ plan.rooms }}
                                </v-chip>

                                <v-list bg-color="transparent" density="comfortable" class="pa-0">
                                    <v-list-item v-for="item in plan.includes" :key="item" class="px-0" min-height="40">
                                        <template #prepend>
                                            <v-icon icon="mdi-check-circle" color="success" class="mr-3" />
                                        </template>
                                        <v-list-item-title class="text-wrap text-body-large">{{ item }}</v-list-item-title>
                                    </v-list-item>
                                </v-list>
                            </v-card-text>
                        </v-card>
                    </v-col>
                </v-row>

                <p class="text-center text-body-large text-medium-emphasis mt-8">
                    ¿Ya tienes una cuenta?
                    <Link href="/login" class="text-primary font-weight-bold">Inicia sesión aquí</Link>
                </p>
            </v-container>
        </section>
    </v-main>

    <v-footer color="surface" border="t" class="py-8">
        <v-container>
            <v-row align="center">
                <v-col cols="12" md="6">
                    <BrandLogo />
                    <p class="text-body-large text-medium-emphasis mt-3">
                        Hecho con
                        <v-icon icon="mdi-heart" color="primary" size="18" aria-label="cariño" />
                        para los hoteles de los Pueblos Mágicos de México.
                    </p>
                </v-col>
                <v-col cols="12" md="6" class="text-md-right">
                    <nav class="d-flex flex-wrap justify-md-end ga-1 mb-2" aria-label="Enlaces del pie de página">
                        <v-btn v-for="link in navLinks" :key="link.href" :href="link.href" variant="text">
                            {{ link.title }}
                        </v-btn>
                        <LinkBtn href="/login" variant="text" color="primary">Iniciar sesión</LinkBtn>
                    </nav>
                    <p class="text-body-medium text-medium-emphasis">© {{ year }} Hotelito. Todos los derechos reservados.</p>
                </v-col>
            </v-row>
        </v-container>
    </v-footer>
</template>

<style scoped>
.hero {
    background:
        radial-gradient(circle at 12% 20%, rgba(var(--v-theme-accent), 0.16), transparent 42%),
        radial-gradient(circle at 90% 80%, rgba(var(--v-theme-secondary), 0.16), transparent 45%),
        linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08) 0%, rgb(var(--v-theme-background)) 55%, rgba(var(--v-theme-secondary), 0.08) 100%);
}

.garland {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    z-index: 1;
    height: 34px;
    border-top: 2px solid rgba(var(--v-theme-on-surface), 0.25);
}

.flag {
    width: 28px;
    height: 34px;
    clip-path: polygon(0 0, 100% 0, 100% 70%, 50% 100%, 0 70%);
}

.hero__content {
    position: relative;
    z-index: 2;
}

.hero__title {
    font-size: clamp(2rem, 4.6vw, 3.4rem);
    line-height: 1.12;
}

.hero__lead {
    max-width: 38rem;
}

.section-heading {
    max-width: 44rem;
}

.room-item {
    border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
    background: rgb(var(--v-theme-background));
}

.feature-card {
    transition: transform 0.2s ease;
}

.feature-card:hover {
    transform: translateY(-4px);
}

.pricing {
    background: linear-gradient(180deg, rgb(var(--v-theme-background)) 0%, rgba(var(--v-theme-primary), 0.05) 100%);
}

.price {
    font-size: 3rem;
    line-height: 1;
}

@media (prefers-reduced-motion: reduce) {
    .feature-card {
        transition: none;
    }

    .feature-card:hover {
        transform: none;
    }
}
</style>
