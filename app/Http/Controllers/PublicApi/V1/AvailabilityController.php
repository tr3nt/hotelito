<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicApi\V1;

use App\Actions\PublicApi\ListAvailableRoomTypesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicApi\AvailabilityRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    public function index(AvailabilityRequest $request, ListAvailableRoomTypesAction $listRoomTypes): JsonResponse
    {
        $hotel = $request->hotel();
        $checkIn = CarbonImmutable::parse($request->string('check_in')->toString())->startOfDay();
        $checkOut = CarbonImmutable::parse($request->string('check_out')->toString())->startOfDay();
        $guests = $request->filled('guests') ? $request->integer('guests') : null;

        return response()->json([
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'nights' => (int) $checkIn->diffInDays($checkOut),
            'currency' => $hotel->currency,
            'room_types' => $listRoomTypes->handle($hotel, $checkIn, $checkOut, $guests),
        ]);
    }
}
