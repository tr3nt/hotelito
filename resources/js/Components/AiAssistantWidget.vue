<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import LinkBtn from './LinkBtn.vue';
import { useAiAssistantStore } from '../Stores/aiAssistant';

const WINDOW_WIDTH = 390;
const WINDOW_MAX_HEIGHT = 560;

const page = usePage();
const store = useAiAssistantStore();
const { xs } = useDisplay();

// The chat belongs to who is signed in: another person on the same tab starts clean.
watch(() => page.props.auth?.user?.id ?? null, (userId) => store.bindToUser(userId), { immediate: true });

// The full assistant page already is the same chat, so the floating one steps aside there.
const onAssistantPage = computed(() => page.url.startsWith('/app/ai-receptionist'));

const quickQuestions = [
    { text: '¿Qué habitaciones están libres hoy?', icon: 'mdi-bed-double-outline' },
    { text: '¿Qué insumos están por terminarse?', icon: 'mdi-package-variant-closed' },
    { text: 'Resumen de hoy', icon: 'mdi-swap-horizontal' },
    { text: 'Cotizar para este fin de semana', icon: 'mdi-cash-multiple' },
];

const draft = ref('');
const windowRef = ref(null);
const messagesRef = ref(null);

const timeline = computed(() => store.conversation?.timeline ?? []);
const hasMessages = computed(() => timeline.value.length > 0 || store.pendingMessage !== null);
// A conversation that cannot be written to (closed, or a guest's WhatsApp chat) is replaced by a new one on the next message.
const canWrite = computed(() => store.isConfigured && !store.isSending && !store.isLoading);

async function send(text) {
    const content = (text ?? draft.value).trim();

    if (content === '' || !canWrite.value) {
        return;
    }

    draft.value = '';

    // Give the text back when it was not answered, so the user can send it again.
    if (!(await store.sendMessage(content))) {
        draft.value = content;
    }
}

function scrollToBottom() {
    if (messagesRef.value) {
        messagesRef.value.scrollTop = messagesRef.value.scrollHeight;
    }
}

// --- Dragging: native pointer events, no libraries ---

const livePosition = ref(null);
const dragging = ref(false);
let dragOffset = { x: 0, y: 0 };

// The card is a component: its root element is what has the size and position.
function windowElement() {
    return windowRef.value?.$el ?? windowRef.value ?? null;
}

function clamp(x, y) {
    const element = windowElement();
    const width = element?.offsetWidth ?? WINDOW_WIDTH;
    const height = element?.offsetHeight ?? WINDOW_MAX_HEIGHT;

    return {
        x: Math.min(Math.max(0, x), Math.max(0, window.innerWidth - width)),
        y: Math.min(Math.max(0, y), Math.max(0, window.innerHeight - height)),
    };
}

function startDrag(event) {
    // Buttons and links in the title bar keep working; on a phone the window is docked and does not move.
    if (xs.value || event.button !== 0 || event.target.closest('button, a, input, textarea')) {
        return;
    }

    const rect = windowElement().getBoundingClientRect();

    dragOffset = { x: event.clientX - rect.left, y: event.clientY - rect.top };
    livePosition.value = { x: rect.left, y: rect.top };
    dragging.value = true;
    event.currentTarget.setPointerCapture(event.pointerId);
}

function moveDrag(event) {
    if (!dragging.value) {
        return;
    }

    livePosition.value = clamp(event.clientX - dragOffset.x, event.clientY - dragOffset.y);
}

function endDrag(event) {
    if (!dragging.value) {
        return;
    }

    dragging.value = false;
    event.currentTarget.releasePointerCapture?.(event.pointerId);

    if (livePosition.value) {
        store.setPosition(livePosition.value.x, livePosition.value.y);
    }

    livePosition.value = null;
}

// Keeps the window inside the screen when the browser is resized or the chat grows.
function keepInsideScreen() {
    if (!store.position || xs.value || !windowElement()) {
        return;
    }

    const next = clamp(store.position.x, store.position.y);

    if (next.x !== store.position.x || next.y !== store.position.y) {
        store.setPosition(next.x, next.y);
    }
}

const windowStyle = computed(() => {
    const position = livePosition.value ?? store.position;

    if (xs.value || position === null) {
        return {};
    }

    return { left: `${position.x}px`, top: `${position.y}px`, right: 'auto', bottom: 'auto' };
});

