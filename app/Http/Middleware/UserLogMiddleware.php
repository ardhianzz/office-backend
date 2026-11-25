<?php

namespace App\Http\Middleware;

use App\Services\UserLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserLogMiddleware
{
    protected UserLogService $logService;

    public function __construct(UserLogService $logService)
    {
        $this->logService = $logService;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('OPTIONS')) {
            return $response;
        }

        $status = $response->getStatusCode();

        // Request gagal atau ditolak.
        if ($status >= 400) {
            $activity = match ($status) {
                401 => 'UNAUTHORIZED',
                403 => 'ACCESS_DENIED',
                404 => 'NOT_FOUND',
                default => 'REQUEST_FAILED',
            };

            $this->logService->record([
                'activity' => $activity,
                'description' => sprintf(
                    '%s %s menghasilkan HTTP %s',
                    $request->method(),
                    $request->path(),
                    $status
                ),
                'status_code' => $status,
            ]);
        }

        return $response;
    }
}
