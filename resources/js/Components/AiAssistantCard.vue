<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import LinkBtn from './LinkBtn.vue';
import { useNotificationStore } from '../Stores/notification';

const props = defineProps({
    assistant: { type: Object, required: true },
});

const notifications = useNotificationStore();

const quickQuestions = [
    { text: '¿Qué habitaciones están libres hoy?', icon: 'mdi-bed-double-outline' },
    { text: '¿Qué insumos están por terminarse?', icon: 'mdi-package-variant-closed' },
    { text: 'Resumen de llegadas y salidas de hoy', icon: 'mdi-swap-horizontal' },
    { text: 'Cotizar habitación para este fin de semana', icon: 'mdi-cash-multiple' },
];

const draft = ref('');
const pending = ref(null);
const sending = ref(false);
const resetting = ref(false);
const chatArea = ref(null);

const timeline = computed(() => props.assistant.active_conversation?.timeline ?? []);
const isConfigured = computed(() => props.assistant.is_configured === true);
const hasConversation = computed(() => timeline.value.length > 0 || pending.value !== null);

function ask(question) {
    const text = question.trim();

    if (text === '' || sending.value || !isConfigured.value) {
        return;
    }

    draft.value = '';
    pending.value = text;
    sending.value = true;

    router.post('/app/ai-receptionist/assistant/messages', { message: text }, {
        preserveScroll: true,
        onSuccess: (newPage) => {
            // The server drops the message when the AI could not answer, so it can be sent again.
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

function startNewQuery() {
    router.post('/app/ai-receptionist/assistant/reset', {}, {
        preserveScroll: true,
        onStart: () => {
            resetting.value = true;
        },
        onFinish: () => {
            resetting.value = false;
        },
    });
}

function scrollToBottom() {
    if (chatArea.value) {
        chatArea.value.scrollTop = chatArea.value.scrollHeight;
    }
}

watch(() => [timeline.value.length, pending.value, sending.value], () => nextTick(scrollToBottom));
onMounted(() => nextTick(scrollToBottom));
</script>

<template>
    <v-card variant="flat" border class="assistant-card" aria-labelledby="ai-assistant-title">
        <v-card-item class="pa-6 pb-2">
            <template #prepend>
                <v-avatar color="secondary" size="48">
                    <v-icon icon="mdi-robot-happy-outline" color="white" size="28" />
                </v-avatar>
            </template>
            <v-card-title id="ai-assistant-title" class="text-headline-small font-weight-bold">Asistente IA</v-card-title>
            <v-card-subtitle class="text-body-large text-wrap">
                Pregúntame por habitaciones, huéspedes o insumos, o pídeme crear una reserva.
            </v-card-subtitle>
            <template #append>
                <div class="d-flex align-center flex-wrap ga-2 justify-end">
                    <v-btn
                        v-if="hasConversation"
                        variant="tonal"
                        color="secondary"
                        prepend-icon="mdi-chat-plus-outline"
                        :loading="resetting"
                        :disabled="sending"
                        @click="startNewQuery"
                    >
                        Nueva consulta
                    </v-btn>
                    <LinkBtn href="/app/ai-receptionist" variant="text" color="primary" prepend-icon="mdi-history">
                        Ver historial
                    </LinkBtn>
                </div>
            </template>
        </v-card-item>

        <v-card-text class="px-6 pb-6">
            <v-alert
                v-if="!isConfigured"
                type="info"
                variant="tonal"
                density="comfortable"
                icon="mdi-key-outline"
                class="mb-4"
            >
                El Asistente IA aún no está listo: falta configurar <strong>OPENROUTER_API_KEY</strong> en el servidor.
            </v-alert>

            <div class="d-flex flex-wrap ga-2 mb-4" role="group" aria-label="Preguntas rápidas">
                <v-chip
                    v-for="question in quickQuestions"
                    :key="question.text"
                    color="secondary"
                    variant="outlined"
                    size="large"
                    class="font-weight-bold"
                    :prepend-icon="question.icon"
                    :disabled="!isConfigured || sending"
                    @click="ask(question.text)"
                >
                    {{ question.text }}
                </v-chip>
            </div>

            <div v-if="hasConversation" ref="chatArea" class="assistant-card__messages pa-4 mb-4" aria-live="polite">
                <template v-for="item in timeline" :key="item.id">
                    <div v-if="item.type === 'message'" class="bubble-row" :class="item.role === 'user' ? 'bubble-row--user' : 'bubble-row--assistant'">
                        <div class="bubble" :class="item.role === 'user' ? 'bubble--user' : 'bubble--assistant'">{{ item.content }}</div>
                    </div>

                    <div v-else class="my-2">
                        <v-chip :color="item.tone" variant="outlined" size="small" :prepend-icon="item.icon" class="font-weight-bold">
                            {{ item.label }}
                        </v-chip>
                    </div>
                </template>

                <div v-if="pending !== null" class="bubble-row bubble-row--user">
                    <div class="bubble bubble--user">{{ pending }}</div>
                </div>

                <div v-if="sending" class="bubble-row bubble-row--assistant" role="status">
                    <div class="bubble bubble--assistant d-flex align-center ga-2">
                        <v-progress-circular indeterminate size="18" width="2" color="secondary" />
                        Consultando…
                    </div>
                </div>
            </div>

            <div class="d-flex align-end ga-3">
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
                    @keydown.enter.exact.prevent="ask(draft)"
                />
                <v-btn
                    color="primary"
                    variant="flat"
                    size="x-large"
                    icon="mdi-send"
                    aria-label="Enviar pregunta"
                    :loading="sending"
                    :disabled="!isConfigured || draft.trim() === ''"
                    @click="ask(draft)"
                />
            </div>
        </v-card-text>
    </v-card>
</template>

<style scoped>
.assistant-card {
    background: linear-gradient(
        135deg,
        rgba(var(--v-theme-secondary), 0.08) 0%,
        rgb(var(--v-theme-surface)) 60%
    );
}

.assistant-card__messages {
    max-height: 360px;
    overflow-y: auto;
    border-radius: 16px;
    background: rgba(var(--v-theme-secondary), 0.06);
}

.bubble-row {
    display: flex;
    flex-direction: column;
    margin-bottom: 12px;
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
</style>