onMounted(() => window.addEventListener('resize', keepInsideScreen));
onBeforeUnmount(() => window.removeEventListener('resize', keepInsideScreen));

watch(
    () => [store.isOpen, timeline.value.length, store.pendingMessage, store.isSending, store.isLoading, store.error],
    async () => {
        await nextTick();
        scrollToBottom();
        keepInsideScreen();
    },
);
</script>

<template>
    <div v-if="!onAssistantPage" class="ai-widget">
        <!-- Closed: floating button -->
        <v-btn
            v-if="!store.isOpen"
            class="ai-widget__fab"
            icon="mdi-robot-outline"
            color="secondary"
            variant="flat"
            size="x-large"
            elevation="8"
            aria-label="Abrir el Asistente IA"
            @click="store.open()"
        >
            <v-icon icon="mdi-robot-outline" size="30" />
            <v-tooltip activator="parent" location="start">Asistente IA</v-tooltip>
        </v-btn>

        <!-- Open: draggable window -->
        <v-card
            v-else
            ref="windowRef"
            class="ai-widget__window d-flex flex-column"
            :class="{ 'ai-widget__window--dragging': dragging }"
            :style="windowStyle"
            elevation="12"
            role="dialog"
            aria-label="Asistente IA"
            tabindex="-1"
            @keydown.esc="store.close()"
        >
            <div
                class="ai-widget__header"
                :class="{ 'ai-widget__header--draggable': !xs, 'ai-widget__header--dragging': dragging }"
                @pointerdown="startDrag"
                @pointermove="moveDrag"
                @pointerup="endDrag"
                @pointercancel="endDrag"
            >
                <div class="d-flex align-center ga-2">
                    <v-avatar color="secondary" size="36">
                        <v-icon icon="mdi-robot-happy-outline" color="white" />
                    </v-avatar>
                    <h2 class="text-title-large font-weight-bold flex-grow-1">Asistente IA</h2>
                    <v-btn icon="mdi-close" variant="text" size="small" aria-label="Cerrar el Asistente IA" @click="store.close()" />
                </div>
                <div class="d-flex align-center flex-wrap ga-1 mt-1">
                    <v-btn
                        v-if="hasMessages || store.conversation"
                        variant="tonal"
                        color="secondary"
                        size="small"
                        prepend-icon="mdi-plus"
                        :disabled="store.isSending || store.isLoading"
                        @click="store.startNewConversation()"
                    >
                        Nueva consulta
                    </v-btn>
                    <LinkBtn
                        href="/app/ai-receptionist"
                        variant="text"
                        color="primary"
                        size="small"
                        prepend-icon="mdi-history"
                        @click="store.close()"
                    >
                        Ver historial
                    </LinkBtn>
                </div>
            </div>

            <div ref="messagesRef" class="ai-widget__messages flex-grow-1 pa-3" aria-live="polite">
                <v-alert
                    v-if="!store.isConfigured"
                    type="info"
                    variant="tonal"
                    density="compact"
                    icon="mdi-key-outline"
                    class="mb-3"
                >
                    El Asistente IA aún no está listo: falta configurar <strong>OPENROUTER_API_KEY</strong> en el servidor.
                </v-alert>

                <div v-if="store.isLoading && !hasMessages" class="d-flex align-center justify-center ga-2 py-6" role="status">
                    <v-progress-circular indeterminate size="20" width="2" color="secondary" />
                    Cargando…
                </div>

                <template v-else-if="!hasMessages">
                    <p class="text-body-large mb-3">Pregúntame por habitaciones, huéspedes o insumos, o pídeme crear una reserva.</p>
                    <div class="d-flex flex-wrap ga-2" role="group" aria-label="Preguntas rápidas">
                        <v-chip
                            v-for="question in quickQuestions"
                            :key="question.text"
                            color="secondary"
                            variant="outlined"
                            class="font-weight-bold"
                            :prepend-icon="question.icon"
                            :disabled="!canWrite"
                            @click="send(question.text)"
                        >
                            {{ question.text }}
                        </v-chip>
                    </div>
                </template>

                <template v-for="item in timeline" :key="item.id">
                    <div
                        v-if="item.type === 'message'"
                        class="bubble-row"
                        :class="item.role === 'user' ? 'bubble-row--user' : 'bubble-row--assistant'"
                    >
                        <div class="bubble" :class="item.role === 'user' ? 'bubble--user' : 'bubble--assistant'">{{ item.content }}</div>
                    </div>
                    <div v-else class="my-2">
                        <v-chip :color="item.tone" variant="outlined" size="small" :prepend-icon="item.icon" class="font-weight-bold">
                            {{ item.label }}
                        </v-chip>
                    </div>
                </template>

                <div v-if="store.pendingMessage !== null" class="bubble-row bubble-row--user">
                    <div class="bubble bubble--user">{{ store.pendingMessage }}</div>
                </div>
                <div v-if="store.isSending" class="bubble-row bubble-row--assistant" role="status">
                    <div class="bubble bubble--assistant d-flex align-center ga-2">
                        <v-progress-circular indeterminate size="16" width="2" color="secondary" />
                        Consultando…
                    </div>
                </div>

                <v-alert
                    v-if="store.error"
                    type="error"
                    variant="tonal"
                    density="compact"
                    closable
                    class="mt-2"
                    @click:close="store.error = null"
                >
                    {{ store.error }}
                </v-alert>
            </div>

            <div class="ai-widget__composer pa-3">
                <div class="d-flex align-end ga-2">
                    <v-textarea
                        v-model="draft"
                        label="Escribe tu pregunta"
                        rows="1"
                        max-rows="4"
                        auto-grow
                        hide-details
                        density="comfortable"
                        maxlength="1000"
                        :disabled="!store.isConfigured || store.isSending"
                        class="flex-grow-1"
                        @keydown.enter.exact.prevent="send()"
                    />
                    <v-btn
                        color="primary"
                        variant="flat"
                        icon="mdi-send"
                        aria-label="Enviar pregunta"
                        :loading="store.isSending"
                        :disabled="!canWrite || draft.trim() === ''"
                        @click="send()"
                    />
                </div>
            </div>
        </v-card>
    </div>
