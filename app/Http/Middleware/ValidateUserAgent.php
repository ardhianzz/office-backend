<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Facades\JWTAuth;

class ValidateUserAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $payload = JWTAuth::parseToken()->getPayload();

            $tokenHash = $payload->get('user_agent_hash');

            $requestHash = hash(
                'sha256',
                $request->userAgent() ?? ''
            );

            if (
                !$tokenHash ||
                !hash_equals($tokenHash, $requestHash)
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki akses dari perangkat ini. Silakan login kembali.',
                ], 401);
            }

            return $next($request);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi login Anda telah berakhir atau token tidak valid. Silakan login kembali.',
            ], 401);
        }
    }
}