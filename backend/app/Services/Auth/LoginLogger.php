<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes the login log. The id of the current session's row is kept in the
 * (server-side) session, so later requests and logout update the same row.
 */
class LoginLogger
{
    private const SESSION_KEY = 'login_log_id';

    private const TOUCHED_KEY = 'login_log_touched_at';

    /** Activity is written at most once per this many seconds to avoid a DB write on every request. */
    private const TOUCH_INTERVAL = 60;

    /**
     * Record a successful login. Call after the session id was regenerated.
     */
    public function success(Request $request, User $user): LoginLog
    {
        $now = now();
        $log = LoginLog::query()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => LoginLog::STATUS_SUCCESS,
            'logged_in_at' => $now,
            'last_activity_at' => $now,
        ] + $this->client($request));

        $request->session()->put(self::SESSION_KEY, $log->id);
        $request->session()->put(self::TOUCHED_KEY, $now->getTimestamp());

        return $log;
    }

    /**
     * Record a failed login. The email or mobile number is stored as typed (lower-cased,
     * max 255 characters) in the `email` column; the password is never stored.
     */
    public function failed(Request $request, string $login): LoginLog
    {
        $login = Str::limit(mb_strtolower(trim($login)), 255, '');

        return LoginLog::query()->create([
            'user_id' => User::query()->where(str_contains($login, '@') ? 'email' : 'mobile', $login)->value('id'),
            'email' => $login,
            'status' => LoginLog::STATUS_FAILED,
            'logged_in_at' => now(),
        ] + $this->client($request));
    }

    /**
     * Update the last activity time of the current session. Does nothing for
     * sessions without a log row (for example logins made before this feature).
     */
    public function touch(Request $request): void
    {
        if (! $request->hasSession() || ! $id = $request->session()->get(self::SESSION_KEY)) {
            return;
        }

        $now = now()->getTimestamp();
        if ($now - (int) $request->session()->get(self::TOUCHED_KEY, 0) < self::TOUCH_INTERVAL) {
            return;
        }

        LoginLog::query()->whereKey($id)->whereNull('logged_out_at')->update(['last_activity_at' => now()]);
        $request->session()->put(self::TOUCHED_KEY, $now);
    }

    /**
     * Close the current session's row. Call before the session is invalidated.
     */
    public function logout(Request $request): void
    {
        if (! $id = $request->session()->get(self::SESSION_KEY)) {
            return;
        }

        LoginLog::query()->whereKey($id)->whereNull('logged_out_at')
            ->update(['logged_out_at' => now(), 'last_activity_at' => now()]);
    }

    /**
     * @return array{ip_address: string|null, user_agent: string|null}
     */
    private function client(Request $request): array
    {
        $agent = $request->userAgent();

        return [
            'ip_address' => $request->ip(),
            'user_agent' => $agent === null ? null : Str::limit($agent, 500, ''),
        ];
    }
}
