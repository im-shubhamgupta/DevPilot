<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A login attempt and, when successful, the session that followed it.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $email
 * @property string $status
 * @property Carbon $logged_in_at
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $logged_out_at
 */
#[Fillable(['user_id', 'email', 'status', 'ip_address', 'user_agent', 'logged_in_at', 'last_activity_at', 'logged_out_at'])]
class LoginLog extends Model
{
    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'logged_in_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'logged_out_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Seconds the user stayed: until logout, or until the last activity if the
     * session expired without a logout. Null for failed attempts.
     */
    public function durationSeconds(): ?int
    {
        if ($this->status !== self::STATUS_SUCCESS) {
            return null;
        }

        $end = $this->logged_out_at ?? $this->last_activity_at ?? $this->logged_in_at;

        return max(0, (int) $this->logged_in_at->diffInSeconds($end));
    }
}
