<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpdatePublicApiSettingsRequest;
use App\Models\User;
use App\Services\PublicApi\HotelPublicApiKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The connection between the hotel's website and the public API: its access key and the websites allowed to use it.
 * Owners and managers (`can:manage_public_api`). The hotel is always the signed-in user's own.
 */
class PublicApiSettingsController extends Controller
{
    /**
     * Creates the key, or replaces it (the old one stops working). The plain key is shown this one time only.
     */
    public function generateKey(Request $request, HotelPublicApiKeyService $keys): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $plainKey = $keys->rotate($user->hotel);

        if ($request->expectsJson()) {
            return response()->json([
                'api_key' => $plainKey,
                'api_key_prefix' => $user->hotel->public_api_key_prefix,
                'message' => __('public-api.settings.key_generated'),
            ]);
        }

        return back()
            ->with('public_api_key', $plainKey)
            ->with('success', __('public-api.settings.key_generated'));
    }

    public function update(UpdatePublicApiSettingsRequest $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->hotel->update($request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'public_api_enabled' => $user->hotel->public_api_enabled,
                'allowed_web_origins' => $user->hotel->allowed_web_origins ?? [],
                'message' => __('public-api.settings.updated'),
            ]);
        }

        return back()->with('success', __('public-api.settings.updated'));
    }
}
