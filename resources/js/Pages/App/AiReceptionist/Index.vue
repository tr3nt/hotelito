<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import { useNotificationStore } from '../../../Stores/notification';
import { formatDateTime } from '../../../utils/format';
import { usePermissions } from '../../../utils/permissions';

defineOptions({ layout: AppLayout });

const props = defineProps({
    conversations: { type: Array, required: true },
    selected: { type: Object, default: null },
    timeline: { type: Array, required: true },
    aiInstructions: { type: String, default: null },
    isConfigured: { type: Boolean, required: true },
    whatsapp: { type: Object, default: null },
    telegram: { type: Object, default: null },
});

const page = usePage();
const can = usePermissions();
const notifications = useNotificationStore();

const draft = ref('');
const pending = ref(null);
const sending = ref(false);
const creating = ref(false);
const closing = ref(false);
const chatArea = ref(null);

const resuming = ref(false);
const canSend = computed(() => props.isConfigured && props.selected?.panel_can_send === true);

const hotelTimezone = computed(() => page.props.auth.hotel?.timezone ?? 'America/Mexico_City');

function formatTime(isoDate) {
    if (!isoDate) {
        return '';
    }

    return new Intl.DateTimeFormat('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: hotelTimezone.value,
    }).format(new Date(isoDate));
}

// The enum color "grey" is too light for white text, so closed conversations use a darker grey.
function statusColor(color) {
    return color === 'grey' ? 'grey-darken-2' : color;
}

function conversationTitle(conversation) {
    if (conversation.is_test) {
        return 'Consulta al asistente';
    }

    return conversation.guest_name ?? conversation.guest_phone ?? 'Conversación';
}

function conversationSubtitle(conversation) {
    const phone = !conversation.is_test && conversation.guest_phone ? `${conversation.guest_phone} · ` : '';

    return `${phone}${formatDateTime(conversation.last_message_at ?? conversation.created_at)}`;
}

function openConversation(conversation) {
    if (conversation.id === props.selected?.id) {
        return;
    }

    router.get('/app/ai-receptionist', { conversation: conversation.id }, { preserveScroll: true });
}

function createConversation() {
    router.post('/app/ai-receptionist/conversations', {}, {
        onStart: () => {
            creating.value = true;
        },
        onFinish: () => {
            creating.value = false;
        },
    });
}

function closeConversation() {
    router.patch(`/app/ai-receptionist/conversations/${props.selected.id}/close`, {}, {
        preserveScroll: true,
        onStart: () => {
            closing.value = true;
        },
        onFinish: () => {
            closing.value = false;
        },
    });
}

function resumeConversation() {
    router.patch(`/app/ai-receptionist/conversations/${props.selected.id}/resume`, {}, {
        preserveScroll: true,
        onStart: () => {
            resuming.value = true;
        },
        onFinish: () => {
            resuming.value = false;
        },
    });
}

// Who writes in a chat: the user of the panel, a member of the team on Telegram, or a guest.
function senderLabel(conversation) {
    if (conversation.is_test) {
        return 'Tú';
    }

    return conversation.is_internal ? (conversation.guest_name ?? 'Equipo') : 'Huésped';
}

// The AI talks to the team as the assistant and to guests as the receptionist.
function assistantLabel(conversation) {
    return conversation.is_internal ? 'Asistente IA' : 'Recepcionista IA';
}

// Icon, color and name of the channel a conversation came through.
function channelOf(conversation) {
    if (conversation.is_whatsapp) {
        return { icon: 'mdi-whatsapp', color: 'success', label: 'WhatsApp' };
    }

    if (conversation.is_telegram) {
        return { icon: 'mdi-send-circle-outline', color: 'info', label: 'Telegram' };
    }

    return { icon: 'mdi-robot-outline', color: 'secondary', label: 'Asistente' };
}

// Chats of other people (guests or the team on WhatsApp or Telegram) are read here, never written.
function isExternalChat(conversation) {
    return conversation.is_whatsapp || conversation.is_telegram;
}