</template>

<style scoped>
/* Above the page and its menus, below Vuetify dialogs (2400), so a dialog is never covered. */
.ai-widget__fab {
    position: fixed;
    right: 24px;
    bottom: 24px;
    z-index: 1100;
    width: 64px;
    height: 64px;
}

.ai-widget__window {
    position: fixed;
    right: 24px;
    bottom: 24px;
    z-index: 1100;
    width: 390px;
    max-width: calc(100vw - 16px);
    max-height: min(560px, calc(100vh - 16px));
    overflow: hidden;
    border-radius: 20px !important;
}

.ai-widget__header {
    padding: 12px 12px 8px 16px;
    border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.12);
    background: linear-gradient(135deg, rgba(var(--v-theme-secondary), 0.12) 0%, rgb(var(--v-theme-surface)) 70%);
    user-select: none;
}

.ai-widget__header--draggable {
    cursor: grab;
    touch-action: none;
}

.ai-widget__header--dragging {
    cursor: grabbing;
}

.ai-widget__window--dragging {
    opacity: 0.95;
}

.ai-widget__messages {
    overflow-y: auto;
    min-height: 140px;
    background: rgba(var(--v-theme-secondary), 0.05);
}

.ai-widget__composer {
    border-top: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}

.bubble-row {
    display: flex;
    flex-direction: column;
    margin-bottom: 10px;
    max-width: 88%;
}

.bubble-row--user {
    align-items: flex-end;
    margin-left: auto;
}

.bubble-row--assistant {
    align-items: flex-start;
}

.bubble {
    padding: 10px 14px;
    border-radius: 16px;
    font-size: 1rem;
    line-height: 1.4;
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

/* Phones: docked at the bottom, almost full screen, no dragging. */
@media (max-width: 599.98px) {
    .ai-widget__fab {
        right: 16px;
        bottom: 16px;
    }

    .ai-widget__window {
        left: 8px !important;
        right: 8px !important;
        top: auto !important;
        bottom: 8px !important;
        width: auto;
        max-width: none;
        height: calc(100dvh - 24px);
        max-height: calc(100dvh - 24px);
        border-radius: 16px !important;
    }
}

@media print {
    .ai-widget {
        display: none !important;
    }
}
</style>
