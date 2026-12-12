<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import LinkBtn from '../../../Components/LinkBtn.vue';
import { useNotificationStore } from '../../../Stores/notification';
import { postFormBlob, postFormJson } from '../../../utils/http';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const props = defineProps({
    hasLogo: { type: Boolean, required: true },
    palettes: { type: Array, required: true },
    defaultAccent: { type: String, required: true },
});

const MAX_SIZE_MB = 2;

const notifications = useNotificationStore();
const can = usePermissions();

// File and its preview
const fileInput = ref(null);
const file = ref(null);
const dragging = ref(false);
const previewing = ref(false);
const preview = ref(null);
const previewError = ref(null);
let previewRequest = 0;

async function chooseFile(chosen) {
    file.value = chosen ?? null;
    preview.value = null;
    previewError.value = null;

    if (!chosen) {
        return;
    }

    if (chosen.size > MAX_SIZE_MB * 1024 * 1024) {
        previewError.value = `El archivo pesa demasiado. El XML de una factura debe pesar máximo ${MAX_SIZE_MB} MB.`;

        return;
    }

    const request = ++previewRequest;
    previewing.value = true;

    try {
        const response = await postFormJson('/app/cfdi-pdf/preview', formFor(chosen));

        if (request === previewRequest) {
            preview.value = response;
        }
    } catch (error) {
        if (request === previewRequest) {
            previewError.value = errorMessage(error, `No pudimos revisar el archivo (${failureCode(error)}). Inténtalo de nuevo.`);
        }
    } finally {
        if (request === previewRequest) {
            previewing.value = false;
        }
    }
}

function formFor(xml) {
    const form = new FormData();
    form.append('xml', xml);

    return form;
}

function errorMessage(error, fallback) {
    return error.payload?.errors?.xml?.[0]
        ?? Object.values(error.payload?.errors ?? {})[0]?.[0]
        ?? fallback;
}

// What failed, in a few words, so a problem can be reported without opening the browser's tools.
function failureCode(error) {
    return error.status ? `error ${error.status}${error.payload?.message ? `: ${error.payload.message}` : ''}` : 'sin conexión con el servidor';
}

function onPicked(event) {
    chooseFile(event.target.files?.[0]);
    // Lets the same file be chosen again after a change.
    event.target.value = '';
}

function onDrop(event) {
    dragging.value = false;
    chooseFile(event.dataTransfer?.files?.[0]);
}

function clearFile() {
    previewRequest++;
    previewing.value = false;
    chooseFile(null);
}

// Options of the document
const includeLogo = ref(props.hasLogo);
const accentColor = ref(props.defaultAccent);
const footerNote = ref('');

// Generating the PDF
const generating = ref(null);
const canGenerate = computed(() => preview.value !== null && generating.value === null && footerNote.value.length <= 300);
let objectUrl = null;

function buildForm() {
    const form = formFor(file.value);
    form.append('include_logo', includeLogo.value ? '1' : '0');
    form.append('accent_color', accentColor.value);

    if (footerNote.value.trim() !== '') {
        form.append('footer_note', footerNote.value.trim());
    }

    return form;
}

async function makePdf(mode) {
    generating.value = mode;
    // A tab opened in the click itself is not blocked by the browser; it is pointed at the PDF when it is ready.
    const tab = mode === 'open' ? window.open('', '_blank') : null;

    try {
        const { blob, filename } = await postFormBlob('/app/cfdi-pdf/generate', buildForm());

        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
        }

        objectUrl = URL.createObjectURL(blob);

        if (mode === 'open') {
            if (tab) {
                tab.location.href = objectUrl;
            } else {
                notifications.warning('Tu navegador bloqueó la nueva pestaña. Permite ventanas emergentes o usa «Generar y descargar PDF».');
            }
        } else {
            const link = document.createElement('a');
            link.href = objectUrl;
            link.download = filename;
            link.click();
            notifications.success(`Listo, descargamos ${filename}.`);
        }
    } catch (error) {
        tab?.close();
        notifications.error(errorMessage(error, `No pudimos generar el PDF (${failureCode(error)}). Inténtalo de nuevo.`));
    } finally {
        generating.value = null;
    }
}

onBeforeUnmount(() => {
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
    }
});

// The date of a CFDI is the local time of the issuer written as text (2026-12-10T14:30:00), so it is not converted.
function formatCfdiDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2}(?::\d{2})?))?/.exec(value ?? '');

    return match ? `${match[3]}/${match[2]}/${match[1]}${match[4] ? ` ${match[4]}` : ''}` : (value ?? '');
}

// Amounts in the currency of the invoice (an invoice in dollars is not shown in pesos).
function formatAmount(amount, currency) {
    try {
        return new Intl.NumberFormat('es-MX', { style: 'currency', currency }).format(amount);
    } catch {
        return `$${Number(amount).toFixed(2)}`;
    }
}

