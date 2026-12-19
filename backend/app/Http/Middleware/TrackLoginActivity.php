<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\LoginLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the login log's "last activity" up to date so session length is known
 * even when the user closes the browser without logging out.
 */
class TrackLoginActivity
{
    public function __construct(private readonly LoginLogger $logger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->logger->touch($request);

        return $next($request);
    }
}
