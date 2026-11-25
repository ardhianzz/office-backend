<?php

namespace App\Http\Controllers\AdminIT;

use App\Http\Controllers\Controller;
use App\Models\Master\GrupModul;
use App\Models\Master\User;
use App\Models\Master\UserLog;
use App\Services\UserLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PenggunaController extends Controller
{
    public function systemLog(Request $request)
    {
        // 1. Validasi request
        $validated = $request->validate([
            'nik' => 'sometimes|nullable|string|max:50',
            'nama' => 'sometimes|nullable|string|max:150',
            'activity' => 'sometimes|nullable|string|max:100',
            'module' => 'sometimes|nullable|string|max:100',
            'ip_address' => 'sometimes|nullable|string|max:50',
            'method' => 'sometimes|nullable|string|max:10',
            'status_code' => 'sometimes|nullable|integer',
            'reference_type' => 'sometimes|nullable|string|max:255',
            'reference_id' => 'sometimes|nullable|string|max:100',
            'tanggal_mulai' => 'sometimes|nullable|date',
            'tanggal_selesai' => 'sometimes|nullable|date|after_or_equal:tanggal_mulai',
            'per_page' => 'sometimes|nullable|integer|min:1|max:100',
            'page' => 'sometimes|nullable|integer|min:1',
        ]);

        $perPage = $validated['per_page'] ?? 10;

        // 2. Query seluruh log sistem
        $query = UserLog::query()
            ->with(['user:id,nik', 'user.profil_user:id_user,nama'])
            ->orderByDesc('created_at');

        // 3. Filter NIK
        if (!empty($validated['nik'])) {
            $query->whereHas('user', function ($q) use ($validated) {
                $q->where('nik', 'ILIKE', '%' . $validated['nik'] . '%');
            });
        }

        // 4. Filter nama
        if (!empty($validated['nama'])) {
            $query->whereHas('user.profil_user', function ($q) use ($validated) {
                $q->where('nama', 'ILIKE', '%' . $validated['nama'] . '%');
            });
        }

        // 5. Filter aktivitas
        if (!empty($validated['activity'])) {
            $query->where('activity', 'ILIKE', '%' . $validated['activity'] . '%');
        }

        // 6. Filter modul
        if (!empty($validated['module'])) {
            $query->where('module', 'ILIKE', '%' . $validated['module'] . '%');
        }

        // 7. Filter IP Address
        if (!empty($validated['ip_address'])) {
            $query->where('ip_address', 'ILIKE', '%' . $validated['ip_address'] . '%');
        }

        // 8. Filter HTTP Method
        if (!empty($validated['method'])) {
            $query->where('method', strtoupper($validated['method']));
        }

        // 9. Filter HTTP Status
        if (isset($validated['status_code'])) {
            $query->where('status_code', $validated['status_code']);
        }

        // 10. Filter reference type
        if (!empty($validated['reference_type'])) {
            $query->where('reference_type', 'ILIKE', '%' . $validated['reference_type'] . '%');
        }

        // 11. Filter reference ID
        if (!empty($validated['reference_id'])) {
            $query->where('reference_id', $validated['reference_id']);
        }

        // 12. Filter tanggal mulai
        if (!empty($validated['tanggal_mulai'])) {
            $query->whereDate('created_at', '>=', $validated['tanggal_mulai']);
        }

        // 13. Filter tanggal selesai
        if (!empty($validated['tanggal_selesai'])) {
            $query->whereDate('created_at', '<=', $validated['tanggal_selesai']);
        }

        // 14. Pagination
        $logs = $query->paginate($perPage);

        // 15. Response
        return response()->json(
            [
                'success' => true,
                'message' => 'Log sistem berhasil diambil.',
                'data' => $logs->getCollection()->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'user_id' => $log->user_id,
                        'nik' => $log->user?->nik,
                        'nama' => $log->user?->profil_user?->nama,

                        'activity' => $log->activity,
                        'description' => $log->description,
                        'module' => $log->module,

                        'reference_type' => $log->reference_type,
                        'reference_id' => $log->reference_id,

                        'ip_address' => $log->ip_address,
                        'user_agent' => $log->user_agent,

                        'method' => $log->method,
                        'url' => $log->url,
                        'status_code' => $log->status_code,

                        'old_values' => $log->old_values,
                        'new_values' => $log->new_values,

                        'login_identifier' => $log->login_identifier,
                        'created_at' => $log->created_at,
                    ];
                }),

                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                    'last_page' => $logs->lastPage(),
                    'from' => $logs->firstItem(),
                    'to' => $logs->lastItem(),
                ],
            ],
            200,
        );
    }

    public function loginHistory(Request $request)
    {
        $validated = $request->validate([
            'nik' => 'sometimes|nullable|string|max:50',
            'nama' => 'sometimes|nullable|string|max:150',
            'ip_address' => 'sometimes|nullable|string|max:50',
            'login_identifier' => 'sometimes|nullable|string|max:100',
            'status_code' => 'sometimes|nullable|integer',
            'tanggal_mulai' => 'sometimes|nullable|date',
            'tanggal_selesai' => 'sometimes|nullable|date|after_or_equal:tanggal_mulai',
            'per_page' => 'sometimes|nullable|integer|min:1|max:100',
            'page' => 'sometimes|nullable|integer|min:1',
        ]);

        $perPage = $validated['per_page'] ?? 10;

        $query = UserLog::query()
            ->with(['user:id,nik', 'user.profil_user:id_user,nama'])
            ->whereIn('activity', ['LOGIN', 'LOGIN_SUCCESS', 'LOGIN_FAILED', 'LOGIN_BLOCKED', 'LOGOUT', 'FAILED_LOGIN'])
            ->orderByDesc('created_at');

        // Filter NIK
        if (!empty($validated['nik'])) {
            $query->whereHas('user', function ($q) use ($validated) {
                $q->where('nik', 'ILIKE', '%' . $validated['nik'] . '%');
            });
        }

        // Filter nama
        if (!empty($validated['nama'])) {
            $query->whereHas('user.profil_user', function ($q) use ($validated) {
                $q->where('nama', 'ILIKE', '%' . $validated['nama'] . '%');
            });
        }

        // Filter IP Address
        if (!empty($validated['ip_address'])) {
            $query->where('ip_address', 'ILIKE', '%' . $validated['ip_address'] . '%');
        }

        // Filter login identifier
        if (!empty($validated['login_identifier'])) {
            $query->where('login_identifier', 'ILIKE', '%' . $validated['login_identifier'] . '%');
        }

        // Filter status HTTP
        if (isset($validated['status_code'])) {
            $query->where('status_code', $validated['status_code']);
        }

        // Filter tanggal mulai
        if (!empty($validated['tanggal_mulai'])) {
            $query->whereDate('created_at', '>=', $validated['tanggal_mulai']);
        }

        // Filter tanggal selesai
        if (!empty($validated['tanggal_selesai'])) {
            $query->whereDate('created_at', '<=', $validated['tanggal_selesai']);
        }

        $logs = $query->paginate($perPage);

        return response()->json(
            [
                'success' => true,
                'message' => 'Riwayat login berhasil diambil.',
                'data' => $logs->getCollection()->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'nik' => $log->user?->nik,
                        'nama' => $log->user?->profil_user?->nama,
                        'activity' => $log->activity,
                        'description' => $log->description,
                        'login_identifier' => $log->login_identifier,
                        'ip_address' => $log->ip_address,
                        'user_agent' => $log->user_agent,
                        'method' => $log->method,
                        'url' => $log->url,
                        'status_code' => $log->status_code,
                        'created_at' => $log->created_at,
                    ];
                }),
                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                    'last_page' => $logs->lastPage(),
                    'from' => $logs->firstItem(),
                    'to' => $logs->lastItem(),
                ],
            ],
            200,
        );
    }

    public function hakAkses()
    {
        $data = GrupModul::query()
            ->select(['id', 'nama', 'level'])
            ->with(['modul:id,nama,keterangan'])
            ->orderBy('level')
            ->orderBy('nama')
            ->get();

        return response()->json(
            [
                'success' => true,
                'message' => 'Data hak akses berhasil diambil.',
                'data' => $data,
            ],
            200,
        );
    }

    public function update(Request $request, UserLogService $logService)
    {
        // 1. Validasi NIK lama
        $request->validate([
            'nik' => 'required|string',
        ]);

        // 2. Cari user berdasarkan NIK lama
        /** @var User|null $user */
        $user = User::query()
            ->select(['id', 'nik', 'is_active', 'is_notified', 'autosave'])
            ->with(['profil_user:id_user,nama,email', 'user_grup_modul:id,id_user,id_grup_modul', 'user_grup_modul.grup_modul:id,nama,level'])
            ->where('nik', $request->nik)
            ->first();

        if (!$user) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        // 3. Ambil ID grup modul saat ini
        $currentGrupModul = $user->user_grup_modul?->id_grup_modul;

        // 4. Validasi seluruh data
        $validated = $request->validate([
            'nik' => 'required|string',

            'nik_baru' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('master_sys.user', 'nik')->ignore($user->id)],

            'nama' => 'sometimes|nullable|string|max:150',
            'email' => 'sometimes|nullable|email|max:150',

            'is_active' => 'sometimes|required|boolean',
            'is_notified' => 'sometimes|required|boolean',

            'grup_modul' => 'sometimes|nullable|integer',
        ]);

        // 5. Simpan data sebelum perubahan
        $oldValues = [
            'nik' => $user->nik,
            'is_active' => $user->is_active,
            'is_notified' => $user->is_notified,
            'autosave' => $user->autosave,
            'nama' => $user->profil_user?->nama,
            'email' => $user->profil_user?->email,
            'grup_modul' => $currentGrupModul,
        ];

        // 6. Ambil data request
        $requestedValues = collect($validated)
            ->only(['nik_baru', 'is_active', 'is_notified', 'nama', 'email', 'grup_modul'])
            ->filter(function ($value, $key) {
                // Nilai kosong tidak menimpa data lama
                if (in_array($key, ['nik_baru', 'nama', 'email', 'grup_modul'], true)) {
                    return $value !== null && $value !== '';
                }

                return true;
            })
            ->toArray();

        // 7. Data saat ini untuk perbandingan
        $currentValues = [
            'nik_baru' => $user->nik,
            'is_active' => (bool) $user->is_active,
            'is_notified' => (bool) $user->is_notified,
            'nama' => $user->profil_user?->nama,
            'email' => $user->profil_user?->email,
            'grup_modul' => $currentGrupModul !== null ? (int) $currentGrupModul : null,
        ];

        // 8. Periksa perubahan data
        $changes = [];

        foreach ($requestedValues as $key => $value) {
            $currentValue = $currentValues[$key] ?? null;

            // Konversi status menjadi boolean
            if (in_array($key, ['is_active', 'is_notified'], true)) {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }

            // Konversi grup modul menjadi integer
            if ($key === 'grup_modul') {
                $value = (int) $value;
                $currentValue = $currentValue !== null ? (int) $currentValue : null;
            }

            // Simpan hanya jika terdapat perubahan
            if ($value != $currentValue) {
                $changes[$key] = $value;
            }
        }

        // 9. Jika tidak ada perubahan
        if (empty($changes)) {
            return response()->json(
                [
                    'success' => true,
                    'message' => 'Tidak ada data yang diubah.',
                    'data' => [
                        'nik' => $user->nik,
                        'nama' => $user->profil_user?->nama,
                        'email' => $user->profil_user?->email,
                        'is_active' => $user->is_active,
                        'is_notified' => $user->is_notified,
                        'autosave' => $user->autosave,
                        'grup_modul' => $user->user_grup_modul
                            ? [
                                'id' => $user->user_grup_modul->grup_modul?->id,
                                'nama' => $user->user_grup_modul->grup_modul?->nama,
                                'level' => $user->user_grup_modul->grup_modul?->level,
                            ]
                            : null,
                    ],
                ],
                200,
            );
        }

        // 10. Update dalam transaksi
        DB::connection('master_sys')->transaction(function () use ($user, $changes) {
            // Update tabel user
            $userData = collect($changes)
                ->only(['nik_baru', 'is_active', 'is_notified'])
                ->toArray();

            if (isset($userData['nik_baru'])) {
                $userData['nik'] = $userData['nik_baru'];
                unset($userData['nik_baru']);
            }

            if (!empty($userData)) {
                $user->fill($userData);

                if ($user->isDirty()) {
                    $user->save();
                }
            }

            // Update tabel profil_user
            $profilData = collect($changes)
                ->only(['nama', 'email'])
                ->toArray();

            if (!empty($profilData) && $user->profil_user) {
                $user->profil_user->fill($profilData);

                if ($user->profil_user->isDirty()) {
                    $user->profil_user->save();
                }
            }

            // Update grup modul pengguna
            if (isset($changes['grup_modul'])) {
                $grupId = $changes['grup_modul'];

                // Pastikan ID grup tersedia
                $grupExists = GrupModul::where('id', $grupId)->exists();

                if (!$grupExists) {
                    throw ValidationException::withMessages([
                        'grup_modul' => ['ID grup modul tidak ditemukan.'],
                    ]);
                }

                // Ganti grup modul lama dengan grup modul baru
                $user->grup_modul()->sync([$grupId]);
            }
        });

        // 11. Ambil kembali data terbaru
        $user->refresh();

        $user->load(['profil_user:id_user,nama,email', 'user_grup_modul:id,id_user,id_grup_modul', 'user_grup_modul.grup_modul:id,nama,level']);

        // 12. Ambil grup modul terbaru
        $newGrupModul = $user->user_grup_modul?->id_grup_modul;

        // 13. Data setelah perubahan
        $newValues = [
            'nik' => $user->nik,
            'is_active' => $user->is_active,
            'is_notified' => $user->is_notified,
            'autosave' => $user->autosave,
            'nama' => $user->profil_user?->nama,
            'email' => $user->profil_user?->email,
            'grup_modul' => $newGrupModul,
        ];

        // 14. Catat audit log
        $logService->auditModel('UPDATE', $user, $oldValues, $newValues);

        // 15. Response berhasil
        return response()->json(
            [
                'success' => true,
                'message' => 'Data pegawai berhasil diperbarui.',
                'data' => [
                    'nik' => $user->nik,
                    'nama' => $user->profil_user?->nama,
                    'email' => $user->profil_user?->email,
                    'is_active' => $user->is_active,
                    'is_notified' => $user->is_notified,
                    'autosave' => $user->autosave,
                    'grup_modul' => $user->user_grup_modul
                        ? [
                            'id' => $user->user_grup_modul->grup_modul?->id,
                            'nama' => $user->user_grup_modul->grup_modul?->nama,
                            'level' => $user->user_grup_modul->grup_modul?->level,
                        ]
                        : null,
                ],
            ],
            200,
        );
    }

    public function show(Request $request, UserLogService $logService)
    {
        $validated = $request->validate([
            'nik' => 'required|string',
        ]);

        $user = User::query()
            ->select(['id', 'nik', 'is_active', 'id_juu_aktif', 'id_juu_default', 'is_notified', 'autosave'])
            ->with(['profil_user:id_user,nama,email', 'user_grup_modul:id,id_user,id_grup_modul', 'user_grup_modul.grup_modul:id,nama,level', 'jabatan_unit:id,id_jabatan,id_unit', 'jabatan_unit.jabatan:id,nama,nama_en', 'jabatan_unit.unit:id,kode,nama'])
            ->where('nik', $validated['nik'])
            ->first();

        if (!$user) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data pegawai tidak ditemukan.',
                ],
                404,
            );
        }

        $logService->view('Melihat detail data pegawai dengan NIK: ' . $user->nik, $user);

        return response()->json(
            [
                'success' => true,
                'message' => 'Detail pegawai berhasil diambil.',
                'data' => $user,
            ],
            200,
        );
    }

    public function index(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'nik' => 'nullable|string|max:150',
            'nama' => 'nullable|string|max:150',
            'status' => 'nullable|in:aktif,nonaktif,semua',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Parameter request tidak valid.',
                    'errors' => $validator->errors(),
                ],
                422,
            );
        }

        $query = User::query()
            ->select(['id', 'nik', 'is_active', 'id_juu_aktif', 'id_juu_default', 'is_notified', 'autosave'])
            ->with(['profil_user:id_user,nama,email', 'user_grup_modul:id,id_user,id_grup_modul', 'user_grup_modul.grup_modul:id,nama,level']);

        if ($request->filled('nik')) {
            $nik = trim($request->nik);

            $query->where('nik', 'ILIKE', "%{$nik}%");
        }
        if ($request->filled('nama')) {
            $nama = trim($request->nama);

            $query->whereHas('profil_user', function ($q) use ($nama) {
                $q->where('nama', 'ILIKE', "%{$nama}%");
            });
        }

        if ($request->filled('status') && $request->status !== 'semua') {
            $query->where('is_active', $request->status === 'aktif');
        }

        $query->orderByDesc('id');

        $perPage = $request->integer('per_page', 10);

        $pengguna = $query->paginate($perPage);

        $logService->view('Melihat daftar data pengguna');

        return response()->json(
            [
                'success' => true,
                'message' => 'Daftar data pengguna berhasil diambil.',
                'data' => $pengguna->items(),
                'pagination' => [
                    'current_page' => $pengguna->currentPage(),
                    'per_page' => $pengguna->perPage(),
                    'total' => $pengguna->total(),
                    'last_page' => $pengguna->lastPage(),
                    'from' => $pengguna->firstItem(),
                    'to' => $pengguna->lastItem(),
                    'has_more_pages' => $pengguna->hasMorePages(),
                ],
            ],
            200,
        );
    }
}
