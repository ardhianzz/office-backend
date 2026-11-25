<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Master\User;
use App\Services\UserLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Tymon\JWTAuth\Facades\JWTAuth;
use Throwable;

class AuthController extends Controller
{
    public function login(
        Request $request,
        UserLogService $logService
    ) {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string|max:150',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            $identifier = (string) $request->input('username', '');

            $logService->loginFailed(
                $identifier,
                'Percobaan login dengan input yang tidak valid.'
            );

            return response()->json([
                'success' => false,
                'message' => 'Username dan password wajib diisi.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $identifier = $request->input('username');

        $user = User::where('nik', $identifier)->first();

        if (!$user) {
            $logService->loginFailed(
                $identifier,
                'Percobaan login menggunakan NIK yang tidak terdaftar.'
            );

            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
            ], 401);
        }

        if (!$user->is_active) {
            $logService->loginBlocked(
                $user->id,
                $identifier,
                'Percobaan login menggunakan akun yang tidak aktif.'
            );

            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak aktif. Silakan hubungi administrator.',
            ], 403);
        }

        if (!Hash::check($request->password, $user->password)) {
            $logService->loginFailed(
                $identifier,
                'Percobaan login menggunakan password yang salah.',
                $user->id
            );

            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
            ], 401);
        }

        try {
            $token = JWTAuth::claims([
                'user_agent_hash' => hash(
                    'sha256',
                    $request->userAgent() ?? ''
                ),
            ])->fromUser($user);

            $user->access_token = $token;
            $user->save();

            $logService->loginSuccess(
                $user->id,
                $identifier
            );

            return response()->json([
                'success' => true,
                'message' => 'Login berhasil.',
                'data' => [
                    'token_type' => 'Bearer',
                    'access_token' => $token,
                    'expires_in' => config('jwt.ttl') * 60,
                    'user' => [
                        'id' => $user->id,
                        'nik' => $user->nik,
                        'is_active' => $user->is_active,
                    ],
                ],
            ], 200);
        } catch (Throwable $e) {

            Log::error('Login JWT Error', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            $logService->record([
                'user_id' => $user->id,
                'activity' => 'LOGIN_ERROR',
                'description' => 'Terjadi kesalahan saat membuat token autentikasi.',
                'login_identifier' => $identifier,
                'status_code' => 500,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat token autentikasi.',
            ], 500);
        }
    }

    public function logout(
        Request $request,
        UserLogService $logService
    ) {
        /** @var \App\Models\Master\User|null $user */
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], 401);
        }

        try {
            $logService->logout($user->id);

            $user->access_token = null;
            $user->save();

            JWTAuth::parseToken()->invalidate();

            return response()->json([
                'success' => true,
                'message' => 'Logout berhasil.',
            ], 200);
        } catch (\Throwable $e) {

            Log::error('Logout Error', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal melakukan logout.',
            ], 500);
        }
    }
}
