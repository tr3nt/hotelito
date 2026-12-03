<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiMessageRole;
use App\Models\AiMessage;
use Illuminate\Support\Collection;

/**
 * Turns the stored OpenAI-style messages into what the chat shows: guest and assistant bubbles,
 * plus a short chip for each real action the assistant performed (a lookup, a reservation, opening a section, emailing a report or reading the portal guide). Raw tool JSON is never exposed.
 */
class AiTimeline
{
    /**
     * @param  Collection<int, AiMessage>  $messages
     * @return list<array<string, mixed>>
     */
    public static function build(Collection $messages): array
    {
        $items = [];

        foreach ($messages as $message) {
            $item = match ($message->role) {
                AiMessageRole::User, AiMessageRole::Assistant => self::bubble($message),
                AiMessageRole::Tool => self::action($message),
            };

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Assistant messages that only carry tool calls have no text and are not shown.
     *
     * @return array<string, mixed>|null
     */
    private static function bubble(AiMessage $message): ?array
    {
        if (blank($message->content)) {
            return null;
        }

        return [
            'id' => $message->id,
            'type' => 'message',
            'role' => $message->role->value,
            'content' => $message->content,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function action(AiMessage $message): array
    {
        $result = json_decode((string) $message->content, true);
        $result = is_array($result) ? $result : [];
        $ok = ($result['ok'] ?? false) === true;

        [$label, $tone, $icon] = match ($message->tool_name) {
            AiTools::CHECK_AVAILABILITY => $ok
                ? [self::availabilityLabel($result), 'success', 'mdi-calendar-check-outline']
                : [__('ai.timeline.availability_error'), 'warning', 'mdi-alert-outline'],
            AiTools::CREATE_PENDING_RESERVATION => $ok
                ? [__('ai.timeline.reservation_created', ['code' => $result['reservation_code'] ?? '']), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.reservation_error'), 'warning', 'mdi-alert-outline'],
            AiTools::GET_ROOMS_STATUS => $ok
                ? [__('ai.timeline.rooms_checked'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.rooms_error'), 'warning', 'mdi-alert-outline'],
            AiTools::SEARCH_GUESTS => $ok
                ? [__('ai.timeline.guests_searched'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.guests_error'), 'warning', 'mdi-alert-outline'],
            AiTools::CHECK_SUPPLIES => $ok
                ? [__('ai.timeline.supplies_checked'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.supplies_error'), 'warning', 'mdi-alert-outline'],
            AiTools::GET_TODAY_SUMMARY => $ok
                ? [__('ai.timeline.summary_checked'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.summary_error'), 'warning', 'mdi-alert-outline'],
            AiTools::NAVIGATE_TO_SECTION => $ok
                ? [__('ai.timeline.navigated', ['section' => $result['label'] ?? '']), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.navigation_error'), 'warning', 'mdi-alert-outline'],
            AiTools::START_GUIDED_TOUR => $ok
                ? [__('ai.timeline.tour_started'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.tour_error'), 'warning', 'mdi-alert-outline'],
            AiTools::GET_PORTAL_HELP => $ok
                ? [__('ai.timeline.portal_help'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.portal_help_error'), 'warning', 'mdi-alert-outline'],
            AiTools::SEND_REPORT_EMAIL => $ok
                ? [__('ai.timeline.report_sent'), 'success', 'mdi-check-circle-outline']
                : [__('ai.timeline.report_error'), 'warning', 'mdi-alert-outline'],
            AiTools::HANDOFF_TO_HUMAN => [__('ai.timeline.handoff'), 'warning', 'mdi-account-arrow-right-outline'],
            default => [__('ai.timeline.other'), 'info', 'mdi-information-outline'],
        };

        return [
            'id' => $message->id,
            'type' => 'action',
            'tool' => $message->tool_name,
            'label' => $label,
            'tone' => $tone,
            'icon' => $icon,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private static function availabilityLabel(array $result): string
    {
        $count = is_array($result['options'] ?? null) ? count($result['options']) : 0;

        return $count === 0
            ? __('ai.timeline.availability_none')
            : __('ai.timeline.availability_options', ['count' => $count]);
    }
}
