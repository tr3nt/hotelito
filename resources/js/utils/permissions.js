import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Permissions of the signed-in user, shared by the server on every page as `auth.can`
 * (manage_team, manage_rooms, delete_guests, refund_payments, delete_payments).
 * They only hide buttons: the server enforces every one of them.
 */
export function usePermissions() {
    const page = usePage();

    return computed(() => page.props.auth?.can ?? {});
}
