<?php

use App\Http\Controllers\AdminHRD\JabatanController;
use App\Http\Controllers\AdminHRD\PegawaiController;
use App\Http\Controllers\AdminHRD\JabatanUnitController;
use App\Http\Controllers\AdminHRD\JabatanUnitUserController;
use App\Http\Controllers\AdminIT\PenggunaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Surat\SuratController;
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
            Route::post('/pegawai', [PegawaiController::class, 'index']);
            Route::post('/pegawai/detail', [PegawaiController::class, 'show']);
            Route::post('/pegawai/ubah', [PegawaiController::class, 'update']);
            Route::post('/pegawai/jabatan/ubah', [PegawaiController::class, 'updateJabatan']);
            Route::post('/pegawai/jabatan/tambah', [PegawaiController::class, 'tambahJabatan']);

            Route::prefix('jabatan')->group(function () {
                Route::post('/', [JabatanController::class, 'index']);
                Route::post('/detail', [JabatanController::class, 'show']);
                Route::post('/tambah', [JabatanController::class, 'store']);
                Route::post('/ubah', [JabatanController::class, 'update']);
                Route::post('/hapus', [JabatanController::class, 'destroy']);
            });

            Route::prefix('jabatan-unit')
                ->controller(JabatanUnitController::class)
                ->group(function () {
                    Route::post('/', 'index');
                    Route::get('/{id}', 'show');
                    Route::post('/tambah', 'store');
                    Route::post('/ubah', 'update');
                    Route::post('/hapus', 'destroy');
                });

            Route::prefix('jabatan-unit-user')
                ->controller(JabatanUnitUserController::class)
                ->group(function () {
                    Route::post('/', 'index');
                    Route::get('/{id}', 'show');
                    Route::post('/tambah', 'store');
                    Route::post('/ubah', 'update');
                    Route::post('/hapus', 'destroy');
                });

        });

    Route::prefix('e-letter')
    ->middleware('module.access:pegawai')
    ->group(function () {
        Route::prefix('surat')->controller(SuratController::class)->group(function () {
            Route::post('/sk/tambah', 'store');
            Route::post('/sk/ubah', 'ubah');
            Route::post('/sk/kirim', 'kirim');
            Route::post('/sk/periksa', 'periksa');
            Route::post('sk/daftar/draft', 'daftarDokumenKeluarDraf');
            Route::post('sk/daftar/perlu-proses', 'daftarDokumenKeluarPerluProses');
            Route::post('sk/daftar/monitor', 'daftarDokumenKeluarMonitor');
        });
    });
});
