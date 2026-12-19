<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LoginLogResource;
use App\Models\LoginLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LoginLogController extends Controller
{
    /**
     * Login log, newest first, 50 per page. Admins only (route middleware).
     * Optional filters: `user_id` (integer), `status` (success | failed).
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'string', 'in:'.LoginLog::STATUS_SUCCESS.','.LoginLog::STATUS_FAILED],
        ]);

        $logs = LoginLog::query()
            ->with('user:id,name')
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('logged_in_at')
            ->latest('id')
            ->paginate(50);

        return LoginLogResource::collection($logs);
    }
}
