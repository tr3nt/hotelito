import { driver } from 'driver.js';
import { useNotificationStore } from '../Stores/notification';

/**
 * Guided tours the AI assistant can start (`start_guided_tour`). Each tour runs on one page of the panel and points at
 * real elements marked with `data-tour="..."` in the Vue pages. The ids and the page of each tour match
 * `App\Services\Ai\AiGuidedTours` on the server, which also checks the person's permissions.
 */
export const guidedTours = {
    create_reservation: {
        url: '/app/reservations',
        steps: [
            {
                selector: '[data-tour="btn-new-reservation"]',
                title: 'Nueva reserva',
                description: 'Desde aquí registras una estancia a mano: eliges las fechas, una habitación libre, al huésped y, si ya pagó algo, su anticipo.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="reservations-view-toggle"]',
                title: 'Calendario o listado',
                description: 'En el calendario ves la ocupación de la semana y puedes tocar un día libre para reservar. Cambia a Listado para buscar y filtrar.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="reservations-filters"]',
                title: 'Busca y filtra',
                description: 'Escribe el código o el nombre del huésped y elige un estado (Pendiente, Confirmada, Hospedado…) para encontrar una reserva rápido.',
                side: 'bottom',
            },
        ],
    },
    add_guest: {
        url: '/app/guests',
        steps: [
            {
                selector: '[data-tour="btn-new-guest"]',
                title: 'Nuevo huésped',
                description: 'Registra a una persona con su nombre, apellidos y país. Agrega su teléfono o correo para reconocerla la próxima vez y poder escribirle por WhatsApp.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="guests-search"]',
                title: 'Busca en tu directorio',
                description: 'Escribe un nombre, teléfono, correo o identificación para ubicar a un huésped y abrir su historial de estancias.',
                side: 'bottom',
            },
        ],
    },
    manage_supplies: {
        url: '/app/housekeeping?tab=supplies',
        steps: [
            {
                selector: '[data-tour="btn-new-supply"]',
                title: 'Nuevo insumo',
                description: 'Agrega al inventario lo que necesita tu hotel: papel, jabón, toallas o productos del frigobar. Ponle categoría y, si se cobra al huésped, su precio de venta.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="supplies-list"]',
                title: 'Semáforo de insumos',
                description: 'Toca Suficiente, Por terminarse o Agotado según lo que queda. Al pasar a Por terminarse o Agotado, el dueño y los encargados reciben un aviso por correo.',
                side: 'top',
            },
        ],
    },
    add_room: {
        url: '/app/rooms',
        steps: [
            {
                selector: '[data-tour="btn-new-room"]',
                title: 'Nueva habitación',
                description: 'Crea un cuarto con su número o nombre, su tipo de habitación (de ahí vienen la tarifa base y la capacidad) y su estado.',
                side: 'bottom',
            },
        ],
    },
    record_expense: {
        url: '/app/expenses',
        steps: [
            {
                selector: '[data-tour="btn-new-expense"]',
                title: 'Registrar gasto',
                description: 'Anota lo que gasta el hotel para operar: luz, agua, insumos, reparaciones. Elige la categoría, el monto y la fecha; se resta en tu balance del mes.',
                side: 'bottom',
            },
        ],
    },
    cash_shift: {
        url: '/app/cash-shifts',
        steps: [
            {
                selector: '[data-tour="btn-open-shift"]',
                title: 'Abrir turno',
                description: 'Comienza un nuevo turno de caja registrando el fondo inicial en efectivo. Se calculan los pagos en efectivo, tarjeta y transferencia durante el turno.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="btn-close-shift"]',
                title: 'Cerrar turno',
                description: 'Registra el efectivo que contaste físicamente en la caja. El sistema muestra si falta, sobra o está cuadrado.',
                side: 'bottom',
            },
        ],
    },
    public_api: {
        url: '/app/settings',
        steps: [
            {
                selector: '[data-tour="btn-generate-api-key"]',
                title: 'Tu llave de acceso',
                description: 'Genera la API Key que tu sitio web usará para hablar con Hotelito. Cópiala en cuanto aparezca: por seguridad no se vuelve a mostrar. Si ya tienes una, regenerarla deja sin efecto la anterior.',
                side: 'top',
            },
            {
                selector: '[data-tour="public-api-origins"]',
                title: 'Sitios permitidos',
                description: 'Opcional. Escribe los dominios de tu sitio, por ejemplo https://hotelposada.com. Si lo dejas vacío, cualquier sitio que tenga tu llave podrá consultar la API.',
                side: 'top',
            },
            {
                selector: '[data-tour="public-api-switch"]',
                title: 'Activa la integración',
                description: 'Enciende este interruptor y pulsa «Guardar configuración». Mientras esté apagado, tu sitio no podrá usar la llave.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="public-api-examples"]',
                title: 'Ejemplos de conexión',
                description: 'Aquí tienes el código listo para copiar y pegar en tu sitio: consultar disponibilidad y enviar solicitudes de reserva y de eventos.',
                side: 'top',
            },
        ],
    },
    cfdi_pdf: {
        url: '/app/invoices?tab=converter',
        steps: [
            {
                selector: '[data-tour="cfdi-upload"]',
                title: 'Sube el XML de la factura',
                description: 'Arrastra aquí el archivo XML de tu factura timbrada (CFDI 3.3 o 4.0) o elígelo desde tu equipo. Lo revisamos al momento y no se guarda en el servidor.',
                side: 'bottom',
            },
            {
                selector: '[data-tour="cfdi-options"]',
                title: 'Personaliza el PDF',
                description: 'Elige si lleva el logo de tu hotel, el color de acento y, si quieres, una nota como el folio de la reserva.',
                side: 'left',
            },
            {
                selector: '[data-tour="btn-generate-cfdi-pdf"]',
                title: 'Genera el PDF',
                description: 'Cuando el XML esté revisado, descarga el PDF con el código QR del SAT. También puedes abrirlo en otra pestaña para imprimirlo.',
                side: 'left',
            },
        ],
    },
};

