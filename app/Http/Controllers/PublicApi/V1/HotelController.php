<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicApi\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicApi\PublicHotelResource;
use App\Models\Hotel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HotelController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Hotel $hotel */
        $hotel = $request->attributes->get('hotel');

        return (new PublicHotelResource($hotel))->response();
    }
}
