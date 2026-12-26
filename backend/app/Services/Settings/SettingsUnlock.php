<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Exceptions\SettingsException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * "Re-enter your password" lock for the confidential part of the Settings page.
 * The unlock time is kept in the server-side session, so logging out locks it too.
 * Every attempt is written to the audit log (storage/logs/audit-YYYY-MM-DD.log);
 * the password itself is never logged.
 */
class SettingsUnlock
{
    private const SESSION_KEY = 'settings_unlocked_until';

    /**
     * Check the password and unlock for `settings.unlock_minutes`.
     *
     * @return int Unix time when the unlock ends.
     *
     * @throws SettingsException TOO_MANY_ATTEMPTS (429) after too many wrong passwords;
     *                           SESSION_REQUIRED (400) for requests without a browser session.
     * @throws ValidationException when the password is wrong (field `password`).
     */
    public function unlock(Request $request, User $user, string $password): int
    {
        if (! $request->hasSession()) {
            throw SettingsException::sessionRequired();
        }

        $key = 'settings-unlock:'.$user->id;
        $maxAttempts = (int) config('settings.unlock_max_attempts');

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $this->audit($request, $user, 'blocked');

            throw SettingsException::tooManyAttempts(RateLimiter::availableIn($key));
        }

        if (! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, (int) config('settings.unlock_lockout_seconds'));
            $this->audit($request, $user, 'failed');

            throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
        }

        RateLimiter::clear($key);
        $until = now()->addMinutes((int) config('settings.unlock_minutes'))->getTimestamp();
        $request->session()->put(self::SESSION_KEY, $until);
        $this->audit($request, $user, 'success');

        return $until;
    }

    /**
     * Unix time when the current unlock ends, or null when locked (never unlocked, expired,
     * or no browser session).
     */
    public function unlockedUntil(Request $request): ?int
    {
        if (! $request->hasSession()) {
            return null;
        }

        $until = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $until > now()->getTimestamp() ? $until : null;
    }

    /**
     * @throws SettingsException SETTINGS_LOCKED (403) when not unlocked.
     */
    public function ensureUnlocked(Request $request): int
    {
        return $this->unlockedUntil($request) ?? throw SettingsException::locked();
    }

    /** Lock again now (the user left the page or pressed Hide). */
    public function lock(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    private function audit(Request $request, User $user, string $result): void
    {
        Log::channel('audit')->info('settings.unlock', [
            'user_id' => $user->id,
            'result' => $result,
            'ip' => $request->ip(),
        ]);
    }
}