function send() {
    const text = draft.value.trim();

    if (text === '' || sending.value || !canSend.value) {
        return;
    }

    draft.value = '';
    pending.value = text;
    sending.value = true;

    router.post(`/app/ai-receptionist/conversations/${props.selected.id}/messages`, { message: text }, {
        preserveScroll: true,
        onSuccess: (newPage) => {
            // The server drops the message when the AI could not answer, so the user can send it again.
            if (newPage.props.flash?.error) {
                draft.value = text;
            }
        },
        onError: (errors) => {
            draft.value = text;
            notifications.error(errors.message ?? 'No pudimos enviar tu mensaje. Inténtalo de nuevo.');
        },
        onFinish: () => {
            sending.value = false;
            pending.value = null;
        },
    });
}

function scrollToBottom() {
    if (chatArea.value) {
        chatArea.value.scrollTop = chatArea.value.scrollHeight;
    }
}

watch(() => [props.timeline.length, props.selected?.id, pending.value, sending.value], () => nextTick(scrollToBottom));
onMounted(() => nextTick(scrollToBottom));

// WhatsApp Cloud API connection (owner only)
const whatsappForm = useForm({
    whatsapp_enabled: props.whatsapp?.enabled ?? false,
    whatsapp_phone_number_id: props.whatsapp?.phone_number_id ?? '',
    whatsapp_access_token: '',
});
const whatsappOpen = ref(undefined);
const showToken = ref(false);

function saveWhatsapp() {
    whatsappForm.put('/app/ai-receptionist/whatsapp', {
        preserveScroll: true,
        onSuccess: () => {
            whatsappForm.reset('whatsapp_access_token');
            showToken.value = false;
        },
    });
}

async function copyWebhookUrl() {
    try {
        await navigator.clipboard.writeText(props.whatsapp.webhook_url);
        notifications.success('Copiamos la dirección del webhook.');
    } catch {
        notifications.error('No pudimos copiar la dirección. Selecciónala y cópiala a mano.');
    }
}

// Telegram bot connection (owner only)
const telegramForm = useForm({
    telegram_enabled: props.telegram?.enabled ?? false,
    telegram_bot_token: '',
});
const telegramOpen = ref(undefined);
const showTelegramToken = ref(false);
const syncingTelegram = ref(false);

function saveTelegram() {
    telegramForm.put('/app/ai-receptionist/telegram', {
        preserveScroll: true,
        onSuccess: () => {
            telegramForm.reset('telegram_bot_token');
            showTelegramToken.value = false;
        },
    });
}

function syncTelegramWebhook() {
    router.post('/app/ai-receptionist/telegram/sync-webhook', {}, {
        preserveScroll: true,
        onStart: () => {
            syncingTelegram.value = true;
        },
        onFinish: () => {
            syncingTelegram.value = false;
        },
    });
}

async function copyTelegramWebhookUrl() {
    try {
        await navigator.clipboard.writeText(props.telegram.webhook_url);
        notifications.success('Copiamos la dirección del webhook.');
    } catch {
        notifications.error('No pudimos copiar la dirección. Selecciónala y cópiala a mano.');
    }
}

// Instructions the owner gives to the AI
const instructionsForm = useForm({ ai_instructions: props.aiInstructions ?? '' });
const instructionsOpen = ref(props.aiInstructions ? 0 : undefined);

function saveInstructions() {
    instructionsForm.put('/app/ai-receptionist/instructions', { preserveScroll: true });
}
</script>

