<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Settings\UnlockSettingsRequest;
use App\Services\Settings\SettingsUnlock;
use App\Services\Settings\SystemInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Settings page data. Admins only (route middleware).
 */
class SettingsController extends Controller
{
    public function __construct(
        private readonly SystemInfo $system,
        private readonly SettingsUnlock $unlock,
    ) {}

    /**
     * Versions and environment, plus whether the confidential section is unlocked.
     */
    public function about(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->system->about() + [
            'unlocked_until' => $this->isoOrNull($this->unlock->unlockedUntil($request)),
        ]]);
    }

    /**
     * Re-enter the password to unlock the confidential section.
     * Errors: 422 wrong password, 429 TOO_MANY_ATTEMPTS.
     */
    public function unlock(UnlockSettingsRequest $request): JsonResponse
    {
        $until = $this->unlock->unlock($request, $request->user(), (string) $request->validated('password'));

        return response()->json(['data' => ['unlocked_until' => $this->isoOrNull($until)]]);
    }

    /**
     * Connection details and paths. Error: 403 SETTINGS_LOCKED when not unlocked.
     */
    public function confidential(Request $request): JsonResponse
    {
        $until = $this->unlock->ensureUnlocked($request);

        return response()->json(['data' => $this->system->confidential() + [
            'unlocked_until' => $this->isoOrNull($until),
        ]]);
    }

    /** Hide the confidential values again. */
    public function lock(Request $request): Response
    {
        $this->unlock->lock($request);

        return response()->noContent();
    }

    private function isoOrNull(?int $timestamp): ?string
    {
        return $timestamp === null ? null : now()->setTimestamp($timestamp)->toIso8601String();
    }
}
