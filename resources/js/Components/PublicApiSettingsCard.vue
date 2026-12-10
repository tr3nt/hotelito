<script setup>
import { computed, ref, watch } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';
import { useNotificationStore } from '../Stores/notification';
import { requestJson } from '../utils/http';

const props = defineProps({
    // `public_api_enabled`, `public_api_key_prefix` and `allowed_web_origins` of the hotel.
    settings: { type: Object, required: true },
    // Whether the hotel has spaces, to show the event examples.
    hasSpaces: { type: Boolean, default: false },
});

const notifications = useNotificationStore();

const enabled = ref(props.settings.public_api_enabled === true);
const origins = ref([...(props.settings.allowed_web_origins ?? [])]);
const keyPrefix = ref(props.settings.public_api_key_prefix ?? null);

// What is saved on the server, to know when there is something to save.
const saved = ref({ enabled: enabled.value, origins: [...origins.value] });
const errors = ref({});
const saving = ref(false);
const isDirty = computed(
    () => enabled.value !== saved.value.enabled || origins.value.join('\n') !== saved.value.origins.join('\n'),
);

const maskedPrefix = computed(() => (keyPrefix.value ? `${keyPrefix.value}••••••••` : null));
const originsError = computed(() => {
    const key = Object.keys(errors.value).find((name) => name.startsWith('allowed_web_origins'));

    return key ? errors.value[key][0] : undefined;
});

// Origins are saved without a trailing slash and in lowercase, the way a browser sends them.
function normalizeOrigin(origin) {
    return String(origin).trim().replace(/\/+$/, '').toLowerCase();
}

watch(origins, (current) => {
    const normalized = [...new Set(current.map(normalizeOrigin).filter((origin) => origin !== ''))];

    if (normalized.join('\n') !== current.join('\n')) {
        origins.value = normalized;
    }
});

async function save() {
    saving.value = true;
    errors.value = {};

    try {
        const response = await requestJson('PATCH', '/app/settings/public-api', {
            public_api_enabled: enabled.value,
            allowed_web_origins: origins.value,
        });

        enabled.value = response.public_api_enabled;
        origins.value = response.allowed_web_origins;
        saved.value = { enabled: enabled.value, origins: [...origins.value] };
        notifications.success(response.message);
    } catch (error) {
        if (error.status === 422) {
            errors.value = error.payload?.errors ?? {};
        } else {
            notifications.error('No pudimos guardar la configuración. Inténtalo de nuevo.');
        }
    } finally {
        saving.value = false;
    }
}

// API key. The plain key comes in the JSON answer of the server only once and is never stored by the page.
const newKey = ref(null);
const generating = ref(false);
const confirmOpen = ref(false);
const keyCopied = ref(false);
let keyCopiedTimer = null;

function askGenerate() {
    if (keyPrefix.value) {
        confirmOpen.value = true;

        return;
    }

    generateKey();
}

async function generateKey() {
    generating.value = true;

    try {
        const response = await requestJson('POST', '/app/settings/public-api/generate-key');

        newKey.value = response.api_key;
        keyPrefix.value = response.api_key_prefix;
        keyCopied.value = false;
        confirmOpen.value = false;
        notifications.success(response.message);
    } catch {
        notifications.error('No pudimos generar la llave. Inténtalo de nuevo.');
    } finally {
        generating.value = false;
    }
}

async function copyKey() {
    if (await copyText(newKey.value)) {
        keyCopied.value = true;
        clearTimeout(keyCopiedTimer);
        keyCopiedTimer = setTimeout(() => (keyCopied.value = false), 2500);
    }
}

async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        notifications.error('No pudimos copiar. Selecciona el texto y cópialo a mano.');

        return false;
    }
}

// Connection examples.
const baseUrl = `${window.location.origin}/api/v1/public`;
const copiedExample = ref(null);
let exampleTimer = null;

