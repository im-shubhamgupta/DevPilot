<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\LoginLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoginLog
 */
class LoginLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'email' => $this->email,
            'status' => $this->status,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'logged_in_at' => $this->logged_in_at->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'logged_out_at' => $this->logged_out_at?->toIso8601String(),
            'duration_seconds' => $this->durationSeconds(),
        ];
    }
}