<template>
    <Head title="Asistente IA" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold">Asistente IA</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Pregúntale por habitaciones, huéspedes, insumos y llegadas del día, o pídele crear una reserva. Las reservas que cree quedan pendientes para que las confirmes.
                También atiende a tus huéspedes por WhatsApp y Telegram, y a tu equipo por Telegram.
            </p>
        </div>

        <v-alert
            v-if="!isConfigured"
            type="info"
            variant="tonal"
            icon="mdi-key-outline"
            class="mb-6"
            title="Falta conectar la inteligencia artificial"
        >
            Para usar el asistente agrega <strong>OPENROUTER_API_KEY</strong> en el archivo <strong>.env</strong> del servidor
            y vuelve a abrir esta página. Mientras tanto puedes revisar las conversaciones anteriores.
        </v-alert>

        <v-row>
            <!-- Conversations and instructions -->
            <v-col cols="12" md="4">
                <v-btn
                    color="primary"
                    variant="flat"
                    size="x-large"
                    block
                    prepend-icon="mdi-chat-plus-outline"
                    :loading="creating"
                    class="mb-4"
                    @click="createConversation"
                >
                    Nueva consulta
                </v-btn>

                <v-card variant="flat" border class="mb-4">
                    <v-card-title class="text-title-large font-weight-bold pt-4">Conversaciones</v-card-title>

                    <v-card-text v-if="conversations.length === 0" class="text-body-large text-medium-emphasis">
                        Todavía no hay conversaciones. Empieza una consulta y pregúntale algo al asistente.
                    </v-card-text>

                    <v-list v-else class="py-0 conversation-list" aria-label="Conversaciones">
                        <v-list-item
                            v-for="conversation in conversations"
                            :key="conversation.id"
                            :active="conversation.id === selected?.id"
                            color="primary"
                            class="py-3"
                            @click="openConversation(conversation)"
                        >
                            <template #prepend>
                                <v-avatar :color="channelOf(conversation).color" size="40">
                                    <v-icon :icon="channelOf(conversation).icon" color="white" />
                                </v-avatar>
                            </template>
                            <v-list-item-title class="text-wrap font-weight-bold">{{ conversationTitle(conversation) }}</v-list-item-title>
                            <v-list-item-subtitle class="text-wrap">{{ conversationSubtitle(conversation) }}</v-list-item-subtitle>
                            <div class="d-flex flex-wrap ga-2 mt-2">
                                <v-chip :color="statusColor(conversation.status_color)" variant="flat" size="small" class="font-weight-bold">
                                    {{ conversation.status_label }}
                                </v-chip>
                                <v-chip
                                    :color="isExternalChat(conversation) ? channelOf(conversation).color : undefined"
                                    variant="outlined"
                                    size="small"
                                    class="font-weight-bold"
                                    :prepend-icon="channelOf(conversation).icon"
                                >
                                    {{ channelOf(conversation).label }}
                                </v-chip>
                                <v-chip
                                    v-if="conversation.is_telegram"
                                    variant="outlined"
                                    size="small"
                                    class="font-weight-bold"
                                >
                                    {{ conversation.is_internal ? 'Equipo' : 'Huésped' }}
                                </v-chip>
                            </div>
                        </v-list-item>
                    </v-list>
                </v-card>

                <v-expansion-panels v-model="instructionsOpen" variant="accordion">
                    <v-expansion-panel rounded="xl">
                        <v-expansion-panel-title class="text-title-medium font-weight-bold">
                            <v-icon icon="mdi-text-box-edit-outline" class="mr-3" />
                            Instrucciones para la IA
                        </v-expansion-panel-title>
                        <v-expansion-panel-text>
                            <p class="text-body-large text-medium-emphasis mb-4">
                                Escribe lo que quieras que el asistente (y la recepcionista de WhatsApp y Telegram) sepa de tu hotel, además de tus datos, horarios, políticas y habitaciones.
                            </p>
                            <v-textarea
                                v-model="instructionsForm.ai_instructions"
                                label="Instrucciones o preguntas frecuentes"
                                placeholder="Ejemplo: Aceptamos mascotas pequeñas con costo de $200 MXN. El desayuno está incluido de 8:00 a 10:30."
                                rows="5"
                                auto-grow
                                counter="3000"
                                maxlength="3000"
                                :readonly="!can.manage_settings"
                                :error-messages="instructionsForm.errors.ai_instructions"
                            />
                            <v-btn
                                v-if="can.manage_settings"
                                color="secondary"
                                variant="flat"
                                size="large"
                                prepend-icon="mdi-content-save-outline"
                                :loading="instructionsForm.processing"
                                :disabled="!instructionsForm.isDirty"
                                @click="saveInstructions"
                            >
                                Guardar instrucciones
                            </v-btn>
                            <p v-else class="text-body-medium text-medium-emphasis">
                                Solo el dueño del hotel puede cambiar estas instrucciones.
                            </p>
                        </v-expansion-panel-text>
                    </v-expansion-panel>
                </v-expansion-panels>
                <v-expansion-panels v-if="can.manage_settings && whatsapp" v-model="whatsappOpen" variant="accordion" class="mt-4">
                    <v-expansion-panel rounded="xl">
                        <v-expansion-panel-title class="text-title-medium font-weight-bold">
                            <v-icon icon="mdi-whatsapp" color="success" class="mr-3" />
                            Conexión con WhatsApp Cloud API
                            <v-chip
                                :color="whatsapp.enabled ? 'success' : undefined"
                                variant="flat"
                                size="small"
                                class="ml-3 font-weight-bold"
                            >
                                {{ whatsapp.enabled ? 'Activa' : 'Apagada' }}
                            </v-chip>
                        </v-expansion-panel-title>
                        <v-expansion-panel-text>
                            <v-alert
                                v-if="!whatsapp.is_server_ready"
                                type="warning"
                                variant="tonal"
                                density="comfortable"
                                class="mb-4"
                            >
                                Falta <strong>WHATSAPP_VERIFY_TOKEN</strong> en el archivo <strong>.env</strong> del servidor. Sin él, Meta no podrá verificar tu webhook.
                            </v-alert>
                            <p class="text-body-large text-medium-emphasis mb-4">
                                En Meta for Developers abre WhatsApp, Configuración, y pega esta dirección como URL de devolución de llamada. Suscríbete al campo <strong>messages</strong>.
                            </p>
                            <v-text-field
                                :model-value="whatsapp.webhook_url"
                                label="Dirección del webhook"
                                readonly
                                persistent-hint
                                hint="Usa el mismo token de verificación que pusiste en el servidor."
                                class="mb-4"
                            >
                                <template #append-inner>
                                    <v-btn
                                        icon="mdi-content-copy"
                                        variant="text"
                                        size="small"
                                        aria-label="Copiar dirección del webhook"
                                        @click="copyWebhookUrl"
                                    />
                                </template>
                            </v-text-field>
                            <v-switch
                                v-model="whatsappForm.whatsapp_enabled"
                                color="success"
                                label="Activar Recepcionista IA en WhatsApp"
                                hide-details
                                inset
                                class="mb-2"
                            />
                            <v-text-field
                                v-model="whatsappForm.whatsapp_phone_number_id"
                                label="Phone Number ID"
                                inputmode="numeric"
                                maxlength="32"
                                persistent-hint
                                hint="Lo encuentras en Meta, en WhatsApp, Configuración de la API."
                                :error-messages="whatsappForm.errors.whatsapp_phone_number_id"
                                class="mb-4"
                            />
                            <v-text-field
                                v-model="whatsappForm.whatsapp_access_token"
                                label="Access Token"
                                :type="showToken ? 'text' : 'password'"
                                autocomplete="off"
                                persistent-hint
                                :hint="whatsapp.has_whatsapp_token
                                    ? 'Ya hay un token guardado. Déjalo vacío para conservarlo o escribe uno nuevo para cambiarlo.'
                                    : 'Pega aquí el token permanente de tu aplicación de Meta.'"
                                :append-inner-icon="showToken ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                                :error-messages="whatsappForm.errors.whatsapp_access_token"
                                class="mb-2"
                                @click:append-inner="showToken = !showToken"
                            >
                                <template v-if="whatsapp.has_whatsapp_token" #prepend-inner>
                                    <v-chip color="success" variant="tonal" size="small" prepend-icon="mdi-check-circle-outline" class="font-weight-bold">
                                        Token guardado
                                    </v-chip>
                                </template>
                            </v-text-field>
                            <v-btn
                                color="secondary"
                                variant="flat"
                                size="large"
                                block
                                prepend-icon="mdi-content-save-outline"
                                :loading="whatsappForm.processing"
                                class="mt-4"
                                @click="saveWhatsapp"
                            >
                                Guardar conexión
                            </v-btn>
                        </v-expansion-panel-text>
                    </v-expansion-panel>
                </v-expansion-panels>

                <v-expansion-panels v-if="can.manage_settings && telegram" v-model="telegramOpen" variant="accordion" class="mt-4">
                    <v-expansion-panel rounded="xl">
                        <v-expansion-panel-title class="text-title-medium font-weight-bold">
                            <v-icon icon="mdi-send-circle-outline" color="info" class="mr-3" />
                            Conexión con Telegram
                            <v-chip
                                :color="telegram.enabled ? 'success' : undefined"
                                variant="flat"
                                size="small"
                                class="ml-3 font-weight-bold"
                            >
                                {{ telegram.enabled ? 'Activa' : 'Apagada' }}
                            </v-chip>
                        </v-expansion-panel-title>
                        <v-expansion-panel-text>
                            <p class="text-body-large text-medium-emphasis mb-4">
                                Crea tu bot con <strong>@BotFather</strong> en Telegram y pega aquí su token. Quien esté en tu equipo y tenga su ID de Telegram
                                en la sección Equipo usará al bot como asistente. Cualquier otra persona será atendida como huésped.
                            </p>
                            <v-switch
                                v-model="telegramForm.telegram_enabled"
                                color="success"
                                label="Activar bot de Telegram"
                                hide-details
                                inset
                                class="mb-2"
                                :error-messages="telegramForm.errors.telegram_enabled"
                            />
                            <v-text-field
                                v-model="telegramForm.telegram_bot_token"
                                label="Bot Token"
                                :type="showTelegramToken ? 'text' : 'password'"
                                autocomplete="off"
                                persistent-hint
                                :hint="telegram.has_telegram_token
                                    ? 'Ya hay un token guardado. Déjalo vacío para conservarlo o escribe uno nuevo para cambiarlo.'
                                    : 'Pega aquí el token que te dio @BotFather.'"
                                :append-inner-icon="showTelegramToken ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                                :error-messages="telegramForm.errors.telegram_bot_token"
                                class="mb-4"
                                @click:append-inner="showTelegramToken = !showTelegramToken"
                            >
                                <template v-if="telegram.has_telegram_token" #prepend-inner>
                                    <v-chip color="success" variant="tonal" size="small" prepend-icon="mdi-check-circle-outline" class="font-weight-bold">
                                        Token guardado
                                    </v-chip>
                                </template>
                            </v-text-field>
                            <v-btn
                                color="secondary"
                                variant="flat"
                                size="large"
                                block
                                prepend-icon="mdi-content-save-outline"
                                :loading="telegramForm.processing"
                                class="mb-6"
                                @click="saveTelegram"
                            >
                                Guardar conexión
                            </v-btn>
                            <v-text-field
                                :model-value="telegram.webhook_url"
                                label="Dirección del webhook"
                                readonly
                                persistent-hint
                                hint="Telegram solo acepta direcciones públicas con HTTPS."
                                class="mb-4"
                            >
                                <template #append-inner>
                                    <v-btn
                                        icon="mdi-content-copy"
                                        variant="text"
                                        size="small"
                                        aria-label="Copiar dirección del webhook"
                                        @click="copyTelegramWebhookUrl"
                                    />
                                </template>
                            </v-text-field>
                            <v-btn
                                color="info"
                                variant="tonal"
                                size="large"
                                block
                                prepend-icon="mdi-link-variant"
                                :loading="syncingTelegram"
                                :disabled="!telegram.enabled || !telegram.has_telegram_token || telegramForm.isDirty"
                                @click="syncTelegramWebhook"
                            >
                                Conectar webhook en Telegram
                            </v-btn>
                            <p class="text-body-medium text-medium-emphasis mt-2 mb-0">
                                Guarda la conexión primero. Si cambias el token, vuelve a conectar el webhook.
                            </p>
                        </v-expansion-panel-text>
                    </v-expansion-panel>
                </v-expansion-panels>
            </v-col>

            <!-- Chat -->
            <v-col cols="12" md="8">
                <v-card v-if="selected === null" variant="flat" border class="pa-8 text-center">
                    <v-icon icon="mdi-robot-happy-outline" size="64" color="secondary" class="mb-3" />
                    <h2 class="text-headline-small font-weight-bold mb-2">Conoce a tu asistente</h2>
                    <p class="text-body-large text-medium-emphasis">
                        Empieza una consulta y pregúntale qué habitaciones están libres, quién llega hoy, qué insumos faltan o pídele cotizar y crear una reserva.
                    </p>
                </v-card>

                <v-card v-else variant="flat" border class="chat d-flex flex-column">
                    <div class="d-flex align-center ga-3 pa-4 border-b">
                        <v-avatar :color="channelOf(selected).color" size="48">
                            <v-icon :icon="channelOf(selected).icon" color="white" size="28" />
                        </v-avatar>
                        <div class="flex-grow-1 min-width-0">
                            <div class="text-title-medium font-weight-bold text-wrap">
                                {{ isExternalChat(selected) ? conversationTitle(selected) : 'Asistente IA' }}
                            </div>
                            <div class="d-flex flex-wrap ga-2 align-center">
                                <v-chip :color="statusColor(selected.status_color)" variant="flat" size="small" class="font-weight-bold">
                                    {{ selected.status_label }}
                                </v-chip>
                                <span v-if="isExternalChat(selected) && selected.guest_phone" class="text-body-medium text-medium-emphasis">
                                    {{ selected.guest_phone }}
                                </span>
                            </div>
                        </div>
                        <v-btn
                            v-if="selected.can_resume"
                            color="secondary"
                            variant="flat"
                            prepend-icon="mdi-robot-happy-outline"
                            :loading="resuming"
                            @click="resumeConversation"
                        >
                            Reactivar IA
                        </v-btn>
                        <v-btn
                            v-if="selected.accepts_messages"
                            variant="outlined"
                            color="primary"
                            prepend-icon="mdi-close-circle-outline"
                            :loading="closing"
                            @click="closeConversation"
                        >
                            Cerrar conversación
                        </v-btn>
                    </div>

                    <div ref="chatArea" class="chat__messages flex-grow-1 pa-4" aria-live="polite">
                        <p v-if="timeline.length === 0 && pending === null" class="text-center text-body-large text-medium-emphasis my-8">
                            Escribe un mensaje para empezar. Por ejemplo: «¿Qué habitaciones están libres hoy?» o «Busca a la huésped Ramírez».
                        </p>

                        <template v-for="item in timeline" :key="item.id">
                            <div v-if="item.type === 'message'" class="bubble-row" :class="item.role === 'user' ? 'bubble-row--user' : 'bubble-row--assistant'">
                                <div class="text-label-large text-medium-emphasis mb-1">
                                    {{ item.role === 'user' ? senderLabel(selected) : assistantLabel(selected) }}
                                </div>
                                <div class="bubble" :class="item.role === 'user' ? 'bubble--user' : 'bubble--assistant'">{{ item.content }}</div>
                                <div class="text-label-medium text-medium-emphasis mt-1">{{ formatTime(item.created_at) }}</div>
                            </div>

                            <div v-else class="my-2">
                                <v-chip
                                    :color="item.tone"
                                    variant="outlined"
                                    :prepend-icon="item.icon"
                                    class="font-weight-bold"
                                >
                                    {{ item.label }}
                                </v-chip>
                            </div>
                        </template>

                        <div v-if="pending !== null" class="bubble-row bubble-row--user">
                            <div class="text-label-large text-medium-emphasis mb-1">{{ senderLabel(selected) }}</div>
                            <div class="bubble bubble--user">{{ pending }}</div>
                        </div>

                        <div v-if="sending" class="bubble-row bubble-row--assistant" role="status">
                            <div class="text-label-large text-medium-emphasis mb-1">{{ assistantLabel(selected) }}</div>
                            <div class="bubble bubble--assistant d-flex align-center ga-2">
                                <v-progress-circular indeterminate size="18" width="2" color="secondary" />
                                Consultando…
                            </div>
                        </div>
                    </div>

                    <div class="pa-4 border-t">
                        <v-alert
                            v-if="selected.is_whatsapp && selected.status === 'active'"
                            type="success"
                            variant="tonal"
                            icon="mdi-whatsapp"
                            density="comfortable"
                            class="mb-0"
                        >
                            La recepcionista atiende este chat de WhatsApp. Aquí lo puedes leer, pero las respuestas salen solas desde tu número conectado.
                        </v-alert>
                        <v-alert
                            v-else-if="selected.is_telegram && selected.status === 'active'"
                            type="info"
                            variant="tonal"
                            icon="mdi-send-circle-outline"
                            density="comfortable"
                            class="mb-0"
                        >
                            {{ selected.is_internal
                                ? 'Este es un chat de Telegram con una persona de tu equipo. Aquí lo puedes leer, pero el asistente le contesta por Telegram.'
                                : 'La recepcionista atiende este chat de Telegram. Aquí lo puedes leer, pero las respuestas salen solas desde el bot de tu hotel.' }}
                        </v-alert>
                        <v-alert
                            v-else-if="selected.status === 'handed_off'"
                            type="warning"
                            variant="tonal"
                            density="comfortable"
                            class="mb-0"
                        >
                            La IA pasó este chat a una persona de recepción y ya no responde. Atiende al huésped por WhatsApp y, cuando termines, pulsa «Reactivar IA».
                        </v-alert>
                        <v-alert
                            v-else-if="!selected.panel_can_send"
                            type="info"
                            variant="tonal"
                            density="comfortable"
                            class="mb-0"
                        >
                            {{ isExternalChat(selected)
                                ? 'Esta conversación está cerrada. Si la persona escribe de nuevo, empezará una nueva.'
                                : 'Esta conversación está cerrada. Inicia una nueva consulta para seguir preguntando.' }}
                        </v-alert>

                        <div v-else class="d-flex align-end ga-3">
                            <v-textarea
                                v-model="draft"
                                label="Escribe tu pregunta"
                                rows="1"
                                max-rows="4"
                                auto-grow
                                hide-details
                                maxlength="1000"
                                :disabled="!isConfigured || sending"
                                class="flex-grow-1"
                                @keydown.enter.exact.prevent="send"
                            />
                            <v-btn
                                color="primary"
                                variant="flat"
                                size="x-large"
                                icon="mdi-send"
                                aria-label="Enviar mensaje"
                                :loading="sending"
                                :disabled="!canSend || draft.trim() === ''"
                                @click="send"
                            />
                        </div>
                        <p v-if="selected.panel_can_send" class="text-body-small text-medium-emphasis mt-2 mb-0">
                            Enter para enviar, Shift + Enter para una línea nueva.
                        </p>
                    </div>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>

<style scoped>
.chat {
    height: min(78vh, 760px);
    min-height: 480px;
}

.chat__messages {
    overflow-y: auto;
    background: rgba(var(--v-theme-secondary), 0.06);
}

.conversation-list {
    max-height: 320px;
    overflow-y: auto;
}

.bubble-row {
    display: flex;
    flex-direction: column;
    margin-bottom: 16px;
    max-width: 85%;
}

.bubble-row--user {
    align-items: flex-end;
    margin-left: auto;
}

.bubble-row--assistant {
    align-items: flex-start;
}

.bubble {
    padding: 12px 16px;
    border-radius: 18px;
    font-size: 1.0625rem;
    line-height: 1.45;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.bubble--user {
    background: rgb(var(--v-theme-secondary));
    color: rgb(var(--v-theme-on-secondary));
    border-bottom-right-radius: 4px;
}

.bubble--assistant {
    background: rgb(var(--v-theme-surface));
    border: 1px solid rgba(var(--v-theme-on-surface), 0.16);
    border-bottom-left-radius: 4px;
}

.min-width-0 {
    min-width: 0;
}
</style>
