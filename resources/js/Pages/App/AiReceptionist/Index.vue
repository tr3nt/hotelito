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

const canSend = computed(() => props.isConfigured && props.selected?.accepts_messages === true);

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
    return conversation.is_test ? 'Prueba de chat' : (conversation.guest_name ?? 'Conversación');
}

function conversationSubtitle(conversation) {
    const name = conversation.is_test && conversation.guest_name && conversation.guest_name !== 'Huésped de prueba'
        ? `${conversation.guest_name} · `
        : '';

    return `${name}${formatDateTime(conversation.last_message_at ?? conversation.created_at)}`;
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

// Instructions the owner gives to the AI
const instructionsForm = useForm({ ai_instructions: props.aiInstructions ?? '' });
const instructionsOpen = ref(props.aiInstructions ? 0 : undefined);

function saveInstructions() {
    instructionsForm.put('/app/ai-receptionist/instructions', { preserveScroll: true });
}
</script>

<template>
    <Head title="Recepcionista IA" />

    <div>
        <div class="mb-6">
            <h1 class="text-headline-large font-weight-bold">Recepcionista IA</h1>
            <p class="text-title-medium font-weight-regular text-medium-emphasis">
                Prueba cómo atenderá a tus huéspedes por chat. Las reservas que cree quedan pendientes para que tú las confirmes.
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
            Para chatear en vivo agrega <strong>OPENROUTER_API_KEY</strong> en el archivo <strong>.env</strong> del servidor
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
                    Nueva conversación de prueba
                </v-btn>

                <v-card variant="flat" border class="mb-4">
                    <v-card-title class="text-title-large font-weight-bold pt-4">Conversaciones</v-card-title>

                    <v-card-text v-if="conversations.length === 0" class="text-body-large text-medium-emphasis">
                        Todavía no hay conversaciones. Empieza una de prueba y escribe como si fueras un huésped.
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
                                <v-avatar color="secondary" size="40">
                                    <v-icon :icon="conversation.channel === 'whatsapp' ? 'mdi-whatsapp' : 'mdi-chat-outline'" color="white" />
                                </v-avatar>
                            </template>
                            <v-list-item-title class="text-wrap font-weight-bold">{{ conversationTitle(conversation) }}</v-list-item-title>
                            <v-list-item-subtitle class="text-wrap">{{ conversationSubtitle(conversation) }}</v-list-item-subtitle>
                            <v-chip :color="statusColor(conversation.status_color)" variant="flat" size="small" class="font-weight-bold mt-2">
                                {{ conversation.status_label }}
                            </v-chip>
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
                                Escribe lo que quieras que la recepcionista sepa de tu hotel, además de tus datos, horarios, políticas y habitaciones.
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
            </v-col>

            <!-- Chat simulator -->
            <v-col cols="12" md="8">
                <v-card v-if="selected === null" variant="flat" border class="pa-8 text-center">
                    <v-icon icon="mdi-robot-happy-outline" size="64" color="secondary" class="mb-3" />
                    <h2 class="text-headline-small font-weight-bold mb-2">Conoce a tu recepcionista</h2>
                    <p class="text-body-large text-medium-emphasis">
                        Crea una conversación de prueba y pregúntale por disponibilidad, precios o haz una reserva de ejemplo.
                    </p>
                </v-card>

                <v-card v-else variant="flat" border class="chat d-flex flex-column">
                    <div class="d-flex align-center ga-3 pa-4 border-b">
                        <v-avatar color="secondary" size="48">
                            <v-icon icon="mdi-robot-outline" color="white" size="28" />
                        </v-avatar>
                        <div class="flex-grow-1 min-width-0">
                            <div class="text-title-medium font-weight-bold">Recepcionista IA</div>
                            <v-chip :color="statusColor(selected.status_color)" variant="flat" size="small" class="font-weight-bold">
                                {{ selected.status_label }}
                            </v-chip>
                        </div>
                        <v-btn
                            v-if="selected.accepts_messages"
                            variant="outlined"
                            color="primary"
                            prepend-icon="mdi-close-circle-outline"
                            :loading="closing"
                            @click="closeConversation"
                        >
                            Cerrar prueba
                        </v-btn>
                    </div>

                    <div ref="chatArea" class="chat__messages flex-grow-1 pa-4" aria-live="polite">
                        <p v-if="timeline.length === 0 && pending === null" class="text-center text-body-large text-medium-emphasis my-8">
                            Escribe un mensaje para empezar. Por ejemplo: «Hola, ¿tienen habitación para este fin de semana para 2 personas?»
                        </p>

                        <template v-for="item in timeline" :key="item.id">
                            <div v-if="item.type === 'message'" class="bubble-row" :class="item.role === 'user' ? 'bubble-row--user' : 'bubble-row--assistant'">
                                <div class="text-label-large text-medium-emphasis mb-1">
                                    {{ item.role === 'user' ? 'Huésped (tú probando)' : 'Recepcionista IA' }}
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
                            <div class="text-label-large text-medium-emphasis mb-1">Huésped (tú probando)</div>
                            <div class="bubble bubble--user">{{ pending }}</div>
                        </div>

                        <div v-if="sending" class="bubble-row bubble-row--assistant" role="status">
                            <div class="text-label-large text-medium-emphasis mb-1">Recepcionista IA</div>
                            <div class="bubble bubble--assistant d-flex align-center ga-2">
                                <v-progress-circular indeterminate size="18" width="2" color="secondary" />
                                Escribiendo…
                            </div>
                        </div>
                    </div>

                    <div class="pa-4 border-t">
                        <v-alert
                            v-if="!selected.accepts_messages"
                            type="warning"
                            variant="tonal"
                            density="comfortable"
                            class="mb-0"
                        >
                            {{ selected.status === 'handed_off'
                                ? 'La recepcionista transfirió esta conversación a una persona de recepción. Ya no puede responder aquí.'
                                : 'Esta conversación está cerrada. Inicia una nueva para seguir probando.' }}
                        </v-alert>

                        <div v-else class="d-flex align-end ga-3">
                            <v-textarea
                                v-model="draft"
                                label="Escribe como si fueras el huésped"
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
                        <p v-if="selected.accepts_messages" class="text-body-small text-medium-emphasis mt-2 mb-0">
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
