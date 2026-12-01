<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class TeamMemberResource extends JsonResource
{
    /**
     * Only whitelisted fields: never the password or the remember token.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'role_color' => $this->role->color(),
            'is_active' => $this->is_active,
            'telegram_chat_id' => $this->telegram_chat_id,
            'is_current' => $this->is($request->user()),
        ];
    }
}
