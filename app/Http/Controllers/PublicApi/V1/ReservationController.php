<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicApi\V1;

use App\Actions\PublicApi\CreatePublicReservationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicApi\StorePublicReservationRequest;
use App\Http\Resources\PublicApi\PublicReservationResource;
use Illuminate\Http\JsonResponse;

class ReservationController extends Controller
{
    public function store(StorePublicReservationRequest $request, CreatePublicReservationAction $createReservation): JsonResponse
    {
        $reservation = $createReservation->handle($request->hotel(), $request->safe()->except(['website', 'company_website']));

        return (new PublicReservationResource($reservation))->response()->setStatusCode(201);
    }
}
