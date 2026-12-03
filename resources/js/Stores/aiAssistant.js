import { router } from '@inertiajs/vue3';
import { defineStore } from 'pinia';
import { nextTick } from 'vue';
import { runGuidedTour } from '../tours/guidedTours';
import { requestJson } from '../utils/http';

const POSITION_KEY = 'hotelito.aiAssistant.position';
const BASE_URL = '/app/ai-receptionist/widget';

function readPosition() {
    try {
        const saved = JSON.parse(window.localStorage.getItem(POSITION_KEY));

        return Number.isFinite(saved?.x) && Number.isFinite(saved?.y) ? { x: saved.x, y: saved.y } : null;
    } catch {
        return null;
    }
}

/**
 * State of the floating AI assistant. It lives in Pinia so the chat stays intact while the user moves
 * around the panel. Only UI state and the conversation being shown: the server owns the data.
 */
export const useAiAssistantStore = defineStore('aiAssistant', {
    state: () => ({
        isOpen: false,
        isLoading: false,
        isSending: false,
        isConfigured: true,
        conversation: null,
        // Where the user left the window, or null for the default corner.
        position: readPosition(),
        error: null,
        // The text being answered, shown right away as the user's bubble.
        pendingMessage: null,
        loaded: false,
        userId: null,
    }),

    actions: {
        /**
         * Forget the conversation when another person signs in on the same tab: it belongs to the previous user's hotel.
         */
        bindToUser(userId) {
            if (this.userId === userId) {
                return;
            }

            this.userId = userId;
            this.isOpen = false;
            this.isLoading = false;
            this.isSending = false;
            this.conversation = null;
            this.error = null;
            this.pendingMessage = null;
            this.loaded = false;
        },

        toggle() {
            return this.isOpen ? this.close() : this.open();
        },

        async open() {
            this.isOpen = true;

            // Loaded lazily, only the first time the window is opened.
            if (!this.loaded) {
                await this.load();
            }
        },

        close() {
            this.isOpen = false;
        },

        async load() {
            this.isLoading = true;

            try {
                this.apply(await requestJson('GET', BASE_URL));
                this.loaded = true;
            } catch {
                this.error = 'No pudimos cargar el Asistente IA. Inténtalo de nuevo en un momento.';
            } finally {
                this.isLoading = false;
            }
        },

        /**
         * Send a message. Returns false when it was not answered, so the caller can give the text back to the user.
         */
        async sendMessage(content) {
            const text = content.trim();

            if (text === '' || this.isSending || !this.isConfigured) {
                return false;
            }

            this.isSending = true;
            this.pendingMessage = text;
            this.error = null;

            try {
                const payload = await requestJson('POST', `${BASE_URL}/messages`, {
                    content: text,
                    conversation_id: this.conversation?.id ?? null,
                });

                this.apply(payload);

                this.runClientActions(payload.client_actions ?? []);

                return payload.error === null;
            } catch (error) {
                this.error = error.payload?.errors?.content?.[0]
                    ?? 'No pudimos enviar tu mensaje. Inténtalo de nuevo.';

                return false;
            } finally {
                this.isSending = false;
                this.pendingMessage = null;
            }
        },

        async startNewConversation() {
            if (this.isSending) {
                return;
            }

            this.error = null;
            this.isLoading = true;

            try {
                this.apply(await requestJson('POST', `${BASE_URL}/conversations`, {}));
                this.loaded = true;
            } catch {
                this.error = 'No pudimos empezar una consulta nueva. Inténtalo de nuevo.';
            } finally {
                this.isLoading = false;
            }
        },

        setPosition(x, y) {
            this.position = { x: Math.round(x), y: Math.round(y) };

            try {
                window.localStorage.setItem(POSITION_KEY, JSON.stringify(this.position));
            } catch {
                // Private mode or full storage: the position is simply not remembered.
            }
        },

        /**
         * Do what the assistant's tools asked of the browser: `start_tour` opens a guided tour and `navigate` changes the page
         * behind through Inertia, and the layout keeps this window and its conversation as they are.
         */
        runClientActions(actions) {
            const tour = [...actions].reverse().find((action) => action.type === 'start_tour');

            if (tour && typeof tour.url === 'string' && tour.url.startsWith('/app') && typeof tour.tour_id === 'string') {
                this.startTour(tour);

                return;
            }

            const navigation = [...actions].reverse().find((action) => action.type === 'navigate');

            // Only panel URLs: the server sends them from a fixed list, but the browser does not trust that blindly.
            if (navigation && typeof navigation.url === 'string' && navigation.url.startsWith('/app')) {
                router.visit(navigation.url);
            }
        },

        /**
         * Open the page of a guided tour (if the user is not on it) and run the tour there. The window closes while
         * the tour runs because it would cover the elements being pointed at; the conversation stays as it is.
         */
        startTour(tour) {
            this.close();

            const target = new URL(tour.url, window.location.origin);

            if (target.pathname + target.search === window.location.pathname + window.location.search) {
                nextTick(() => runGuidedTour(tour.tour_id));

                return;
            }

            router.visit(tour.url, { onSuccess: () => runGuidedTour(tour.tour_id) });
        },

        apply(payload) {
            this.isConfigured = payload.is_configured === true;
            this.conversation = payload.conversation;
            this.error = payload.error ?? null;
        },
    },
});
