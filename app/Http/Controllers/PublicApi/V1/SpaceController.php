<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicApi\V1;

use App\Actions\PublicApi\ListPublicSpacesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicApi\ListPublicSpacesRequest;
use App\Http\Resources\PublicApi\PublicSpaceResource;
use Illuminate\Http\JsonResponse;

class SpaceController extends Controller
{
    public function index(ListPublicSpacesRequest $request, ListPublicSpacesAction $listSpaces): JsonResponse
    {
        $spaces = $listSpaces->handle(
            $request->hotel(),
            $request->input('event_date'),
            $request->input('start_time'),
            $request->input('end_time'),
            $request->filled('guests_count') ? $request->integer('guests_count') : null,
        );

        return response()->json(['spaces' => PublicSpaceResource::collection($spaces)->resolve($request)]);
    }
}
