import { onMounted, onUnmounted, toValue } from 'vue';
import { requestJson } from '../utils/http';

const ENDPOINT = '/app/notifications/external-bookings';
const POLL_INTERVAL_MS = 15000;

/**
 * Asks the server every 15 seconds whether a booking arrived from the hotel's website or Telegram, and tells `onItems`
 * about the new ones. No WebSockets: it is a plain, light request.
 *
 * - The first request has no `since`; it only returns the server's clock, which becomes the starting point
 *   (the browser's clock is never used, so a wrong clock cannot hide or repeat notices).
 * - It only asks while the tab is visible. When the tab is hidden the timer stops, and when it is visible again it
 *   asks right away and starts the timer again.
 * - Each notice is delivered once: the keys (`type-id`) already shown are remembered in memory.
 *
 * @param {object} options
 * @param {import('vue').MaybeRefOrGetter<boolean>} options.enabled Whether this person should get notices at all.
 * @param {(items: Array<object>) => void} options.onItems Called with the notices that were not shown before.
 */
export function useExternalBookingPolling({ enabled, onItems }) {
    const notified = new Set();
    let cursor = null;
    let timer = null;
    let checking = false;
    let stopped = false;

    async function check() {
        if (checking || stopped) {
            return;
        }

        checking = true;

        try {
            const query = cursor === null ? '' : `?${new URLSearchParams({ since: cursor })}`;
            const response = await requestJson('GET', `${ENDPOINT}${query}`);

            if (stopped) {
                return;
            }

            cursor = response.server_time;

            const fresh = (response.items ?? []).filter((item) => {
                const key = `${item.type}-${item.id}`;

                if (notified.has(key)) {
                    return false;
                }

                notified.add(key);

                return true;
            });

            if (fresh.length > 0) {
                onItems(fresh);
            }
        } catch (error) {
            // The session ended or the role cannot get notices: asking again would never work.
            if ([401, 403, 419].includes(error.status)) {
                stopped = true;
                stopTimer();
            }
            // Any other failure (offline, a slow answer) is ignored: the next check tries again from the same point.
        } finally {
            checking = false;
        }
    }

    function startTimer() {
        if (timer === null) {
            timer = setInterval(check, POLL_INTERVAL_MS);
        }
    }

    function stopTimer() {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    }

    function onVisibilityChange() {
        if (document.visibilityState === 'visible') {
            check();
            startTimer();
        } else {
            stopTimer();
        }
    }

    onMounted(async () => {
        if (!toValue(enabled)) {
            return;
        }

        document.addEventListener('visibilitychange', onVisibilityChange);

        // Sets the starting point; this first answer never carries notices.
        await check();

        if (document.visibilityState === 'visible') {
            startTimer();
        }
    });

    onUnmounted(() => {
        stopped = true;
        stopTimer();
        document.removeEventListener('visibilitychange', onVisibilityChange);
    });
}
