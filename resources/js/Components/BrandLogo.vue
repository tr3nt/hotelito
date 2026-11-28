<script setup>
import { Link } from '@inertiajs/vue3';
import BrandMark from './BrandMark.vue';

defineProps({
    size: { type: String, default: 'default' },
});
</script>

<template>
    <Link href="/" class="brand-logo d-inline-flex align-center ga-2 text-decoration-none" aria-label="Hotelito, ir al inicio">
        <BrandMark :size="size === 'large' ? 52 : 42" />
        <!-- Visual wordmark "HotelITo". Screen readers get the plain name from the link's aria-label. -->
        <span
            class="brand-wordmark font-weight-bold text-high-emphasis"
            :class="size === 'large' ? 'text-headline-medium' : 'text-title-large'"
            aria-hidden="true"
        >Hotel<span class="brand-it text-secondary font-weight-black">IT</span>o</span>
    </Link>
</template>

<style scoped>
.brand-wordmark {
    letter-spacing: -0.01em;
}
</style>