function daysFromToday(days) {
    const date = new Date();
    date.setDate(date.getDate() + days);

    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

const checkIn = daysFromToday(30);
const checkOut = daysFromToday(32);
const eventDate = daysFromToday(60);

function fetchExample(method, path, body = null) {
    const lines = [
        `const response = await fetch('${baseUrl}${path}', {`,
        `  method: '${method}',`,
        '  headers: {',
        "    'X-Hotel-Api-Key': 'TU_API_KEY',",
        "    'Accept': 'application/json',",
        ...(body ? ["    'Content-Type': 'application/json',"] : []),
        '  },',
        ...(body ? [`  body: JSON.stringify(${JSON.stringify(body, null, 2).replace(/\n/g, '\n  ')}),`] : []),
        '});',
        'const data = await response.json();',
    ];

    return lines.join('\n');
}

const examples = computed(() => [
    {
        id: 'availability',
        title: '1. Consultar disponibilidad de habitaciones',
        note: 'Devuelve los tipos de habitación con cuartos libres y el precio noche por noche.',
        code: fetchExample('GET', `/availability?check_in=${checkIn}&check_out=${checkOut}&guests=2`),
    },
    {
        id: 'reservation',
        title: '2. Crear una solicitud de reserva',
        note: 'Queda como «Pendiente de confirmación». El precio lo calcula el servidor. Deja vacío el campo oculto «website»: solo los bots lo llenan.',
        code: fetchExample('POST', '/reservations', {
            room_type_id: 1,
            check_in: checkIn,
            check_out: checkOut,
            guests_count: 2,
            guest_name: 'Ana Ramírez',
            guest_phone: '444 123 4567',
            guest_email: 'ana@correo.mx',
            notes: 'Llegamos tarde',
            website: '',
        }),
    },
    ...(props.hasSpaces
        ? [
              {
                  id: 'spaces',
                  title: '3. Consultar espacios para eventos',
                  note: 'Sin parámetros devuelve el catálogo. Con fecha y horario indica si cada espacio está disponible y su precio estimado.',
                  code: fetchExample('GET', `/spaces?event_date=${eventDate}&start_time=14:00&end_time=22:00&guests_count=60`),
              },
              {
                  id: 'space-booking',
                  title: '4. Solicitar un evento',
                  note: 'Queda como «Por aprobar» hasta que el hotel lo confirme.',
                  code: fetchExample('POST', '/space-bookings', {
                      space_id: 1,
                      event_name: 'Boda Familia López',
                      event_date: eventDate,
                      start_time: '14:00',
                      end_time: '22:00',
                      client_name: 'Familia López',
                      client_phone: '55 1234 5678',
                      client_email: 'lopez@correo.mx',
                      guests_count: 60,
                      notes: 'Con mariachi',
                      website: '',
                  }),
              },
          ]
        : []),
]);

async function copyExample(example) {
    if (await copyText(example.code)) {
        copiedExample.value = example.id;
        clearTimeout(exampleTimer);
        exampleTimer = setTimeout(() => (copiedExample.value = null), 2500);
    }
}
</script>

<template>
    <v-card variant="flat" border class="mb-6" data-tour="card-public-api">
        <v-card-item class="pa-6 pb-2">
            <template #prepend>
                <v-avatar color="secondary" variant="tonal" rounded="lg">
                    <v-icon icon="mdi-web" />
                </v-avatar>
            </template>
            <v-card-title class="text-headline-small font-weight-bold">Integración web</v-card-title>
            <v-card-subtitle class="text-body-large text-wrap">
                Conecta el sitio web de tu hotel para mostrar disponibilidad y recibir solicitudes de reserva y de eventos.
            </v-card-subtitle>
        </v-card-item>

        <v-card-text class="px-6 pb-6">
            <v-switch
                v-model="enabled"
                color="primary"
                inset
                hide-details="auto"
                label="Activar integración con sitio web externo"
                :disabled="!keyPrefix"
                :error-messages="errors.public_api_enabled"
                class="mb-1"
                data-tour="public-api-switch"
            />
            <p v-if="!keyPrefix" class="text-body-medium text-medium-emphasis mb-4">
                Primero genera tu API Key para poder activar la integración.
            </p>

            <h3 class="text-title-medium font-weight-bold mt-4 mb-2">API Key</h3>
            <div class="d-flex flex-column flex-sm-row align-sm-center ga-3 mb-4">
                <div class="api-key-status flex-grow-1 rounded border pa-3 bg-surface-variant">
                    <span v-if="maskedPrefix" class="api-key-text" data-testid="api-key-prefix">{{ maskedPrefix }}</span>
                    <span v-else class="text-medium-emphasis">Aún no has generado una API Key</span>
                </div>
                <v-btn
                    :color="keyPrefix ? 'warning' : 'primary'"
                    variant="flat"
                    size="large"
                    prepend-icon="mdi-key-outline"
                    :loading="generating"
                    data-tour="btn-generate-api-key"
                    @click="askGenerate"
                >
                    {{ keyPrefix ? 'Regenerar API Key' : 'Generar API Key' }}
                </v-btn>
            </div>

            <v-alert
                v-if="newKey"
                color="success"
                variant="tonal"
                border="start"
                icon="mdi-shield-key-outline"
                closable
                close-label="Cerrar aviso"
                class="mb-4"
                @click:close="newKey = null"
            >
                <div class="text-title-medium font-weight-bold mb-2">Tu nueva API Key</div>
                <div class="api-key-box rounded border pa-3 mb-3 bg-surface">
                    <code class="api-key-text" data-testid="api-key-plain">{{ newKey }}</code>
                </div>
                <div class="d-flex flex-column flex-sm-row align-sm-center ga-3">
                    <v-btn
                        :color="keyCopied ? 'success' : 'primary'"
                        variant="flat"
                        :prepend-icon="keyCopied ? 'mdi-check' : 'mdi-content-copy'"
                        @click="copyKey"
                    >
                        {{ keyCopied ? 'Copiada' : 'Copiar llave' }}
                    </v-btn>
                    <span class="text-body-medium">
                        Guarda esta llave en un lugar seguro. Por seguridad no se volverá a mostrar.
                    </span>
                </div>
            </v-alert>

            <h3 class="text-title-medium font-weight-bold mt-4 mb-2">Dominios permitidos</h3>
            <v-combobox
                v-model="origins"
                multiple
                chips
                closable-chips
                clearable
                label="Sitios web permitidos (opcional)"
                placeholder="https://hotelposada.com"
                hint="Opcional. Si lo dejas vacío se permiten peticiones desde cualquier origen; si agregas dominios, solo esos sitios podrán consultar tu API desde el navegador."
                persistent-hint
                :delimiters="[',', ' ']"
                :error-messages="originsError"
                class="mb-4"
                data-tour="public-api-origins"
            />

            <div class="d-flex justify-end">
                <v-btn
                    color="primary"
                    variant="flat"
                    size="large"
                    prepend-icon="mdi-content-save-outline"
                    :loading="saving"
                    :disabled="!isDirty"
                    @click="save"
                >
                    Guardar configuración
                </v-btn>
            </div>

            <v-expansion-panels class="mt-6" data-tour="public-api-examples">
                <v-expansion-panel>
                    <v-expansion-panel-title class="text-title-medium font-weight-bold">
                        <v-icon icon="mdi-code-braces" class="mr-2" />
                        Ver ejemplos de conexión
                    </v-expansion-panel-title>
                    <v-expansion-panel-text>
                        <p class="text-body-large mb-1">
                            URL base:
                            <code class="inline-code rounded px-2 py-1 bg-surface-variant">{{ baseUrl }}</code>
                        </p>
                        <p class="text-body-large mb-4">
                            Cabecera requerida:
                            <code class="inline-code rounded px-2 py-1 bg-surface-variant">X-Hotel-Api-Key</code>
                            con tu API Key. Reemplaza <code class="inline-code">TU_API_KEY</code> en los ejemplos.
                        </p>

                        <div v-for="example in examples" :key="example.id" class="mb-5">
                            <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-1">
                                <h4 class="text-title-small font-weight-bold">{{ example.title }}</h4>
                                <v-btn
                                    size="small"
                                    variant="tonal"
                                    :color="copiedExample === example.id ? 'success' : 'primary'"
                                    :prepend-icon="copiedExample === example.id ? 'mdi-check' : 'mdi-content-copy'"
                                    @click="copyExample(example)"
                                >
                                    {{ copiedExample === example.id ? 'Copiado' : 'Copiar' }}
                                </v-btn>
                            </div>
                            <p class="text-body-medium text-medium-emphasis mb-2">{{ example.note }}</p>
                            <pre class="code-block rounded border pa-3 bg-surface-variant" tabindex="0"><code>{{ example.code }}</code></pre>
                        </div>
                    </v-expansion-panel-text>
                </v-expansion-panel>
            </v-expansion-panels>
        </v-card-text>

        <ConfirmDialog
            v-model="confirmOpen"
            title="¿Regenerar tu API Key?"
            message="La llave anterior dejará de funcionar de inmediato. Tu sitio web no podrá conectarse hasta que uses la llave nueva."
            confirm-text="Sí, regenerar"
            cancel-text="Cancelar"
            color="warning"
            :loading="generating"
            @confirm="generateKey"
        />
    </v-card>
</template>

<style scoped>
.api-key-text,
.inline-code,
.code-block {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
}

.api-key-text {
    overflow-wrap: anywhere;
    font-size: 1rem;
    color: rgb(var(--v-theme-on-surface));
}

.code-block {
    margin: 0;
    overflow-x: auto;
    font-size: 0.8125rem;
    line-height: 1.5;
    color: rgb(var(--v-theme-on-surface));
}

.code-block code {
    font-family: inherit;
    white-space: pre;
}
</style>
