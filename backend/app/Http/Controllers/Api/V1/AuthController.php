<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\LoginRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\LoginLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Start a cookie session (Sanctum SPA mode). Rate limited by the "login" limiter.
     *
     * @throws ValidationException when the credentials are wrong (same message for unknown email and wrong password).
     */
    public function __construct(private readonly LoginLogger $loginLogger) {}

    public function login(LoginRequest $request): UserResource
    {
        if (! Auth::guard('web')->attempt($request->credentials())) {
            $this->loginLogger->failed($request, (string) $request->input('login'));

            throw ValidationException::withMessages(['login' => 'These credentials do not match our records.']);
        }

        $request->session()->regenerate();
        $this->loginLogger->success($request, $request->user());

        return new UserResource($request->user());
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        $this->loginLogger->logout($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
