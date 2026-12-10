<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the settings screen shows about the hotel's public API: whether it is on, the visible start of the key
 * and the allowed websites. The key itself (and its hash) never leaves the server after it is generated.
 *
 * @mixin Hotel
 */
class PublicApiSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_api_enabled' => $this->public_api_enabled,
            'public_api_key_prefix' => $this->public_api_key_prefix,
            'allowed_web_origins' => $this->allowed_web_origins ?? [],
        ];
    }
}
