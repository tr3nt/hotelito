<script setup>
import { computed } from 'vue';
import { useDisplay } from 'vuetify';
import { formatDay } from '../utils/dates';
import { formatDateTime, formatMoney, formatNightlyRate } from '../utils/format';

const props = defineProps({
    modelValue: { type: Boolean, required: true },
    reservation: { type: Object, default: null },
    // Letterhead: name, address, city, state, phone, whatsapp and email of the hotel.
    hotel: { type: Object, required: true },
});

const emit = defineEmits(['update:modelValue']);

const { smAndUp } = useDisplay();

const charges = computed(() => [...(props.reservation?.charges ?? [])].reverse());
const payments = computed(() => [...(props.reservation?.payments ?? [])].reverse());
const printedAt = computed(() => formatDateTime(new Date().toISOString()));
const location = computed(() => [props.hotel.address, props.hotel.city, props.hotel.state].filter(Boolean).join(', '));
const contact = computed(() => [
    props.hotel.phone ? `Tel. ${props.hotel.phone}` : null,
    props.hotel.whatsapp ? `WhatsApp ${props.hotel.whatsapp}` : null,
    props.hotel.email,
].filter(Boolean).join(' · '));

function print() {
    window.print();
}
</script>

<template>
    <v-dialog
        :model-value="modelValue"
        class="statement-dialog"
        max-width="820"
        :fullscreen="!smAndUp"
        scrollable
        @update:model-value="emit('update:modelValue', $event)"
    >
        <v-card v-if="reservation">
            <v-card-text class="pa-0">
                <article class="statement statement-print" aria-label="Estado de cuenta">
                    <header class="statement__header">
                        <div>
                            <h2 class="statement__hotel">{{ hotel.name }}</h2>
                            <p v-if="location">{{ location }}</p>
                            <p v-if="contact">{{ contact }}</p>
                        </div>
                        <div class="statement__title">
                            <h3>Estado de cuenta</h3>
                            <p>Reserva <strong>{{ reservation.code }}</strong></p>
                        </div>
                    </header>

                    <dl class="statement__meta">
                        <div>
                            <dt>Huésped</dt>
                            <dd>{{ reservation.guest?.full_name }}</dd>
                        </div>
                        <div>
                            <dt>Habitación</dt>
                            <dd>{{ reservation.room?.name }} · {{ reservation.room?.room_type_name }}</dd>
                        </div>
                        <div>
                            <dt>Estancia</dt>
                            <dd>
                                {{ formatDay(reservation.check_in_date) }} al {{ formatDay(reservation.check_out_date) }}
                                ({{ reservation.nights }} {{ reservation.nights === 1 ? 'noche' : 'noches' }})
                            </dd>
                        </div>
                        <div>
                            <dt>Personas</dt>
                            <dd>
                                {{ reservation.adults }} {{ reservation.adults === 1 ? 'adulto' : 'adultos' }}<template v-if="reservation.children > 0">,
                                {{ reservation.children }} {{ reservation.children === 1 ? 'niño' : 'niños' }}</template>
                            </dd>
                        </div>
                    </dl>

                    <h4>Hospedaje</h4>
                    <table class="statement__table">
                        <thead>
                            <tr>
                                <th scope="col">Concepto</th>
                                <th scope="col" class="num">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    Hospedaje, {{ reservation.nights }} {{ reservation.nights === 1 ? 'noche' : 'noches' }}
                                    <span class="muted">(tarifa promedio {{ formatNightlyRate(reservation.nightly_rate) }})</span>
                                </td>
                                <td class="num">{{ formatMoney(reservation.lodging_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <h4>Consumos y extras</h4>
                    <p v-if="charges.length === 0" class="muted">No hay consumos ni cargos extra en esta cuenta.</p>
                    <table v-else class="statement__table">
                        <thead>
                            <tr>
                                <th scope="col">Fecha</th>
                                <th scope="col">Concepto</th>
                                <th scope="col" class="num">Cantidad × precio</th>
                                <th scope="col" class="num">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="charge in charges" :key="charge.id">
                                <td class="nowrap">{{ formatDateTime(charge.charged_at) }}</td>
                                <td>
                                    {{ charge.description }}
                                    <span class="muted">· {{ charge.category_label }}</span>
                                </td>
                                <td class="num nowrap">{{ charge.quantity }} × {{ formatMoney(charge.unit_price) }}</td>
                                <td class="num">{{ formatMoney(charge.total_amount) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="3" class="num">Subtotal de consumos y extras</th>
                                <td class="num">{{ formatMoney(reservation.extras_amount) }}</td>
                            </tr>
                        </tfoot>
                    </table>

                    <table class="statement__table statement__totals">
                        <tbody>
                            <tr class="statement__total">
                                <th scope="row">Total general</th>
                                <td class="num">{{ formatMoney(reservation.total_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <h4>Pagos y devoluciones</h4>
                    <p v-if="payments.length === 0" class="muted">Todavía no hay pagos registrados.</p>
                    <table v-else class="statement__table">
                        <thead>
                            <tr>
                                <th scope="col">Fecha</th>
                                <th scope="col">Movimiento</th>
                                <th scope="col">Referencia</th>
                                <th scope="col" class="num">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="payment in payments" :key="payment.id">
                                <td class="nowrap">{{ formatDateTime(payment.paid_at) }}</td>
                                <td>{{ payment.type_label }} · {{ payment.method_label }}</td>
                                <td>{{ payment.reference ?? '—' }}</td>
                                <td class="num">{{ payment.type === 'refund' ? '−' : '' }}{{ formatMoney(payment.amount) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <table class="statement__table statement__totals">
                        <tbody>
                            <tr>
                                <th scope="row">Total pagado</th>
                                <td class="num">{{ formatMoney(reservation.paid_amount) }}</td>
                            </tr>
                            <tr class="statement__total">
                                <th scope="row">Saldo pendiente</th>
                                <td class="num">{{ formatMoney(reservation.balance_due) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <footer class="statement__footer">
                        <p>Gracias por hospedarte con nosotros. Todos los importes están en pesos mexicanos (MXN).</p>
                        <p class="muted">Impreso el {{ printedAt }}. Este estado de cuenta es de control interno y no es un comprobante fiscal.</p>
                    </footer>
                </article>
            </v-card-text>
            <v-card-actions class="no-print px-6 pb-6 ga-2">
                <v-btn variant="text" size="large" @click="emit('update:modelValue', false)">Cerrar</v-btn>
                <v-spacer />
                <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-printer-outline" @click="print">
                    Imprimir
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.statement {
    padding: 32px;
    color: rgb(var(--v-theme-on-surface));
    font-size: 0.95rem;
    line-height: 1.45;
}

.statement dd,
.statement p,
.statement h2,
.statement h3 {
    margin: 0;
}

.statement__header {
    display: flex;
    justify-content: space-between;
    gap: 24px;
    flex-wrap: wrap;
    padding-bottom: 16px;
    border-bottom: 3px solid rgb(var(--v-theme-primary));
}

.statement__hotel {
    font-size: 1.5rem;
    font-weight: 800;
}

.statement__title {
    text-align: right;
}

.statement__title h3 {
    font-size: 1.25rem;
    font-weight: 700;
}

.statement__meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 12px 24px;
    margin: 16px 0 8px;
}

.statement__meta dt {
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: rgba(var(--v-theme-on-surface), 0.7);
}

.statement__meta dd {
    font-weight: 600;
}

.statement h4 {
    margin: 20px 0 6px;
    font-size: 1rem;
    font-weight: 800;
}

.statement__table {
    width: 100%;
    border-collapse: collapse;
}

.statement__table th,
.statement__table td {
    padding: 6px 8px;
    border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.15);
    text-align: left;
    vertical-align: top;
}

.statement__table thead th {
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.statement__table .num {
    text-align: right;
    white-space: nowrap;
}

.statement__table .nowrap {
    white-space: nowrap;
}

.statement__totals {
    margin-top: 8px;
    width: 55%;
    margin-left: auto;
}

.statement__total th,
.statement__total td {
    font-size: 1.1rem;
    font-weight: 800;
    border-top: 2px solid rgb(var(--v-theme-on-surface));
}

.statement__footer {
    margin-top: 28px;
    text-align: center;
}

.muted {
    color: rgba(var(--v-theme-on-surface), 0.7);
    font-size: 0.85rem;
}
</style>

<!-- Unscoped on purpose: when printing, the app and every other overlay are hidden and only the statement stays. -->
<style>
@media print {
    @page {
        margin: 14mm;
    }

    /* An open dialog locks the page scroll with a fixed, offset <html>: undo it so the statement starts at the top. */
    html,
    html.v-overlay-scroll-blocked,
    body {
        position: static !important;
        top: auto !important;
        height: auto !important;
        overflow: visible !important;
    }

    body > #app,
    .v-overlay-container > .v-overlay:not(.statement-dialog) {
        display: none !important;
    }

    .statement-dialog,
    .statement-dialog .v-overlay__content {
        position: static !important;
        display: block !important;
        width: 100% !important;
        max-width: none !important;
        max-height: none !important;
        margin: 0 !important;
        transform: none !important;
        contain: none !important;
        overflow: visible !important;
    }

    .statement-dialog .v-overlay__scrim,
    .statement-dialog .no-print {
        display: none !important;
    }

    .statement-dialog .v-card,
    .statement-dialog .v-card-text {
        display: block !important;
        max-height: none !important;
        overflow: visible !important;
        box-shadow: none !important;
        border-radius: 0 !important;
    }

    .statement-print {
        padding: 0 !important;
        color: rgb(var(--v-theme-on-surface)) !important;
    }
}
</style>
