<?php

namespace App\Http\Controllers\AdminHRD;

use App\Http\Controllers\Controller;
use App\Models\Master\JabatanUnit;
use App\Services\UserLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class JabatanUnitController extends Controller
{
    public function index(Request $request, UserLogService $logService)
    {
        $query = JabatanUnit::query()
            ->select(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent'])
            ->with(['jabatan:id,nama,nama_en', 'unit:id,nama']);

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->whereHas('jabatan', function ($j) use ($search) {
                    $j->where('nama', 'ILIKE', "%{$search}%")->orWhere('nama_en', 'ILIKE', "%{$search}%");
                })->orWhereHas('unit', function ($u) use ($search) {
                    $u->where('nama', 'ILIKE', "%{$search}%");
                });
            });
        }

        if ($request->filled('id_jabatan')) {
            $query->where('id_jabatan', $request->id_jabatan);
        }

        if ($request->filled('id_unit')) {
            $query->where('id_unit', $request->id_unit);
        }

        $logService->view('Melihat daftar Jabatan Unit pada modul Admin HRD');

        $data = $query->orderBy('id', 'desc')->paginate($request->input('per_page', 10));

        return response()->json([
            'status' => true,
            'message' => 'Data mapping jabatan-unit berhasil diambil',
            'data' => $data,
        ]);
    }

    public function show($id, UserLogService $logService)
    {
        $data = JabatanUnit::with(['jabatan:id,nama,nama_en', 'unit:id,nama'])->find($id);

        if (!$data) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Data mapping tidak ditemukan',
                ],
                404,
            );
        }

        $logService->view("Melihat detail jabatan ID {$data->id}");

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }
    public function store(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'id_jabatan' => 'required|integer|exists:master_sys.jabatan,id',
            'id_unit' => 'required|integer|exists:master_sys.unit,id',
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

        $exists = JabatanUnit::where('id_jabatan', $request->id_jabatan)->where('id_unit', $request->id_unit)->exists();

        if ($exists) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Mapping jabatan dan unit sudah tersedia',
                ],
                422,
            );
        }

        $data = JabatanUnit::create([
            'id_jabatan' => $request->id_jabatan,
            'id_unit' => $request->id_unit,
        ]);

        $logService->auditModel('CREATE', $data, null, $data->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']));

        return response()->json(
            [
                'status' => true,
                'message' => 'Mapping jabatan-unit berhasil ditambahkan',
                'data' => $data->load(['jabatan', 'unit']),
            ],
            201,
        );
    }
    public function update(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:master_sys.jabatan_unit,id',
            'id_jabatan' => 'required|integer|exists:master_sys.jabatan,id',
            'id_unit' => 'required|integer|exists:master_sys.unit,id',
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

        $data = JabatanUnit::find($request->id);

        $exists = JabatanUnit::where('id_jabatan', $request->id_jabatan)->where('id_unit', $request->id_unit)->where('id', '!=', $data->id)->exists();

        if ($exists) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Mapping jabatan dan unit sudah tersedia',
                ],
                422,
            );
        }

        // Cegah perubahan mapping yang sudah digunakan oleh pegawai.
        $used = DB::connection('master_sys')->table('jabatan_unit_user')->where('id_jabatan_unit', $data->id)->exists();

        if ($used) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Mapping sudah digunakan pegawai dan tidak dapat diubah.',
                ],
                422,
            );
        }

        // Simpan data sebelum perubahan
        $oldValues = $data->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']);

        $data->update([
            'id_jabatan' => $request->id_jabatan,
            'id_unit' => $request->id_unit,
        ]);

        $logService->auditModel('UPDATE', $data, $oldValues, $data->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']));

        return response()->json([
            'status' => true,
            'message' => 'Mapping jabatan-unit berhasil diperbarui',
            'data' => $data->load(['jabatan', 'unit']),
        ]);
    }
    public function destroy(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:master_sys.jabatan_unit,id',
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

        $data = JabatanUnit::find($request->id);

        $used = DB::connection('master_sys')->table('jabatan_unit_user')->where('id_jabatan_unit', $data->id)->exists();

        if ($used) {
            return response()->json(
                [
                    'status' => false,
                    'message' => 'Mapping sudah digunakan pegawai dan tidak dapat dihapus.',
                ],
                422,
            );
        }

        $logService->auditModel('DELETE', $data, $data->only(['id', 'kode', 'id_jabatan', 'id_unit', 'is_nama_jabatan_unit', 'is_single', 'id_parent']), null);

        $data->delete();

        return response()->json([
            'status' => true,
            'message' => 'Mapping jabatan-unit berhasil dihapus',
        ]);
    }
}