const WAIT_FOR_ELEMENT_MS = 2000;
const POLL_MS = 100;

let activeDriver = null;

/**
 * An element that exists and is shown. Hidden ones (a closed tab, the other view of a page) cannot be highlighted.
 */
function isVisible(element) {
    return element !== null && element.getClientRects().length > 0;
}

function visibleSteps(tour) {
    return tour.steps.filter((step) => isVisible(document.querySelector(step.selector)));
}

/**
 * The page may still be drawing when the tour is asked for (it comes right after a visit), so wait a moment
 * for the first element before deciding there is nothing to show.
 */
async function waitForSteps(tour) {
    const deadline = Date.now() + WAIT_FOR_ELEMENT_MS;
    let steps = visibleSteps(tour);

    while (steps.length === 0 && Date.now() < deadline) {
        await new Promise((resolve) => setTimeout(resolve, POLL_MS));
        steps = visibleSteps(tour);
    }

    return steps;
}

/**
 * Run a guided tour on the current page. Only the steps whose element is on screen are shown, so a role without
 * a button (or a hidden tab) simply skips that step. Without any, a short notice appears and nothing breaks.
 * Returns true when the tour started.
 */
export async function runGuidedTour(tourId) {
    const tour = guidedTours[tourId];

    if (!tour) {
        return false;
    }

    const steps = await waitForSteps(tour);

    if (steps.length === 0) {
        useNotificationStore().info('No encontramos en esta pantalla lo que queríamos mostrarte. Puede que tu rol no tenga esa opción.');

        return false;
    }

    activeDriver?.destroy();
    activeDriver = driver({
        nextBtnText: 'Siguiente',
        prevBtnText: 'Anterior',
        doneBtnText: '¡Listo!',
        progressText: '{{current}} de {{total}}',
        showProgress: true,
        popoverClass: 'hotelito-tour',
        animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        smoothScroll: true,
        steps: steps.map((step) => ({
            element: step.selector,
            popover: { title: step.title, description: step.description, side: step.side, align: 'center' },
        })),
        onDestroyed: () => {
            activeDriver = null;
        },
    });
    activeDriver.drive();

    return true;
}
