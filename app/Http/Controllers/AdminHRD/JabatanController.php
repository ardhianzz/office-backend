<?php namespace App\Http\Controllers\AdminHRD;

use App\Http\Controllers\Controller;
use App\Models\Master\Jabatan;
use App\Models\Master\Divisi;
use App\Services\UserLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JabatanController extends Controller
{
    // GET: Daftar jabatan
    public function index(Request $request)
    {
        $jabatan = Jabatan::query()
            ->select(['id', 'nama', 'nama_en', 'level'])
            ->with(['level_karyawan:id,kode,nama,level'])
            ->withCount('jabatan_unit')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->search;

                $query->where(function ($q) use ($search) {
                    $q->where('nama', 'ILIKE', "%{$search}%")->orWhere('nama_en', 'ILIKE', "%{$search}%");
                });
            })
            ->orderBy('nama')
            ->paginate($request->input('per_page', 10));

        return response()->json([
            'success' => true,
            'message' => 'Data jabatan berhasil diambil.',
            'data' => $jabatan,
        ]);
    }

    // POST: Detail jabatan
    public function show(Request $request)
    {
        $validated = $request->validate([
            'id' => 'required|integer',
        ]);

        $jabatan = Jabatan::query()
            ->with(['divisi:id,kode,nama,nama_en', 'jabatan_unit.unit:id,nama'])
            ->withCount('jabatan_unit')
            ->find($validated['id']);

        if (!$jabatan) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data jabatan tidak ditemukan.',
                ],
                404,
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail jabatan berhasil diambil.',
            'data' => $jabatan,
        ]);
    }

    // POST: Tambah jabatan
    public function store(Request $request, UserLogService $logService)
    {
        $validated = $request->validate([
            'id_divisi' => 'required|integer',
            'nama' => 'required|string|max:150',
            'nama_en' => 'nullable|string|max:150',
        ]);

        // Periksa divisi
        $divisi = Divisi::query()->where('id', $validated['id_divisi'])->where('is_active', true)->first();

        if (!$divisi) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Divisi tidak ditemukan atau sudah tidak aktif.',
                ],
                404,
            );
        }

        // Simpan jabatan
        $jabatan = DB::connection('master_sys')->transaction(function () use ($validated) {
            return Jabatan::create([
                'id_divisi' => $validated['id_divisi'],
                'nama' => $validated['nama'],
                'nama_en' => $validated['nama_en'] ?? null,
            ]);
        });

        // Audit log
        $logService->auditModel('CREATE', $jabatan, null, $jabatan->only(['id_divisi', 'nama', 'nama_en']));

        return response()->json(
            [
                'success' => true,
                'message' => 'Jabatan berhasil ditambahkan.',
                'data' => $jabatan->load('divisi:id,kode,nama,nama_en'),
            ],
            201,
        );
    }

    // POST: Ubah jabatan
    public function update(Request $request, UserLogService $logService)
    {
        $validated = $request->validate([
            'id' => 'required|integer',
            'id_divisi' => 'sometimes|required|integer',
            'nama' => 'sometimes|required|string|max:150',
            'nama_en' => 'sometimes|nullable|string|max:150',
        ]);

        $jabatan = Jabatan::find($validated['id']);

        if (!$jabatan) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data jabatan tidak ditemukan.',
                ],
                404,
            );
        }

        // Periksa divisi jika diubah
        if (array_key_exists('id_divisi', $validated)) {
            $divisi = Divisi::query()->where('id', $validated['id_divisi'])->where('is_active', true)->first();

            if (!$divisi) {
                return response()->json(
                    [
                        'success' => false,
                        'message' => 'Divisi tidak ditemukan atau sudah tidak aktif.',
                    ],
                    404,
                );
            }
        }

        // Data lama
        $oldValues = $jabatan->only(['id_divisi', 'nama', 'nama_en']);

        // Update data
        $jabatan->update(collect($validated)->except('id')->toArray());

        // Audit log
        $logService->auditModel('UPDATE', $jabatan, $oldValues, $jabatan->only(['id_divisi', 'nama', 'nama_en']));

        return response()->json([
            'success' => true,
            'message' => 'Data jabatan berhasil diperbarui.',
            'data' => $jabatan->load('divisi:id,kode,nama,nama_en'),
        ]);
    }

    // POST: Hapus jabatan
    public function destroy(Request $request, UserLogService $logService)
    {
        $validated = $request->validate([
            'id' => 'required|integer',
        ]);

        $jabatan = Jabatan::find($validated['id']);

        if (!$jabatan) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Data jabatan tidak ditemukan.',
                ],
                404,
            );
        }

        // Cegah penghapusan jika masih digunakan
        if ($jabatan->jabatan_unit()->exists()) {
            return response()->json(
                [
                    'success' => false,
                    'message' => 'Jabatan tidak dapat dihapus karena masih digunakan oleh pegawai.',
                ],
                422,
            );
        }

        $oldValues = $jabatan->only(['id_divisi', 'nama', 'nama_en']);

        // Audit log
        $logService->auditModel('DELETE', $jabatan, $oldValues, null);

        // Soft delete: mengisi deleted_at
        $jabatan->delete();

        return response()->json([
            'success' => true,
            'message' => 'Jabatan berhasil dihapus.',
        ]);
    }
}