function conceptLabel(concept) {
    return `${concept.cantidad} × ${concept.descripcion}`;
}
</script>

<template>
    <Head title="Factura PDF (XML)" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold mb-1">Factura PDF (XML)</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Sube el XML de una factura timbrada y obtén su representación impresa en PDF, con el logo de tu hotel y el código QR del SAT.
            </p>
        </div>

        <v-row>
            <v-col cols="12" md="7">
                <v-card variant="flat" border class="mb-6" data-tour="cfdi-upload">
                    <v-card-item class="pa-6 pb-2">
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" rounded="lg">
                                <v-icon icon="mdi-file-code-outline" />
                            </v-avatar>
                        </template>
                        <v-card-title class="text-headline-small font-weight-bold">1. Sube el XML</v-card-title>
                    </v-card-item>
                    <v-card-text class="px-6 pb-6">
                        <div
                            class="drop-zone d-flex flex-column align-center text-center rounded-lg pa-6"
                            :class="{ 'drop-zone--active': dragging }"
                            @dragover.prevent="dragging = true"
                            @dragleave.prevent="dragging = false"
                            @drop.prevent="onDrop"
                        >
                            <v-icon icon="mdi-cloud-upload-outline" size="44" color="primary" class="mb-2" />
                            <div class="text-title-medium font-weight-bold mb-1">
                                {{ file ? file.name : 'Arrastra tu archivo XML aquí' }}
                            </div>
                            <div class="text-body-medium text-medium-emphasis mb-4">
                                CFDI 3.3 o 4.0, máximo {{ MAX_SIZE_MB }} MB. El archivo no se guarda en el servidor.
                            </div>
                            <div class="d-flex flex-wrap justify-center ga-3">
                                <v-btn color="primary" variant="flat" size="large" prepend-icon="mdi-file-search-outline" @click="fileInput.click()">
                                    {{ file ? 'Elegir otro XML' : 'Elegir archivo XML' }}
                                </v-btn>
                                <v-btn v-if="file" variant="text" size="large" prepend-icon="mdi-close" @click="clearFile">
                                    Quitar
                                </v-btn>
                            </div>
                            <input ref="fileInput" type="file" accept=".xml,text/xml,application/xml" class="d-none" @change="onPicked">
                        </div>

                        <v-progress-linear v-if="previewing" indeterminate color="primary" class="mt-4" />

                        <v-alert
                            v-if="previewError"
                            type="error"
                            variant="tonal"
                            border="start"
                            class="mt-4"
                            data-testid="cfdi-error"
                        >
                            {{ previewError }}
                        </v-alert>
                    </v-card-text>
                </v-card>

                <v-card v-if="preview" variant="flat" border class="mb-6" data-testid="cfdi-preview">
                    <v-card-item class="pa-6 pb-2">
                        <template #prepend>
                            <v-avatar color="success" variant="tonal" rounded="lg">
                                <v-icon icon="mdi-check-decagram-outline" />
                            </v-avatar>
                        </template>
                        <v-card-title class="text-headline-small font-weight-bold">Revisa tu factura</v-card-title>
                        <v-card-subtitle class="text-body-large">
                            CFDI {{ preview.version }} · {{ preview.tipo_de_comprobante_label }}
                        </v-card-subtitle>
                    </v-card-item>
                    <v-card-text class="px-6 pb-6">
                        <v-row dense>
                            <v-col cols="12" sm="6">
                                <div class="text-label-medium text-medium-emphasis">Emisor</div>
                                <div class="text-title-medium font-weight-bold text-wrap">{{ preview.emisor.nombre }}</div>
                                <div class="text-body-medium">{{ preview.emisor.rfc }}</div>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <div class="text-label-medium text-medium-emphasis">Receptor</div>
                                <div class="text-title-medium font-weight-bold text-wrap">{{ preview.receptor.nombre }}</div>
                                <div class="text-body-medium">{{ preview.receptor.rfc }}</div>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <div class="text-label-medium text-medium-emphasis">Folio fiscal (UUID)</div>
                                <div class="text-body-medium font-weight-bold uuid">{{ preview.uuid }}</div>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <div class="text-label-medium text-medium-emphasis">Fecha y folio</div>
                                <div class="text-body-medium">
                                    {{ formatCfdiDate(preview.fecha) }}
                                    <span v-if="preview.serie || preview.folio"> · {{ [preview.serie, preview.folio].filter(Boolean).join(' ') }}</span>
                                </div>
                            </v-col>
                        </v-row>

                        <v-divider class="my-4" />

                        <div class="text-label-medium text-medium-emphasis mb-1">Conceptos ({{ preview.conceptos.length }})</div>
                        <v-list density="compact" class="pa-0 bg-transparent">
                            <v-list-item v-for="(concept, index) in preview.conceptos" :key="index" class="px-0">
                                <v-list-item-title class="text-wrap">{{ conceptLabel(concept) }}</v-list-item-title>
                                <template #append>
                                    <span class="font-weight-bold">{{ formatAmount(concept.importe, preview.moneda) }}</span>
                                </template>
                            </v-list-item>
                        </v-list>

                        <v-divider class="my-4" />

                        <div class="d-flex flex-wrap align-baseline justify-space-between ga-2">
                            <span class="text-title-medium">Total</span>
                            <span class="text-headline-small font-weight-bold">{{ formatAmount(preview.total, preview.moneda) }} {{ preview.moneda }}</span>
                        </div>
                        <div class="text-body-medium text-medium-emphasis text-right">{{ preview.total_en_letra }}</div>
                    </v-card-text>
                </v-card>
            </v-col>

            <v-col cols="12" md="5">
                <v-card variant="flat" border class="mb-6" data-tour="cfdi-options">
                    <v-card-item class="pa-6 pb-2">
                        <template #prepend>
                            <v-avatar color="secondary" variant="tonal" rounded="lg">
                                <v-icon icon="mdi-palette-outline" />
                            </v-avatar>
                        </template>
                        <v-card-title class="text-headline-small font-weight-bold">2. Personaliza</v-card-title>
                    </v-card-item>
                    <v-card-text class="px-6 pb-6">
                        <v-switch
                            v-model="includeLogo"
                            color="primary"
                            inset
                            hide-details
                            label="Incluir logo del hotel"
                            :disabled="!hasLogo"
                        />
                        <v-alert v-if="!hasLogo" type="info" variant="tonal" density="compact" class="mt-2 mb-2">
                            Aún no has subido el logo de tu hotel. Súbelo en
                            <LinkBtn v-if="can.manage_settings" href="/app/settings" variant="text" size="small" class="px-1">Configuración → Logo del hotel</LinkBtn>
                            <strong v-else>Configuración → Logo del hotel</strong>
                            (lo hace el Dueño). Mientras tanto el PDF muestra el nombre del hotel.
                        </v-alert>

                        <div class="text-label-large font-weight-bold mt-4 mb-2">Color de acento</div>
                        <div class="d-flex flex-wrap ga-3" role="radiogroup" aria-label="Color de acento del PDF">
                            <button
                                v-for="palette in palettes"
                                :key="palette.value"
                                type="button"
                                role="radio"
                                class="swatch rounded-circle d-flex align-center justify-center"
                                :class="{ 'swatch--selected': accentColor === palette.value }"
                                :style="{ backgroundColor: palette.value }"
                                :aria-checked="accentColor === palette.value"
                                :aria-label="palette.label"
                                :title="palette.label"
                                @click="accentColor = palette.value"
                            >
                                <v-icon v-if="accentColor === palette.value" icon="mdi-check" color="white" size="22" />
                            </button>
                        </div>

                        <v-textarea
                            v-model="footerNote"
                            label="Nota adicional en el PDF (opcional)"
                            placeholder="Por ejemplo: Reserva RES-0042"
                            rows="2"
                            auto-grow
                            counter="300"
                            :error-messages="footerNote.length > 300 ? 'La nota es muy larga, usa máximo 300 caracteres.' : undefined"
                            class="mt-6"
                        />
                    </v-card-text>
                </v-card>

                <v-card variant="flat" border>
                    <v-card-text class="pa-6 d-flex flex-column ga-3">
                        <v-btn
                            color="primary"
                            variant="flat"
                            size="x-large"
                            block
                            prepend-icon="mdi-file-pdf-box"
                            :loading="generating === 'download'"
                            :disabled="!canGenerate"
                            data-tour="btn-generate-cfdi-pdf"
                            @click="makePdf('download')"
                        >
                            Generar y descargar PDF
                        </v-btn>
                        <v-btn
                            variant="outlined"
                            color="primary"
                            size="large"
                            block
                            prepend-icon="mdi-open-in-new"
                            :loading="generating === 'open'"
                            :disabled="!canGenerate"
                            @click="makePdf('open')"
                        >
                            Abrir en nueva pestaña
                        </v-btn>
                        <p v-if="!preview" class="text-body-medium text-medium-emphasis text-center mb-0">
                            Sube un XML válido para poder generar el PDF.
                        </p>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>

<style scoped>
.drop-zone {
    border: 2px dashed rgba(var(--v-border-color), 0.5);
    background: rgb(var(--v-theme-surface-variant));
    transition: border-color 0.15s, background-color 0.15s;
}

.drop-zone--active {
    border-color: rgb(var(--v-theme-primary));
}

.uuid {
    overflow-wrap: anywhere;
}

.swatch {
    width: 40px;
    height: 40px;
    border: 3px solid transparent;
    cursor: pointer;
    outline-offset: 2px;
}

.swatch--selected {
    border-color: rgb(var(--v-theme-surface));
    box-shadow: 0 0 0 2px rgb(var(--v-theme-on-surface));
}

.swatch:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
}
</style>
