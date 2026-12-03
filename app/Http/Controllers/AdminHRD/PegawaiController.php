<?php

namespace App\Http\Controllers\AdminHRD;

use App\Http\Controllers\Controller;
use App\Models\Master\User;
use App\Services\UserLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PegawaiController extends Controller
{
    public function tambahJabatan(Request $request, UserLogService $logService)
    {
        // 1. Validasi request
        $validated = $request->validate([
            'nik' => 'required|string|max:50',
            'id_jabatan' => 'required|integer',
            'id_unit' => 'required|integer',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'sometimes|nullable|date',
        ]);

        $connection = DB::connection('master_sys');

        // 2. Cari pegawai
        $user = User::query()->where('nik', $validated['nik'])->first();

        if (!$user) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        // 3. Validasi tanggal
        if (!empty($validated['tanggal_selesai']) && $validated['tanggal_selesai'] < $validated['tanggal_mulai']) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
                ],
                422,
            );
        }

        // 4. Cari kombinasi jabatan dan unit
        $jabatanUnit = $connection->table('jabatan_unit')->where('id_jabatan', $validated['id_jabatan'])->where('id_unit', $validated['id_unit'])->first();

        if (!$jabatanUnit) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Kombinasi jabatan dan unit tidak ditemukan.',
                ],
                404,
            );
        }

        // 5. Simpan jabatan baru
        $newPivotId = $connection->transaction(function () use ($connection, $user, $jabatanUnit, $validated) {
            $newId = $connection->table('jabatan_unit_user')->insertGetId([
                'id_user' => $user->id,
                'id_jabatan_unit' => $jabatanUnit->id,
                'tanggal_mulai' => $validated['tanggal_mulai'],
                'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
            ]);

            // Jika belum memiliki jabatan aktif utama,
            // jadikan jabatan baru sebagai jabatan aktif utama.
            if (empty($user->id_juu_aktif)) {
                $connection
                    ->table('user')
                    ->where('id', $user->id)
                    ->update([
                        'id_juu_aktif' => $newId,
                    ]);
            }

            return $newId;
        });

        // 6. Ambil data jabatan yang baru ditambahkan
        $newPivot = $connection->table('jabatan_unit_user')->where('id', $newPivotId)->where('id_user', $user->id)->first();

        // 7. Data untuk audit
        $newValues = [
            'nik' => $user->nik,
            'id_jabatan_unit_user' => $newPivot->id,
            'id_jabatan' => $validated['id_jabatan'],
            'id_unit' => $validated['id_unit'],
            'tanggal_mulai' => $newPivot->tanggal_mulai,
            'tanggal_selesai' => $newPivot->tanggal_selesai,
        ];

        $logService->auditModel('CREATE', $user, null, $newValues);

        // 8. Response
        return response()->json(
            [
                'success' => true,
                'message' => 'Jabatan baru berhasil ditambahkan.',
                'data' => [
                    'nik' => $user->nik,
                    'id_jabatan_unit_user' => $newPivot->id,
                    'id_jabatan' => $validated['id_jabatan'],
                    'id_unit' => $validated['id_unit'],
                    'tanggal_mulai' => $newPivot->tanggal_mulai,
                    'tanggal_selesai' => $newPivot->tanggal_selesai,
                    'id_juu_aktif' => $user->id_juu_aktif ?: $newPivotId,
                ],
            ],
            201,
        );
    }

    public function updateJabatan(Request $request, UserLogService $logService)
    {
        $validated = $request->validate([
            'nik' => 'required|string|max:50',
            'id_jabatan_unit_user' => 'required|integer',
            'id_jabatan' => 'required|integer',
            'id_unit' => 'required|integer',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'sometimes|nullable|date',
        ]);

        $connection = DB::connection('master_sys');

        // 1. Cari pegawai
        $user = User::query()->where('nik', $validated['nik'])->first();

        if (!$user) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        // 2. Cari riwayat jabatan berdasarkan ID pivot dan user
        $currentPivot = $connection->table('jabatan_unit_user')->where('id', $validated['id_jabatan_unit_user'])->where('id_user', $user->id)->first();

        if (!$currentPivot) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Riwayat jabatan tidak ditemukan / jabatan tidak ada.',
                ],
                404,
            );
        }

        // 3. Validasi tanggal selesai
        if (!empty($validated['tanggal_selesai']) && $validated['tanggal_selesai'] < $validated['tanggal_mulai']) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
                ],
                422,
            );
        }

        // 4. Cari kombinasi jabatan dan unit
        $jabatanUnit = $connection->table('jabatan_unit')->where('id_jabatan', $validated['id_jabatan'])->where('id_unit', $validated['id_unit'])->first();

        if (!$jabatanUnit) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Kombinasi jabatan dan unit tidak ditemukan. Silahkan tambahan kombinasi jabatan - unit terlebih dahulu',
                ],
                404,
            );
        }

        // 5. Data lama untuk audit
        $oldJabatanUnit = $connection->table('jabatan_unit')->where('id', $currentPivot->id_jabatan_unit)->first();

        $oldValues = [
            'nik' => $user->nik,
            'id_jabatan_unit_user' => $currentPivot->id,
            'id_jabatan' => $oldJabatanUnit?->id_jabatan,
            'id_unit' => $oldJabatanUnit?->id_unit,
            'tanggal_mulai' => $currentPivot->tanggal_mulai,
            'tanggal_selesai' => $currentPivot->tanggal_selesai,
        ];

        // 6. Update riwayat jabatan yang dipilih
        $connection->transaction(function () use ($connection, $currentPivot, $user, $jabatanUnit, $validated) {
            $connection
                ->table('jabatan_unit_user')
                ->where('id', $currentPivot->id)
                ->where('id_user', $user->id)
                ->update([
                    'id_jabatan_unit' => $jabatanUnit->id,
                    'tanggal_mulai' => $validated['tanggal_mulai'],
                    'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
                ]);
        });

        // 7. Ambil data terbaru
        $newPivot = $connection->table('jabatan_unit_user')->where('id', $currentPivot->id)->where('id_user', $user->id)->first();

        $newJabatanUnit = $connection->table('jabatan_unit')->where('id', $newPivot->id_jabatan_unit)->first();

        // 8. Data baru untuk audit
        $newValues = [
            'nik' => $user->nik,
            'id_jabatan_unit_user' => $newPivot->id,
            'id_jabatan' => $newJabatanUnit?->id_jabatan,
            'id_unit' => $newJabatanUnit?->id_unit,
            'tanggal_mulai' => $newPivot->tanggal_mulai,
            'tanggal_selesai' => $newPivot->tanggal_selesai,
        ];

        // 9. Audit log
        $logService->auditModel('UPDATE', $user, $oldValues, $newValues);

        // 10. Response
        return response()->json(
            [
                'success' => true,
                'message' => 'Data jabatan pegawai berhasil diperbarui.',
                'data' => [
                    'nik' => $user->nik,
                    'id_jabatan_unit_user' => $newPivot->id,
                    'id_jabatan' => $newJabatanUnit?->id_jabatan,
                    'id_unit' => $newJabatanUnit?->id_unit,
                    'tanggal_mulai' => $newPivot->tanggal_mulai,
                    'tanggal_selesai' => $newPivot->tanggal_selesai,
                ],
            ],
            200,
        );
    }

    public function update(Request $request, UserLogService $logService)
    {
        $validated = $request->validate([
            'nik' => 'required|string|max:50',
            'nama' => 'sometimes|nullable|string|max:150',
            'email' => 'sometimes|nullable|email|max:150',
        ]);

        $connection = DB::connection('master_sys');

        $user = User::query()->where('nik', $validated['nik'])->first();

        if (!$user) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        $profil = $connection->table('profil_user')->where('id_user', $user->id)->first();

        if (!$profil) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data profil pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        // Periksa perubahan
        $changes = [];

        foreach (['nama', 'email'] as $field) {
            $value = $validated[$field] ?? $profil->$field;

            if ($value != $profil->$field) {
                $changes[$field] = $value;
            }
        }

        // Tidak ada perubahan
        if (empty($changes)) {
            return response()->json(
                [
                    'success' => true,
                    'message' => 'Tidak ada data yang diubah.',
                    'data' => [
                        'nik' => $user->nik,
                        'nama' => $profil->nama,
                        'email' => $profil->email,
                    ],
                ],
                200,
            );
        }

        $oldValues = [
            'nik' => $user->nik,
            'nama' => $profil->nama,
            'email' => $profil->email,
        ];

        // Update profil
        $connection->table('profil_user')->where('id_user', $user->id)->update($changes);

        // Ambil data terbaru
        $profil = $connection->table('profil_user')->where('id_user', $user->id)->first();

        $newValues = [
            'nik' => $user->nik,
            'nama' => $profil->nama,
            'email' => $profil->email,
        ];

        // Audit log
        $logService->auditModel('UPDATE', $user, $oldValues, $newValues);

        return response()->json(
            [
                'success' => true,
                'message' => 'Data profil pegawai berhasil diperbarui.',
                'data' => [
                    'nik' => $user->nik,
                    'nama' => $profil->nama,
                    'email' => $profil->email,
                ],
            ],
            200,
        );
    }

    public function show(Request $request, UserLogService $logService)
    {
        // 1. Validasi request
        $validated = $request->validate([
            'nik' => 'required|string|max:50',
        ]);

        // 2. Cari data pegawai
        $pegawai = User::query()
            ->select(['id', 'nik', 'is_active', 'is_notified', 'autosave', 'id_juu_aktif', 'id_juu_default'])
            ->with(['profil_user:id_user,nama,email', 'jabatan_unit:id,id_jabatan,id_unit', 'jabatan_unit.jabatan:id,nama,nama_en', 'jabatan_unit.unit:id,nama', 'user_grup_modul:id,id_user,id_grup_modul', 'user_grup_modul.grup_modul:id,kode,nama,level'])
            ->where('nik', $validated['nik'])
            ->first();

        // 3. Jika pegawai tidak ditemukan
        if (!$pegawai) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        $logService->view('Melihat detail data pegawai dengan NIK: ' . $pegawai->nik, $pegawai);

        // 4. Response
        return response()->json(
            [
                'success' => true,
                'message' => 'Detail pegawai berhasil diambil.',
                'data' => [
                    'id' => $pegawai->id,
                    'nik' => $pegawai->nik,

                    // Informasi profil
                    'profil' => [
                        'nama' => $pegawai->profil_user?->nama,
                        'email' => $pegawai->profil_user?->email,
                    ],

                    // Informasi akun
                    'akun' => [
                        'is_active' => $pegawai->is_active,
                        'is_notified' => $pegawai->is_notified,
                        'autosave' => $pegawai->autosave,
                    ],

                    // Informasi jabatan dan unit
                    'jabatan_unit' => $pegawai->jabatan_unit->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'id_juu' => $item->pivot->id,
                            'id_jabatan' => $item->id_jabatan,
                            'jabatan' => [
                                'id' => $item->jabatan?->id,
                                'nama' => $item->jabatan?->nama,
                                'nama_en' => $item->jabatan?->nama_en,
                                // 'tanggal' => $iyem
                            ],
                            'id_unit' => $item->id_unit,
                            'unit' => [
                                'id' => $item->unit?->id,
                                'nama' => $item->unit?->nama,
                            ],
                            // Tanggal dari tabel pivot
                            'tanggal_mulai' => $item->pivot->tanggal_mulai,
                            'tanggal_selesai' => $item->pivot->tanggal_selesai,
                        ];
                    }),

                    // Informasi jabatan aktif dan default
                    'id_juu_aktif' => $pegawai->id_juu_aktif,
                    'id_juu_default' => $pegawai->id_juu_default,

                    // Hak akses
                    'grup_modul' => $pegawai->user_grup_modul
                        ? [
                            'id' => $pegawai->user_grup_modul->grup_modul?->id,
                            'kode' => $pegawai->user_grup_modul->grup_modul?->kode,
                            'nama' => $pegawai->user_grup_modul->grup_modul?->nama,
                            'level' => $pegawai->user_grup_modul->grup_modul?->level,
                        ]
                        : null,
                ],
            ],
            200,
        );
    }

    public function index(Request $request, UserLogService $logService)
    {
        // 1. Validasi request
        $validated = $request->validate([
            'nik' => 'sometimes|nullable|string|max:50',
            'nama' => 'sometimes|nullable|string|max:150',
            'is_active' => 'sometimes|nullable|boolean',
            'id_jabatan' => 'sometimes|nullable|integer',
            'id_unit' => 'sometimes|nullable|integer',
            'per_page' => 'sometimes|nullable|integer|min:1|max:100',
            'page' => 'sometimes|nullable|integer|min:1',
        ]);

        $perPage = $validated['per_page'] ?? 10;
        $page = $validated['page'] ?? 1;

        // 2. Query data pegawai
        $query = User::query()
            ->select(['id', 'nik', 'is_active', 'is_notified', 'autosave', 'id_juu_aktif', 'id_juu_default'])
            ->with(['profil_user:id_user,nama,email', 'jabatan_unit:id,id_jabatan,id_unit', 'jabatan_unit.jabatan:id,nama,nama_en', 'jabatan_unit.unit:id,nama'])
            ->orderBy('nik');

        // 3. Filter NIK
        if (!empty($validated['nik'])) {
            $query->where('nik', 'ILIKE', '%' . $validated['nik'] . '%');
        }

        // 4. Filter nama
        if (!empty($validated['nama'])) {
            $query->whereHas('profil_user', function ($q) use ($validated) {
                $q->where('nama', 'ILIKE', '%' . $validated['nama'] . '%');
            });
        }

        // 5. Filter status aktif
        if (isset($validated['is_active'])) {
            $query->where('is_active', $validated['is_active']);
        }

        // 6. Filter jabatan
        if (!empty($validated['id_jabatan'])) {
            $query->whereHas('jabatan_unit', function ($q) use ($validated) {
                $q->where('id_jabatan', $validated['id_jabatan']);
            });
        }

        // 7. Filter unit
        if (!empty($validated['id_unit'])) {
            $query->whereHas('jabatan_unit', function ($q) use ($validated) {
                $q->where('id_unit', $validated['id_unit']);
            });
        }

        // 8. Pagination
        $pegawai = $query->paginate($perPage, ['*'], 'page', $page);

        $logService->view('Melihat daftar pegawai pada modul Admin HRD');

        // 9. Response
        return response()->json(
            [
                'success' => true,
                'message' => 'Data pegawai berhasil diambil.',

                'data' => $pegawai->getCollection()->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'nik' => $user->nik,

                        'nama' => $user->profil_user?->nama,
                        'email' => $user->profil_user?->email,

                        'is_active' => $user->is_active,
                        'is_notified' => $user->is_notified,
                        'autosave' => $user->autosave,

                        'id_juu_aktif' => $user->id_juu_aktif,
                        'id_juu_default' => $user->id_juu_default,

                        'jabatan_unit' => $user->jabatan_unit->map(function ($item) {
                            return [
                                'id' => $item->id,
                                'id_jabatan' => $item->id_jabatan,
                                'id_unit' => $item->id_unit,

                                'jabatan' => [
                                    'id' => $item->jabatan?->id,
                                    'nama' => $item->jabatan?->nama,
                                    'nama_en' => $item->jabatan?->nama_en,
                                ],
                                'unit' => [
                                    'id' => $item->unit?->id,
                                    'nama' => $item->unit?->nama,
                                ],
                            ];
                        }),
                    ];
                }),

                'pagination' => [
                    'current_page' => $pegawai->currentPage(),
                    'per_page' => $pegawai->perPage(),
                    'total' => $pegawai->total(),
                    'last_page' => $pegawai->lastPage(),
                    'from' => $pegawai->firstItem(),
                    'to' => $pegawai->lastItem(),
                ],
            ],
            200,
        );
    }
}
