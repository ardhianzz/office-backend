<?php

use App\Http\Controllers\AdminIT\PenggunaController;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::middleware(['user.log', 'auth:api', 'user.agent'])->group(function () {
    // Logout
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::prefix('admin-it')
        ->middleware('module.access:admin it')
        ->group(function () {
            Route::post('/pengguna', [PenggunaController::class, 'index']);
            Route::post('/pengguna/detail', [PenggunaController::class, 'show']);
            Route::post('/pengguna/ubah', [PenggunaController::class, 'update']);
            Route::post('/hak-akses', [PenggunaController::class, 'hakAkses']);
            Route::post('/user-log', [PenggunaController::class, 'systemLog']);
            Route::post('/user-log/login', [PenggunaController::class, 'loginHistory']);
        });

    // ADMIN HRD
    Route::prefix('admin-hrd')
        ->middleware('module.access:admin hrd')
        ->group(function () {
            // Contoh endpoint admin HRD
            // Route::post('/pegawai', [PegawaiController::class, 'index']);
            // Route::post('/pegawai/detail', [PegawaiController::class, 'show']);
        });
});
