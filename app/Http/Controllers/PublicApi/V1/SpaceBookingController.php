<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicApi\V1;

use App\Actions\PublicApi\CreatePublicSpaceBookingAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicApi\StorePublicSpaceBookingRequest;
use App\Http\Resources\PublicApi\PublicSpaceBookingResource;
use Illuminate\Http\JsonResponse;

class SpaceBookingController extends Controller
{
    public function store(StorePublicSpaceBookingRequest $request, CreatePublicSpaceBookingAction $createBooking): JsonResponse
    {
        $booking = $createBooking->handle($request->hotel(), $request->safe()->except(['website', 'company_website']));

        return (new PublicSpaceBookingResource($booking))->response()->setStatusCode(201);
    }
}
