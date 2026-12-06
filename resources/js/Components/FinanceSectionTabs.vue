<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePermissions } from '../utils/permissions';

defineProps({
    current: { type: String, required: true },
});

const can = usePermissions();

// Expenses and the balance are only for who can manage expenses (owners and managers).
const sections = computed(() => [
    { value: 'payments', title: 'Cobros de reservas', icon: 'mdi-cash-register', href: '/app/payments', visible: true },
    { value: 'cash-shifts', title: 'Corte de caja', icon: 'mdi-cash-register', href: '/app/cash-shifts', visible: true },
    { value: 'expenses', title: 'Gastos operativos', icon: 'mdi-receipt-text-outline', href: '/app/expenses', visible: can.value.manage_expenses === true },
    { value: 'balance', title: 'Balance', icon: 'mdi-scale-balance', href: '/app/balance', visible: can.value.manage_expenses === true },
].filter((section) => section.visible));
</script>

<template>
    <v-tabs
        v-if="sections.length > 1"
        :model-value="current"
        color="primary"
        align-tabs="start"
        class="mb-6 border-b"
        aria-label="Secciones de caja y finanzas"
    >
        <v-tab
            v-for="section in sections"
            :key="section.value"
            :value="section.value"
            :href="section.href"
            :prepend-icon="section.icon"
            class="text-title-medium"
            @click.prevent="router.visit(section.href)"
        >
            {{ section.title }}
        </v-tab>
    </v-tabs>
</template>
