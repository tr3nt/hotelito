<script setup>
import { router } from '@inertiajs/vue3';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    href: { type: String, required: true },
});

// Navigate with Inertia (no full reload), but keep native behavior for ctrl/cmd/shift/middle clicks.
function visit(event) {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
        return;
    }

    event.preventDefault();
    router.visit(props.href);
}
</script>

<template>
    <v-btn v-bind="$attrs" :href="href" @click="visit">
        <slot />
    </v-btn>
</template>
