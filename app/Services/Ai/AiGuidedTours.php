<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The step-by-step tours the AI assistant can start in the browser (their steps live in `resources/js/tours/guidedTours.js`).
 *
 * Each tour belongs to a section of the panel and uses that section's rules from `AiNavigation`, so the assistant can
 * never open a screen the person could not open. A tour can ask for one more permission when its only purpose is
 * a button that role does not get (creating rooms).
 */
class AiGuidedTours
{
    /**
     * Tour => the section it runs in and the extra permissions its action needs.
     *
     * @var array<string, array{section: string, permissions: list<Permission>}>
     */
    private const TOURS = [
        'create_reservation' => ['section' => 'reservations', 'permissions' => []],
        'add_guest' => ['section' => 'guests', 'permissions' => []],
        'manage_supplies' => ['section' => 'supplies', 'permissions' => []],
        'add_room' => ['section' => 'rooms', 'permissions' => [Permission::ManageRooms]],
        'record_expense' => ['section' => 'expenses', 'permissions' => []],
        'cash_shift' => ['section' => 'cash_shifts', 'permissions' => []],
        'public_api' => ['section' => 'settings', 'permissions' => [Permission::ManagePublicApi]],
        'cfdi_pdf' => ['section' => 'invoice_converter', 'permissions' => []],
    ];

    /**
     * Portal guide topic => the tour that shows its main task on screen.
     *
     * @var array<string, string>
     */
    private const TOPIC_TOURS = [
        'reservations' => 'create_reservation',
        'guests' => 'add_guest',
        'housekeeping_and_supplies' => 'manage_supplies',
        'rooms' => 'add_room',
        'expenses_and_balance' => 'record_expense',
        'settings' => 'public_api',
        'invoices' => 'cfdi_pdf',
    ];

    public function __construct(private AiNavigation $navigation) {}

    /**
     * The tour a message asks for when it is a "how do I…" question about one of the tasks that have a tour
     * («¿cómo agrego un huésped?», «guía para registrar un gasto»). Null for anything else: orders like
     * «crea una reserva para Ana» and questions about other tasks never start a tour.
     *
     * The assistant normally starts the tour itself; this is the safety net for when the model only writes the steps.
     */
    public function forMessage(string $message): ?string
    {
        $text = Str::of(Str::ascii($message))->lower()->replaceMatches('/[^a-z0-9\s]+/', ' ')->squish()->toString();

        if (preg_match('/\b(?:como|pasos|paso a paso|guia|guiame|tutorial|ensen\w*|muestr\w*|explic\w*|donde|que hago|que debo)\b/', $text) !== 1) {
            return null;
        }

        // What the person does, then the thing they do it to, with the small words people put between them.
        $between = '(?:(?:a|al|de|un|una|unos|el|la|los|las|mi|otro|otra|nuevo|nueva)\s+)*';
        $task = fn (string $verbs, string $object): bool => preg_match('/\b(?:'.$verbs.')\w*\s+'.$between.$object.'/', $text) === 1;

        return match (true) {
            $task('agreg|anad|anot|registr|captur|cre|ingres|hag|hac|nuev', 'gasto') => 'record_expense',
            $task('agreg|anad|registr|cre|hag|hac|nuev|captur', 'habitacion') => 'add_room',
            $task('agreg|anad|registr|cre|nuev|captur|alta', 'huesped') => 'add_guest',
            $task('agreg|anad|registr|cre|hag|hac|nuev|captur|apart', 'reserv') => 'create_reservation',
            // Needs "pdf", "xml" or "cfdi": «¿cómo genero una factura?» may mean stamping one, which Hotelito does not do.
            $task('gener|cre|hag|hac|imprim|obt|sac|convert|descarg', '(?:pdf|xml|cfdi)\b') => 'cfdi_pdf',
            $task('conect|integr|vincul|activ|gener|configur', '(?:(?:sitio|pagina) web|api|llave)\b') => 'public_api',
            // The supplies tour is about the traffic light and the catalog, not about reports or the shopping list.
            preg_match('/\b(?:insumos?|semaforo)\b/', $text) === 1
                && preg_match('/\b(?:correo|reporte|lista de compras?|whatsapp|alertas?)\b/', $text) !== 1 => 'manage_supplies',
            default => null,
        };
    }

    /**
     * The tour that goes with a topic of the portal guide, if it has one.
     */
    public function forTopic(string $topic): ?string
    {
        return self::TOPIC_TOURS[$topic] ?? null;
    }

    /**
     * What the tour teaches, in words for the model (es-MX), e.g. "dar de alta un huésped".
     */
    public function task(string $tour): string
    {
        return __('ai.tours.'.$tour);
    }

    /**
     * The ids the model can ask for.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys(self::TOURS);
    }

    public function exists(string $tour): bool
    {
        return isset(self::TOURS[$tour]);
    }

    /**
     * Whether this person can open the tour's section and use what the tour teaches.
     */
    public function canStart(User $user, string $tour): bool
    {
        if (! $this->exists($tour) || ! $this->navigation->canOpen($user, self::TOURS[$tour]['section'])) {
            return false;
        }

        foreach (self::TOURS[$tour]['permissions'] as $permission) {
            if (! $user->can($permission->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Relative URL of the page where the tour runs, e.g. `/app/housekeeping?tab=supplies`.
     */
    public function url(string $tour): string
    {
        return $this->navigation->url(self::TOURS[$tour]['section']);
    }

    /**
     * The name of the tour's section as the menu shows it (es-MX).
     */
    public function label(string $tour): string
    {
        return $this->navigation->label(self::TOURS[$tour]['section']);
    }
}
