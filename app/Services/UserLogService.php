<?php

namespace App\Services;

use App\Models\Master\UserLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class UserLogService
{
    /**
     * Pusat penyimpanan seluruh aktivitas.
     */
    public function record(array $data): void
    {
        try {
            $request = request();

            $userId = array_key_exists('user_id', $data) ? $data['user_id'] : Auth::guard('api')->id() ?? Auth::id();

            UserLog::create([
                'user_id' => $userId,
                'activity' => strtoupper($data['activity']),
                'description' => $data['description'] ?? null,

                'module' => $data['module'] ?? $this->detectModule($request),

                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => isset($data['reference_id']) ? (string) $data['reference_id'] : null,

                'ip_address' => $data['ip_address'] ?? $request->ip(),
                'user_agent' => $data['user_agent'] ?? $request->userAgent(),
                'method' => $data['method'] ?? $request->method(),
                'url' => $data['url'] ?? $request->path(),

                'status_code' => $data['status_code'] ?? null,

                'old_values' => $this->cleanValues($data['old_values'] ?? null),

                'new_values' => $this->cleanValues($data['new_values'] ?? null),

                'login_identifier' => isset($data['login_identifier']) ? mb_substr($data['login_identifier'], 0, 150) : null,

                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            // Kegagalan log tidak menghentikan transaksi utama.
            Log::error('Gagal menyimpan User Log', [
                'activity' => $data['activity'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Login berhasil.
     */
    public function loginSuccess(int $userId, string $identifier): void
    {
        $this->record([
            'user_id' => $userId,
            'activity' => 'LOGIN',
            'description' => 'Pengguna berhasil login.',
            'login_identifier' => $identifier,
            'status_code' => 200,
        ]);
    }

    /**
     * Login gagal.
     */
    public function loginFailed(string $identifier, string $reason, ?int $userId = null): void
    {
        $this->record([
            'user_id' => $userId,
            'activity' => 'FAILED_LOGIN',
            'description' => $reason,
            'login_identifier' => $identifier,
            'status_code' => 401,
        ]);
    }

    /**
     * Login diblokir karena akun tidak aktif.
     */
    public function loginBlocked(int $userId, string $identifier, string $reason): void
    {
        $this->record([
            'user_id' => $userId,
            'activity' => 'LOGIN_BLOCKED',
            'description' => $reason,
            'login_identifier' => $identifier,
            'status_code' => 403,
        ]);
    }

    /**
     * Logout.
     */
    public function logout(?int $userId = null): void
    {
        $this->record([
            'user_id' => $userId,
            'activity' => 'LOGOUT',
            'description' => 'Pengguna berhasil logout.',
            'status_code' => 200,
        ]);
    }

    /**
     * Melihat data.
     */
    public function view(string $description, ?Model $model = null): void
    {
        $this->record([
            'activity' => 'VIEW',
            'description' => $description,
            'reference_type' => $model ? get_class($model) : null,
            'reference_id' => $model?->getKey(),
            'status_code' => 200,
        ]);
    }

    /**
     * Export data.
     */
    public function export(string $description): void
    {
        $this->record([
            'activity' => 'EXPORT',
            'description' => $description,
            'status_code' => 200,
        ]);
    }

    /**
     * Download dokumen.
     */
    public function download(string $description): void
    {
        $this->record([
            'activity' => 'DOWNLOAD',
            'description' => $description,
            'status_code' => 200,
        ]);
    }

    /**
     * Akses ditolak.
     */
    public function accessDenied(string $description): void
    {
        $this->record([
            'activity' => 'ACCESS_DENIED',
            'description' => $description,
            'status_code' => 403,
        ]);
    }

    /**
     * Audit CRUD dari Observer.
     */
    public function auditModel(string $activity, Model $model, ?array $oldValues = null, ?array $newValues = null): void
    {
        $this->record([
            'activity' => $activity,
            'description' => class_basename($model) . ' ' . strtolower($activity) . ' dengan NIK: ' . ($newValues['nik'] ?? $model->getAttribute('nik')),
            'reference_type' => get_class($model),
            'reference_id' => $model->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'status_code' => 200,
        ]);
    }

    /**
     * Menentukan modul berdasarkan URL.
     */
    private function detectModule($request): ?string
    {
        $path = $request->path();

        if (str_contains($path, 'administrator')) {
            return 'Administrator';
        }

        if (str_contains($path, 'pegawai')) {
            return 'Pegawai';
        }

        if (str_contains($path, 'e-letter')) {
            return 'E-Letter';
        }

        return 'API';
    }

    /**
     * Menghilangkan informasi sensitif.
     */
    private function cleanValues(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $sensitiveFields = ['password', 'access_token', 'token_reset_password', 'remember_token', 'api_token', 'authorization'];

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitiveFields, true)) {
                unset($values[$key]);
            }
        }

        return $values;
    }
}
