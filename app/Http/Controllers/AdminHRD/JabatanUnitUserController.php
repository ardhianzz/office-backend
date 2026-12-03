<?php

namespace App\Http\Controllers\AdminHRD;

use App\Http\Controllers\Controller;
use App\Models\Master\User;
use App\Models\Master\JabatanUnit;
use App\Models\Master\JabatanUnitUser;
use App\Models\Master\Unit;
use App\Services\UserLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class JabatanUnitUserController extends Controller
{
    public function index(Request $request, UserLogService $logService)
    {
        $query = JabatanUnitUser::query()
            ->select(['id', 'kode', 'id_user', 'id_jabatan_unit', 'id_jenis_juu', 'id_unit_khusus', 'tanggal_mulai', 'tanggal_selesai', 'id_parent'])
            ->with(['user:id,nik', 'user.profil_user:id_user,nama,email', 'jabatan_unit:id,kode,id_unit,id_jabatan,id_parent', 'jabatan_unit.unit:id,nama', 'jabatan_unit.jabatan:id,nama,nama_en']);

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('kode', 'ILIKE', "%{$search}%")
                    ->orWhereHas('user', function ($u) use ($search) {
                        $u->where('nik', 'ILIKE', "%{$search}%")->orWhereHas('profil_user', function ($p) use ($search) {
                            $p->where('nama', 'ILIKE', "%{$search}%");
                        });
                    })
                    ->orWhereHas('jabatan_unit', function ($j) use ($search) {
                        $j->where('kode', 'ILIKE', "%{$search}%");
                    });
            });
        }

        if ($request->filled('id_user')) {
            $query->where('id_user', $request->id_user);
        }

        if ($request->filled('id_jabatan_unit')) {
            $query->where('id_jabatan_unit', $request->id_jabatan_unit);
        }

        if ($request->filled('id_jenis_juu')) {
            $query->where('id_jenis_juu', $request->id_jenis_juu);
        }

        if ($request->filled('id_unit_khusus')) {
            $query->where('id_unit_khusus', $request->id_unit_khusus);
        }

        if ($request->filled('status')) {
            if ($request->status === 'aktif') {
                $query->whereNull('tanggal_selesai');
            } elseif ($request->status === 'selesai') {
                $query->whereNotNull('tanggal_selesai');
            }
        }

        $logService->view('Melihat daftar Jabatan Unit User pada modul Admin HRD');

        $data = $query->orderBy('id', 'desc')->paginate($request->input('per_page', 10));

        return response()->json([
            'status' => true,
            'message' => 'Data jabatan unit user berhasil diambil',
            'data' => $data,
        ]);
    }

    public function show($id, UserLogService $logService)
    {
        $data = JabatanUnitUser::query()
            ->select(['id', 'kode', 'id_user', 'id_jabatan_unit', 'id_jenis_juu', 'id_unit_khusus', 'tanggal_mulai', 'tanggal_selesai', 'id_parent'])
            ->with(['user:id,nik', 'user.profil_user:id_user,nama,email', 'jabatan_unit:id,kode,id_unit,id_parent', 'jabatan_unit.unit:id,nama', 'unit_khusus:id,nama', 'parent:id,kode'])
            ->find($id);

        if (!$data) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Data jabatan unit user tidak ditemukan',
                ],
                404,
            );
        }

        $logService->view("Melihat detail mapping jabatan-unit ID {$data->id}");

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    public function store(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'kode' => 'nullable|string|max:100',
            'id_user' => 'required|integer',
            'id_jabatan_unit' => 'required|integer',
            'id_jenis_juu' => 'nullable|integer',
            'id_unit_khusus' => 'nullable|integer',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'id_parent' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors(),
                ],
                422,
            );
        }

        if (!User::where('id', $request->id_user)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Pegawai tidak ditemukan',
                ],
                404,
            );
        }

        if (!JabatanUnit::where('id', $request->id_jabatan_unit)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Mapping jabatan-unit tidak ditemukan',
                ],
                404,
            );
        }

        if ($request->filled('id_unit_khusus') && !Unit::where('id', $request->id_unit_khusus)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Unit khusus tidak ditemukan',
                ],
                404,
            );
        }

        if ($request->filled('id_parent') && !JabatanUnitUser::where('id', $request->id_parent)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Parent jabatan unit user tidak ditemukan',
                ],
                404,
            );
        }

        $data = DB::connection('master_sys')->transaction(function () use ($request) {
            $juu = JabatanUnitUser::create([
                'kode' => $request->kode,
                'id_user' => $request->id_user,
                'id_jabatan_unit' => $request->id_jabatan_unit,
                'id_jenis_juu' => $request->id_jenis_juu,
                'id_unit_khusus' => $request->id_unit_khusus,
                'tanggal_mulai' => $request->tanggal_mulai,
                'tanggal_selesai' => $request->tanggal_selesai,
                'id_parent' => $request->id_parent,
            ]);

            // Jadikan JUU aktif hanya jika pegawai belum memiliki JUU aktif.
            if ($juu->tanggal_selesai === null) {
                User::where('id', $juu->id_user)
                    ->whereNull('id_juu_aktif')
                    ->update([
                        'id_juu_aktif' => $juu->id,
                    ]);
            }

            return $juu;
        });

        $logService->auditModel('CREATE', $data, null, $data->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']));

        return response()->json(
            [
                'status' => true,
                'message' => 'Riwayat jabatan pegawai berhasil ditambahkan',
                'data' => $data->load(['user.profil_user', 'jabatan_unit.unit', 'unit_khusus']),
            ],
            201,
        );
    }

    public function update(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
            'kode' => 'nullable|string|max:100',
            'id_user' => 'required|integer',
            'id_jabatan_unit' => 'required|integer',
            'id_jenis_juu' => 'nullable|integer',
            'id_unit_khusus' => 'nullable|integer',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'id_parent' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors(),
                ],
                422,
            );
        }

        $juu = JabatanUnitUser::find($request->id);

        if (!$juu) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Riwayat jabatan tidak ditemukan',
                ],
                404,
            );
        }

        if (!User::where('id', $request->id_user)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Pegawai tidak ditemukan',
                ],
                404,
            );
        }

        if (!JabatanUnit::where('id', $request->id_jabatan_unit)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Mapping jabatan-unit tidak ditemukan',
                ],
                404,
            );
        }

        if ($request->filled('id_unit_khusus') && !Unit::where('id', $request->id_unit_khusus)->exists()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Unit khusus tidak ditemukan',
                ],
                404,
            );
        }

        if ($request->filled('id_parent') && ((int) $request->id_parent === (int) $juu->id || !JabatanUnitUser::where('id', $request->id_parent)->exists())) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Parent jabatan unit user tidak valid',
                ],
                422,
            );
        }

        $oldValues = $juu->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']);

        $juu->update([
            'kode' => $request->kode,
            'id_user' => $request->id_user,
            'id_jabatan_unit' => $request->id_jabatan_unit,
            'id_jenis_juu' => $request->id_jenis_juu,
            'id_unit_khusus' => $request->id_unit_khusus,
            'tanggal_mulai' => $request->tanggal_mulai,
            'tanggal_selesai' => $request->tanggal_selesai,
            'id_parent' => $request->id_parent,
        ]);

        $logService->auditModel('UPDATE', $juu, $oldValues, $juu->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']));

        return response()->json([
            'status' => true,
            'message' => 'Riwayat jabatan berhasil diperbarui',
            'data' => $juu->load(['user.profil_user', 'jabatan_unit.unit', 'unit_khusus']),
        ]);
    }
    public function destroy(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Validasi gagal',
                    'errors' => $validator->errors(),
                ],
                422,
            );
        }

        $juu = JabatanUnitUser::find($request->id);

        if (!$juu) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Riwayat jabatan tidak ditemukan',
                ],
                404,
            );
        }

        $usedAsActive = User::where('id_juu_aktif', $juu->id)->exists();
        $usedAsDefault = User::where('id_juu_default', $juu->id)->exists();
        $hasChildren = JabatanUnitUser::where('id_parent', $juu->id)->exists();

        if ($usedAsActive || $usedAsDefault || $hasChildren) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Riwayat jabatan masih digunakan dan tidak dapat dihapus.',
                ],
                422,
            );
        }

        $logService->auditModel('DELETE', $juu, $juu->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']), null);

        $juu->delete();

        return response()->json([
            'status' => true,
            'message' => 'Riwayat jabatan berhasil dihapus',
        ]);
    }
}
