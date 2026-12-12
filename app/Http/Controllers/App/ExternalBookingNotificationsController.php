<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ExternalBookingFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The small question the panel asks every few seconds: "did a booking arrive from the website or Telegram?".
 * Front desk work. The hotel is always the signed-in user's own.
 */
class ExternalBookingNotificationsController extends Controller
{
    public function index(Request $request, ExternalBookingFeedService $feed): JsonResponse
    {
        $request->validate(['since' => ['nullable', 'string', 'date']], [
            'since.date' => 'La fecha de consulta no es válida.',
            'since.string' => 'La fecha de consulta no es válida.',
        ]);

        /** @var User $user */
        $user = $request->user();

        // The first question only sets the starting point, so the past never shows up as new.
        if (! $request->filled('since')) {
            return response()->json([
                'server_time' => $feed->startingPoint()->utc()->format('Y-m-d\TH:i:s\Z'),
                'items' => [],
            ]);
        }

        return response()->json($feed->since($user->hotel_id, CarbonImmutable::parse($request->string('since')->toString())));
    }
}
