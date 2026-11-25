<?php

namespace App\Http\Middleware;

use App\Models\Master\User;
use App\Services\UserLogService;
use Closure;
use Illuminate\Http\Request;

class CheckModuleAccess
{
    protected UserLogService $logService;

    public function __construct(UserLogService $logService)
    {
        $this->logService = $logService;
    }

    public function handle(
        Request $request,
        Closure $next,
        string ...$allowedModules
    ) {
        /** @var User|null $user */
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum login.',
            ], 401);
        }

        // Ambil semua grup modul user
        $grupModul = $user->grup_modul()
            ->pluck('nama')
            ->map(fn ($nama) => strtolower(trim($nama)))
            ->toArray();

        // Admin IT dapat mengakses semua modul
        if (in_array('admin it', $grupModul, true)) {
            return $next($request);
        }

        // Periksa akses modul
        $allowed = collect($allowedModules)
            ->map(fn ($module) => strtolower(trim($module)))
            ->intersect($grupModul)
            ->isNotEmpty();

        if (!$allowed) {

            $module = trim(
                str_replace('/api/', '', $request->path()),
                '/'
            );

            $description = sprintf(
                'Percobaan akses ditolak. User NIK: %s mencoba mengakses: %s.',
                $user->nik,
                $module,
                implode(', ', $grupModul)
            );

            // Simpan aktivitas ke user_log
            $this->logService->accessDenied(
                $description,
                $user
            );

            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke modul ini.',
            ], 403);
        }

        return $next($request);
    }
}