<?php

namespace App\Http\Controllers\Surat;

use App\Http\Controllers\Controller;
use App\Models\ESurat\AksiSurat;
use App\Models\ESurat\Surat;
use App\Models\ESurat\DetailSurat;
use App\Models\ESurat\PemberkasanSurat;
use App\Models\ESurat\PemeriksaSurat;
use App\Models\ESurat\PenerimaSurat;
use App\Models\ESurat\PenomoranSurat;
use App\Models\ESurat\QRCodeSurat;
use App\Models\ESurat\TembusanSurat;
use App\Models\ESurat\ReferensiSurat;
use App\Models\ESurat\RiwayatSurat;
use App\Models\ESurat\SuratMasuk;
use App\Models\Master\JabatanUnitUser;
use App\Services\UserLogService;
use DomainException;
use Endroid\QrCode\QrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;
use Illuminate\Support\Str;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use App\Helpers\Helper;


class SuratController extends Controller
{

    protected array $juu = [];
    use Helper;


    public function daftarDokumenKeluarMonitor(Request $request, UserLogService $logService)
    {
        $user = auth()->user();

        if (!$user || !$user->id_juu_aktif) {
            return response()->json([
                'success' => false,
                'message' => 'JUU aktif pengguna tidak ditemukan.',
            ], 400);
        }

        // Ambil seluruh JUU milik user yang sedang login
        $idJuu = JabatanUnitUser::withTrashed()
            ->where('id_user', $user->id)
            ->pluck('id')
            ->toArray();

        // Ambil surat yang dibuat atau diperiksa oleh JUU milik user
        $daftarSurat = Surat::where(function ($query) use ($idJuu) {
            $query->whereIn('created_by', $idJuu)
                ->orWhereHas('pemeriksa_surat', function ($query2) use ($idJuu) {
                    $query2->whereIn('id_juu_pemeriksa', $idJuu);
                });
        })
            ->whereIn('status', [PROSES])
            ->whereIn('id_jenis_surat', JENIS_SURAT_PERSETUJUAN)
            ->where('is_send', true)
            ->whereNotNull(['id_sifat_surat', 'id_jenis_surat'])
            ->whereHas('detail_surat')
            ->whereHas('penerima_surat')
            ->orderByDesc('updated_at')
            ->with([
                'sifat_surat',
                'jenis_surat',
                'detail_surat',
                'created_by_juu',
                'posisi_surat.jabatan_unit',
                'posisi_surat.jabatan_unit.jabatan',
                'posisi_surat.jabatan_unit.unit',
                'penerima_surat',
                'penerima_surat.juu_penerima',
                'penerima_surat.juu_penerima.jabatan_unit',
                'penerima_surat.juu_penerima.jabatan_unit.jabatan',
                'penerima_surat.juu_penerima.jabatan_unit.unit',
                'pemeriksa_surat',
                'pemeriksa_surat.juu_pemeriksa',
                'pemeriksa_surat.juu_pemeriksa.jabatan_unit',
                'pemeriksa_surat.juu_pemeriksa.jabatan_unit.jabatan',
                'pemeriksa_surat.juu_pemeriksa.jabatan_unit.unit',
                'riwayat_surat',
            ])
            ->get([
                'id',
                'id_jenis_surat',
                'id_sifat_surat',
                'posisi',
                'is_opened_by_posisi',
                'created_by',
                'created_at',
                'updated_at',
            ]);

        $dataSurat = [];

        foreach ($daftarSurat as $surat) {

            // Menentukan penerima
            if ($surat->detail_surat->tampilan_penerima) {
                $penerima = $surat->detail_surat->tampilan_penerima;
            } else {
                $daftarPenerima = [];

                foreach ($surat->penerima_surat as $penerimaSurat) {
                    $daftarPenerima[] = $this->convertNamaPejabat(
                        $penerimaSurat->juu_penerima
                    );
                }

                $penerima = implode('; ', $daftarPenerima);
            }

            // Menentukan apakah surat dapat ditarik
            $tarik = false;

            $isPembuat = in_array(
                (int) $surat->created_by,
                array_map('intval', $idJuu),
                true
            );

            $pemeriksaPertama = $surat->pemeriksa_surat->first();

            if (
                $isPembuat &&
                $pemeriksaPertama &&
                (int) $surat->posisi === (int) $pemeriksaPertama->id_juu_pemeriksa &&
                !$surat->is_opened_by_posisi &&
                $surat->riwayat_surat
                ->where('status', STATUS_PERSETUJUAN_DIKEMBALIKAN)
                ->isEmpty()
            ) {
                $tarik = true;
            }

            $dataSurat[] = (object) [
                'id' => $surat->id,
                'id_jenis_surat' => (string) $surat->id_jenis_surat,
                'kode_jenis_surat' => $surat->jenis_surat->kode,
                'nama_jenis_surat' => $surat->jenis_surat->nama,
                'nama_sifat_surat' => $surat->sifat_surat->nama,
                'posisi' => $surat->posisi == 0
                    ? $this->convertNamaPejabat($surat->created_by_juu)
                    : $this->convertNamaPejabat($surat->posisi_surat),
                'perihal' => $surat->detail_surat->perihal ?? '',
                'penerima' => $penerima,
                'tanggal' => $this->convertToIndonesiaTime(
                    strtotime($surat->created_at)
                ),
                'tanggal_update' => $this->convertToIndonesiaTime(
                    strtotime($surat->updated_at)
                ),
                'tanggal_diubah' => date(
                    'Y-m-d H:i:s',
                    strtotime($surat->updated_at)
                ),
                'tarik' => $tarik,
            ];
        }

        $logService->view('Melihat monitor dokumen surat keluar');

        return response()->json([
            'success' => true,
            'message' => 'Pengambilan data surat butuh proses berhasil',
            'data' => $dataSurat,
        ], 200);
    }

    public function daftarDokumenKeluarPerluProses(Request $request, UserLogService $logService)
    {
        try {
            // Ambil ID user dari JUU yang sedang aktif
            $userId = auth()->id();

            if (!$userId) {
                $logService->view('Melihat daftar surat keluar yang perlu diproses. User belum terautentikasi');
                return response()->json([
                    'success' => false,
                    'message' => 'User belum terautentikasi.',
                ], 401);
            }

            // Ambil seluruh JUU milik user, termasuk yang sudah dihapus
            $idJuuUser = JabatanUnitUser::where('id_user', $userId)
                ->pluck('id')
                ->toArray();

            // Jika user tidak memiliki JUU
            if (empty($idJuuUser)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pengambilan data surat butuh proses berhasil. ID Juu kosong',
                    'data' => [],
                ], 200);
            }

            // Ambil surat yang sedang menunggu proses/persetujuan user
            $daftarSurat = Surat::whereIn('posisi', $idJuuUser)
                ->where('status', PROSES)
                ->whereIn('id_jenis_surat', JENIS_SURAT_PERSETUJUAN)
                ->whereNotNull('id_sifat_surat')
                ->whereNotNull('id_jenis_surat')
                ->whereHas('detail_surat')
                ->whereHas('penerima_surat')
                ->with([
                    'sifat_surat',
                    'jenis_surat',
                    'detail_surat',
                    'penerima_surat',
                    'penerima_surat.juu_penerima',
                    'penerima_surat.juu_penerima.jabatan_unit',
                    'penerima_surat.juu_penerima.jabatan_unit.jabatan',
                    'penerima_surat.juu_penerima.jabatan_unit.unit',
                ])
                ->orderBy('updated_at', 'desc')
                ->get([
                    'id',
                    'id_jenis_surat',
                    'id_sifat_surat',
                    'is_opened_by_posisi',
                    'created_at',
                    'updated_at',
                ]);

            // Jika tidak ada surat yang perlu diproses
            if ($daftarSurat->isEmpty()) {
                $logService->view('Melihat daftar surat keluar yang perlu diproses');
                return response()->json([
                    'success' => true,
                    'message' => 'Pengambilan data surat butuh proses berhasil. Daftar Surat Kosong',
                    'data' => [],
                ], 200);
            }

            $dataSurat = [];

            foreach ($daftarSurat as $surat) {

                // Ambil nama penerima
                $penerima = $surat->detail_surat->tampilan_penerima ?? '';

                if (empty($penerima)) {
                    $daftarPenerima = [];

                    foreach ($surat->penerima_surat as $penerimaSurat) {
                        if ($penerimaSurat->juu_penerima) {
                            $daftarPenerima[] = $this->convertNamaPejabat(
                                $penerimaSurat->juu_penerima
                            );
                        }
                    }

                    $penerima = implode('; ', $daftarPenerima);
                }

                $dataSurat[] = (object) [
                    'id' => $surat->id,
                    'id_jenis_surat' => (string) $surat->id_jenis_surat,
                    'kode_jenis_surat' => $surat->jenis_surat->kode ?? '',
                    'nama_jenis_surat' => $surat->jenis_surat->nama ?? '',
                    'nama_sifat_surat' => $surat->sifat_surat->nama ?? '',
                    'perihal' => $surat->detail_surat->perihal ?? '',
                    'penerima' => $penerima,
                    'tanggal' => $this->convertToIndonesiaTime(
                        strtotime($surat->created_at)
                    ),
                    'tanggal_update' => $this->convertToIndonesiaTime(
                        strtotime($surat->updated_at)
                    ),
                    'tanggal_diubah' => date(
                        'Y-m-d H:i:s',
                        strtotime($surat->updated_at)
                    ),
                    'opened' => (bool) $surat->is_opened_by_posisi,
                ];
            }

            $logService->view('Melihat daftar surat keluar yang perlu diproses');

            return response()->json([
                'success' => true,
                'message' => 'Pengambilan data surat butuh proses berhasil',
                'data' => $dataSurat,
            ], 200);
        } catch (\Throwable $e) {

            Log::error('Gagal mengambil daftar surat perlu proses', [
                'user_id' => $this->juu['asli']->id_user ?? null,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil data surat yang perlu diproses.',
            ], 500);
        }
    }


    public function daftarDokumenKeluarDraf(
        Request $request,
        UserLogService $logService
    ) {
        try {
            $userId = auth()->id();

            if (!$userId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User belum terautentikasi.',
                ], 401);
            }

            // Ambil seluruh JUU milik user login
            $idJuuUser = JabatanUnitUser::where('id_user', $userId)
                ->pluck('id')
                ->toArray();

            // Jika user belum memiliki JUU, kembalikan data kosong
            if (empty($idJuuUser)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pengambilan data surat draf berhasil',
                    'data' => [],
                ], 200);
            }

            // Ambil surat draft berdasarkan seluruh JUU user
            $daftarSurat = Surat::whereIn('created_by', $idJuuUser)
                ->whereIn('posisi', array_merge([0], $idJuuUser))
                ->whereIn('id_jenis_surat', JENIS_SURAT_PERSETUJUAN)
                ->where('status', DRAFT)
                ->whereNotNull('id_sifat_surat')
                ->whereNotNull('id_jenis_surat')
                ->whereHas('detail_surat')
                ->with([
                    'sifat_surat',
                    'jenis_surat',
                    'detail_surat',
                    'penerima_surat',
                    'penerima_surat.juu_penerima',
                    'penerima_surat.juu_penerima.jabatan_unit',
                    'penerima_surat.juu_penerima.jabatan_unit.jabatan',
                    'penerima_surat.juu_penerima.jabatan_unit.unit',
                ])
                ->orderBy('updated_at', 'desc')
                ->get([
                    'id',
                    'id_jenis_surat',
                    'id_sifat_surat',
                    'created_by',
                    'posisi',
                    'created_at',
                    'updated_at',
                ]);

            if ($daftarSurat->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Pengambilan data surat draf berhasil',
                    'data' => [],
                ], 200);
            }

            $dataSurat = [];

            // Jika tidak ada data, foreach dilewati
            foreach ($daftarSurat as $surat) {

                // Ambil nama penerima
                $penerima = $surat->detail_surat->tampilan_penerima ?? '';

                if (empty($penerima)) {
                    $daftarPenerima = [];

                    foreach ($surat->penerima_surat as $penerimaSurat) {
                        if ($penerimaSurat->juu_penerima) {
                            $daftarPenerima[] = $this->convertNamaPejabat(
                                $penerimaSurat->juu_penerima
                            );
                        }
                    }

                    $penerima = implode('; ', $daftarPenerima);
                }

                $dataSurat[] = (object) [
                    'id' => $surat->id,
                    'id_jenis_surat' => (string) $surat->id_jenis_surat,
                    'kode_jenis_surat' => $surat->jenis_surat->kode ?? '',
                    'nama_jenis_surat' => $surat->jenis_surat->nama ?? '',
                    'nama_sifat_surat' => $surat->sifat_surat->nama ?? '',
                    'perihal' => $surat->detail_surat->perihal ?? '',
                    'penerima' => $penerima,
                    'tanggal' => $this->convertToIndonesiaTime(
                        strtotime($surat->created_at)
                    ),
                    'tanggal_update' => $this->convertToIndonesiaTime(
                        strtotime($surat->updated_at)
                    ),
                    'tanggal_diubah' => date(
                        'Y-m-d H:i:s',
                        strtotime($surat->updated_at)
                    ),
                ];
            }

            // Catat aktivitas melihat daftar
            $logService->view('Melihat daftar draft surat keluar');

            // Tetap success meskipun data kosong
            return response()->json([
                'success' => true,
                'message' => 'Pengambilan data surat draf berhasil',
                'data' => $dataSurat,
            ], 200);
        } catch (\Throwable $e) {

            Log::error('Gagal mengambil daftar surat draft', [
                'user_id' => auth()->id(),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil data surat draft.',
            ], 500);
        }
    }


    public function periksa(Request $request)
    {
        // =========================================================
        // 1. VALIDASI AWAL
        // =========================================================

        $keterangan = trim($request->input('keterangan', ''));

        if ($keterangan === '') {
            return $this->failure('Anda wajib mengisi keterangan persetujuan');
        }

        $idSurat = $request->input('id');

        if (empty($idSurat)) {
            return $this->failure('ID surat tidak valid');
        }

        $statusPersetujuan = $request->input('status_persetujuan');

        $statusPersetujuanValid = [
            STATUS_PERSETUJUAN_DISETUJUI,
            STATUS_PERSETUJUAN_DIKEMBALIKAN,
            // Status selain disetujui dan dikembalikan dianggap dibatalkan
        ];

        $isBackdate = $request->boolean('backdate');

        $tanggalBackdate = null;

        if ($isBackdate) {
            if (empty($request->input('tanggal_backdate'))) {
                return $this->failure(
                    'Anda wajib mengisi tanggal backdate jika ingin membuat surat backdate'
                );
            }

            $timestamp = strtotime($request->input('tanggal_backdate'));

            if ($timestamp === false) {
                return $this->failure('Format tanggal backdate tidak valid');
            }

            $tanggalBackdate = date('Y-m-d', $timestamp);
        }

        // Normalisasi data penerima dan relasi surat
        $daftarPenerima = $request->input('id_penerima', []);
        $daftarTembusan = $request->input('id_tembusan', []);
        $daftarReferensi = $request->input('id_referensi_surat', []);

        if (
            !is_array($daftarPenerima) ||
            !is_array($daftarTembusan) ||
            !is_array($daftarReferensi)
        ) {
            return $this->failure('Format data penerima, tembusan, atau referensi tidak valid');
        }

        if (count($daftarPenerima) === 0) {
            return $this->failure('Anda wajib memilih minimal satu penerima');
        }

        foreach ($daftarPenerima as $item) {
            if (!is_array($item) || empty($item['id'])) {
                return $this->failure('Data penerima tidak valid');
            }
        }

        foreach ($daftarTembusan as $item) {
            if (!is_array($item) || empty($item['id'])) {
                return $this->failure('Data tembusan tidak valid');
            }
        }

        foreach ($daftarReferensi as $item) {
            if (!is_array($item) || empty($item['id'])) {
                return $this->failure('Data referensi surat tidak valid');
            }
        }

        // =========================================================
        // 2. AMBIL SELURUH JUU MILIK USER
        // =========================================================

        $userId = auth()->id();

        $idJuuUser = JabatanUnitUser::where('id_user', $userId)
            ->pluck('id')
            ->toArray();

        // Pastikan JUU yang dipilih memang milik user login
        $idJku = (int) $request->id_jku;

        if (!in_array($idJku, $idJuuUser)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak untuk melakukan pemeriksaan menggunakan jabatan tersebut.'
            ], 403);
        }

        // =========================================================
        // 3. TENTUKAN JUU YANG DIGUNAKAN UNTUK MEMERIKSA
        // =========================================================

        $idJuuPilihan = $request->input('id_jku');

        if (!empty($idJuuPilihan)) {
            if (!in_array((int) $idJuuPilihan, array_map('intval', $idJuuUser))) {
                return $this->failure('Jabatan yang dipilih bukan milik Anda');
            }

            $idJuuPilihan = (int) $idJuuPilihan;
        }

        // =========================================================
        // 4. SIAPKAN DATA SURAT
        // =========================================================

        $ubahSurat = [
            'id_sifat_surat' => $request->input('id_sifat_surat'),
            'is_notified' => $request->boolean('return_receipt'),
            'is_backdate' => $isBackdate,
            'tanggal_backdate' => $tanggalBackdate,
            'id_bahasa' => $request->input('id_bahasa'),
        ];

        $ubahDetailSurat = [
            'tempat' => trim($request->input('tempat', '')),
            'lampiran' => trim($request->input('lampiran', '')),
            'perihal' => trim($request->input('perihal', '')),
            'isi' => trim($request->input('isi', '')),
            'tampilan_penerima' => trim($request->input('tampilan_penerima', '')) ?: null,
            'tampilan_tembusan' => trim($request->input('tampilan_tembusan', '')) ?: null,
            'id_jenis_pemberkasan' => $request->input('id_jenis_pemberkasan'),
        ];

        // =========================================================
        // 5. PROSES PERSETUJUAN
        // =========================================================

        try {
            $hasil = DB::connection('esurat_trs')->transaction(function () use (
                $idSurat,
                $idJuuUser,
                $idJuuPilihan,
                $statusPersetujuan,
                $ubahSurat,
                $ubahDetailSurat,
                $daftarPenerima,
                $daftarTembusan,
                $daftarReferensi,
                $keterangan
            ) {
                // -------------------------------------------------
                // Ambil surat dengan lock
                // -------------------------------------------------

                $surat = Surat::with([
                    'detail_surat',
                    'pemeriksa_surat',
                ])
                    ->lockForUpdate()
                    ->find($idSurat);

                if (is_null($surat)) {
                    throw new \DomainException('Data surat tidak ditemukan');
                }

                if ($surat->status == TERBIT) {
                    throw new \DomainException('Surat telah diterbitkan');
                }

                if ($surat->status == BATAL) {
                    throw new \DomainException('Surat telah dibatalkan');
                }

                if (is_null($surat->detail_surat)) {
                    throw new \DomainException('Detail surat tidak ditemukan');
                }

                // -------------------------------------------------
                // Validasi pemeriksa
                // -------------------------------------------------

                $daftarPemeriksa = $surat->pemeriksa_surat
                    ->pluck('id_juu_pemeriksa')
                    ->values()
                    ->toArray();

                if (empty($daftarPemeriksa)) {
                    throw new \DomainException('Data pemeriksa surat tidak ditemukan');
                }

                // Cari JUU milik user yang terdaftar sebagai pemeriksa
                $kandidatPemeriksa = array_values(
                    array_intersect(
                        array_map('intval', $daftarPemeriksa),
                        array_map('intval', $idJuuUser)
                    )
                );

                if (empty($kandidatPemeriksa)) {
                    throw new \DomainException('Anda bukan pemeriksa surat');
                }

                // Jika user memiliki lebih dari satu jabatan pemeriksa,
                // gunakan jabatan yang dipilih melalui request.
                if ($idJuuPilihan !== null) {
                    if (!in_array($idJuuPilihan, $kandidatPemeriksa)) {
                        throw new \DomainException('Anda bukan pemeriksa surat dengan jabatan tersebut');
                    }

                    $idJuuPemeriksa = $idJuuPilihan;
                } else {
                    if (count($kandidatPemeriksa) > 1) {
                        throw new \DomainException(
                            'Silakan pilih jabatan yang digunakan untuk memeriksa surat'
                        );
                    }

                    $idJuuPemeriksa = $kandidatPemeriksa[0];
                }

                $juuPemeriksa = $surat->pemeriksa_surat
                    ->firstWhere('id_juu_pemeriksa', $idJuuPemeriksa);

                if (is_null($juuPemeriksa)) {
                    throw new \DomainException('Anda bukan pemeriksa surat');
                }

                // -------------------------------------------------
                // Tentukan aksi dan perubahan status
                // -------------------------------------------------

                $nomorSuratBackdate = null;

                if ($statusPersetujuan == STATUS_PERSETUJUAN_DISETUJUI) {

                    $indeksPemeriksa = array_search(
                        $idJuuPemeriksa,
                        $daftarPemeriksa
                    );

                    if ($indeksPemeriksa === false) {
                        throw new \DomainException('Data urutan pemeriksa tidak valid');
                    }

                    $indeksTerakhir = count($daftarPemeriksa) - 1;

                    if ($indeksPemeriksa == $indeksTerakhir) {

                        // Pemeriksa terakhir menerbitkan surat
                        $ubahSurat += [
                            'status' => TERBIT,
                            'waktu_terbit' => now(),
                        ];

                        $idAksiSurat = AKSI_SURAT_TERBIT;

                        // -----------------------------------------
                        // Reservasi nomor surat backdate
                        // -----------------------------------------

                        if ($ubahSurat['is_backdate']) {

                            $juuPenerbit = JabatanUnitUser::find(
                                $surat->id_juu_penerbit
                            );

                            if (is_null($juuPenerbit)) {
                                throw new \DomainException(
                                    'Data jabatan penerbit surat tidak ditemukan'
                                );
                            }

                            $nomorSuratBackdate = PenomoranSurat::where(
                                'id_jenis_surat',
                                $surat->id_jenis_surat
                            )
                                ->where(
                                    'id_jabatan_unit',
                                    $juuPenerbit->id_jabatan_unit
                                )
                                ->where(
                                    'status',
                                    STATUS_PENOMORAN_KOSONG
                                )
                                ->whereDate(
                                    'waktu',
                                    $ubahSurat['tanggal_backdate']
                                )
                                ->lockForUpdate()
                                ->first();

                            if (is_null($nomorSuratBackdate)) {
                                throw new \DomainException(
                                    'Nomor surat backdate pada tanggal ' .
                                        $this->convertToIndonesiaDate(
                                            strtotime($ubahSurat['tanggal_backdate'])
                                        ) .
                                        ' telah habis.'
                                );
                            }

                            $nomorSuratBackdate->update([
                                'status' => STATUS_PENOMORAN_DIPESAN,
                            ]);
                        }
                    } else {

                        // Pemeriksa belum menjadi pemeriksa terakhir
                        $idJuuPemeriksaSelanjutnya = $daftarPemeriksa[$indeksPemeriksa + 1];

                        $ubahSurat += [
                            'posisi' => $idJuuPemeriksaSelanjutnya,
                            'is_opened_by_posisi' => false,
                        ];

                        $idAksiSurat = AKSI_SURAT_SETUJU;
                    }
                } elseif ($statusPersetujuan == STATUS_PERSETUJUAN_DIKEMBALIKAN) {

                    // Surat dikembalikan ke pembuat
                    $ubahSurat += [
                        'status' => DRAFT,
                        'posisi' => 0,
                        'is_opened_by_posisi' => false,
                    ];

                    $idAksiSurat = AKSI_SURAT_KEMBALI;
                } else {

                    // Surat dibatalkan
                    $ubahSurat += [
                        'status' => BATAL,
                    ];

                    $idAksiSurat = AKSI_SURAT_BATAL;
                }

                // -------------------------------------------------
                // Update surat dan detail surat
                // -------------------------------------------------

                $surat->update(
                    $this->updatedBy($ubahSurat)
                );

                $surat->detail_surat->update(
                    $this->updatedBy($ubahDetailSurat)
                );

                $surat = $surat->fresh();

                // -------------------------------------------------
                // Hubungkan nomor backdate dengan surat
                // -------------------------------------------------

                if (
                    $surat->status == TERBIT &&
                    $surat->is_backdate &&
                    $nomorSuratBackdate
                ) {
                    $nomorSuratBackdate->update(
                        $this->updatedBy([
                            'id_surat' => $surat->id,
                        ])
                    );
                }

                // -------------------------------------------------
                // Hapus data penerima, tembusan, dan referensi lama
                // -------------------------------------------------

                $surat->penerima_surat()->delete();
                $surat->tembusan_surat()->delete();
                $surat->referensi_surat()->delete();

                // -------------------------------------------------
                // Simpan penerima baru
                // -------------------------------------------------

                foreach ($daftarPenerima as $penerima) {
                    PenerimaSurat::create(
                        $this->createdBy([
                            'id_surat' => $surat->id,
                            'id_juu_penerima' => $penerima['id'],
                        ])
                    );
                }

                // -------------------------------------------------
                // Simpan tembusan baru
                // -------------------------------------------------

                foreach ($daftarTembusan as $tembusan) {
                    TembusanSurat::create(
                        $this->createdBy([
                            'id_surat' => $surat->id,
                            'id_juu_tembusan' => $tembusan['id'],
                        ])
                    );
                }

                // -------------------------------------------------
                // Simpan referensi surat baru
                // -------------------------------------------------

                foreach ($daftarReferensi as $referensi) {
                    ReferensiSurat::create(
                        $this->createdBy([
                            'id_surat' => $surat->id,
                            'id_surat_referensi' => $referensi['id'],
                        ])
                    );
                }

                $surat = $surat->fresh();

                // -------------------------------------------------
                // Ambil informasi aksi surat
                // -------------------------------------------------

                $aksiSurat = AksiSurat::find($idAksiSurat);

                if (is_null($aksiSurat)) {
                    throw new \DomainException('Data aksi surat tidak ditemukan');
                }

                // -------------------------------------------------
                // Ambil informasi jabatan pemeriksa
                // -------------------------------------------------

                $jabatan = JabatanUnitUser::with([
                    'jabatan_unit.jabatan',
                    'jabatan_unit.unit',
                    'unit_khusus',
                ])->find($idJuuPemeriksa);

                if (is_null($jabatan)) {
                    throw new \DomainException('Data jabatan pemeriksa tidak ditemukan');
                }

                $surat->load([
                    'updated_by_juu.user.profil_user',
                ]);

                $namaUser = data_get(
                    $surat,
                    'updated_by_juu.user.profil_user.nama',
                    ''
                );

                // -------------------------------------------------
                // Simpan riwayat surat
                // -------------------------------------------------

                RiwayatSurat::create(
                    $this->createdBy([
                        'id_surat' => $surat->id,
                        'id_juu' => $surat->updated_by,
                        'status' => $statusPersetujuan,
                        'id_aksi_surat' => $aksiSurat->id,
                        'detail_aksi' => $namaUser .
                            ' (' . $this->convertNamaPejabat($jabatan) . ')' .
                            $aksiSurat->pesan,
                        'keterangan' => $keterangan ?: null,
                    ])
                );

                // -------------------------------------------------
                // PROSES PENERBITAN SURAT
                // -------------------------------------------------

                if ($surat->status == TERBIT) {

                    // Penomoran surat
                    if ($surat->is_backdate) {
                        $this->backdate($surat);
                    } else {
                        $this->penomoran($surat);
                    }

                    $surat = $surat->fresh();

                    // Penomoran surat rahasia
                    if (in_array($surat->id_sifat_surat, SIFAT_SURAT_RAHASIA)) {
                        $this->ubahPenomoranSuratRahasia($surat);
                    }

                    // Penomoran berdasarkan jenis pemberkasan
                    $this->ubahPenomoranSesuaiJenisPemberkasan($surat);

                    $surat = $surat->fresh();

                    // Generate QR Code
                    $this->generateQRCode($surat);

                    $surat = $surat->fresh();

                    // Generate PDF pemberkasan
                    $this->generatePemberkasan($surat);

                    $surat = $surat->fresh();

                    // ---------------------------------------------
                    // Buat surat masuk untuk penerima
                    // ---------------------------------------------

                    foreach ($surat->penerima_surat as $penerimaSurat) {
                        SuratMasuk::create(
                            $this->createdBy([
                                'id_surat' => $surat->id,
                                'id_juu_penerima' => $penerimaSurat->id_juu_penerima,
                                'id_jenis_surat_masuk' => JENIS_SURAT_MASUK_SURAT,
                            ])
                        );
                    }

                    // ---------------------------------------------
                    // Buat surat masuk untuk tembusan
                    // ---------------------------------------------

                    foreach ($surat->tembusan_surat as $tembusanSurat) {
                        SuratMasuk::create(
                            $this->createdBy([
                                'id_surat' => $surat->id,
                                'id_juu_penerima' => $tembusanSurat->id_juu_tembusan,
                                'id_jenis_surat_masuk' => JENIS_SURAT_MASUK_TEMBUSAN_SURAT,
                            ])
                        );
                    }
                }

                return [
                    'surat' => $surat,
                    'aksi_surat' => $aksiSurat,
                ];
            });

            return $this->success(
                $hasil['aksi_surat']->awalan . 'surat Keluar berhasil',
                $hasil['aksi_surat']->kode
            );
        } catch (\DomainException $e) {
            return $this->failure($e->getMessage());
        }
    }


    public function kirim(Request $request, UserLogService $logService)
    {
        // =========================================================
        // 1. VALIDASI REQUEST
        // =========================================================

        $validator = Validator::make($request->all(), [
            'id' => ['nullable', 'integer'],

            'id_jku_penerbit.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_sifat_surat' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.sifat_surat', 'id'),
            ],

            'id_bahasa' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.bahasa', 'id'),
            ],

            'return_receipt' => ['required', 'in:1,0,true,false'],
            'backdate' => ['required', 'in:1,0,true,false'],
            'tanggal_backdate' => ['nullable', 'date'],

            'tempat' => ['required', 'string'],
            'lampiran' => ['nullable', 'string'],
            'perihal' => ['required', 'string'],
            'isi' => ['required', 'string'],

            'tampilan_dari' => ['nullable', 'string'],
            'tampilan_penerima' => ['nullable', 'string'],
            'tampilan_tembusan' => ['nullable', 'string'],

            'id_jenis_pemberkasan' => ['nullable', 'integer'],
            'counter_sign' => ['required', 'integer', 'min:1'],

            'id_pemeriksa' => ['nullable', 'array'],
            'id_pemeriksa.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_penerima' => ['required', 'array', 'min:1'],
            'id_penerima.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_tembusan' => ['nullable', 'array'],
            'id_tembusan.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_referensi_surat' => ['nullable', 'array'],
            'id_referensi_surat.*.id' => [
                'required',
                'integer',
                Rule::exists('esurat_trs.surat', 'id'),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        // =========================================================
        // 2. VALIDASI BACKDATE
        // =========================================================

        $isBackdate = $request->boolean('backdate');

        if ($isBackdate && empty($validated['tanggal_backdate'])) {
            return response()->json([
                'success' => false,
                'message' => 'Anda wajib mengisi tanggal backdate jika ingin membuat surat backdate.',
            ], 422);
        }

        // =========================================================
        // 3. USER LOGIN DAN JUU AKTIF
        // =========================================================

        $user = auth()->user();

        if (!$user || !$user->id_juu_aktif) {
            return response()->json([
                'success' => false,
                'message' => 'Jabatan Unit User aktif tidak ditemukan.',
            ], 403);
        }

        $idJuuLogin = (int) $user->id_juu_aktif;
        $idJuuPenerbit = (int) $validated['id_jku_penerbit']['id'];

        $juuLogin = JabatanUnitUser::query()
            ->where('id', $idJuuLogin)
            ->where('id_user', $user->id)
            ->exists();

        if (!$juuLogin) {
            return response()->json([
                'success' => false,
                'message' => 'Jabatan Unit User tidak valid.',
            ], 403);
        }

        // =========================================================
        // 4. DAFTAR PEMERIKSA, PENERIMA, TEMBUSAN, REFERENSI
        // =========================================================

        $daftarPemeriksa = $validated['id_pemeriksa'] ?? [];
        $daftarPenerima = $validated['id_penerima'];
        $daftarTembusan = $validated['id_tembusan'] ?? [];
        $daftarReferensi = $validated['id_referensi_surat'] ?? [];

        $jumlahPemeriksa = count($daftarPemeriksa);
        $jumlahTtd = (int) $validated['counter_sign'];

        // Cegah ID pemeriksa yang sama dimasukkan berulang kali.
        $idPemeriksa = array_column($daftarPemeriksa, 'id');

        if (count($idPemeriksa) !== count(array_unique($idPemeriksa))) {
            return response()->json([
                'success' => false,
                'message' => 'Terdapat pemeriksa yang dipilih lebih dari satu kali.',
            ], 422);
        }

        // =========================================================
        // 5. TENTUKAN STATUS DAN POSISI SURAT
        // =========================================================

        $isTerbit = false;
        $posisiSurat = null;

        if (
            $jumlahPemeriksa === 0 ||
            (
                $jumlahPemeriksa === 1 &&
                (int) $daftarPemeriksa[0]['id'] === $idJuuPenerbit &&
                $idJuuLogin === $idJuuPenerbit
            )
        ) {
            if ($idJuuLogin !== $idJuuPenerbit) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda bukan penerbit yang dipilih sehingga wajib memilih minimal satu pemeriksa.',
                ], 422);
            }

            // Penerbit tidak perlu menjadi pemeriksa tersendiri.
            if ($jumlahPemeriksa === 1) {
                $daftarPemeriksa = [];
            }

            $isTerbit = true;
            $posisiSurat = $idJuuLogin;
        } else {
            if ($jumlahTtd > $jumlahPemeriksa) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah tanda tangan lebih banyak dari jumlah pemeriksa.',
                ], 422);
            }

            $pemeriksaTerakhir = $daftarPemeriksa[$jumlahPemeriksa - 1];

            if ((int) $pemeriksaTerakhir['id'] !== $idJuuPenerbit) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pemeriksa terakhir bukan penerbit yang dipilih.',
                ], 422);
            }

            $posisiSurat = (int) $daftarPemeriksa[0]['id'];
        }

        // =========================================================
        // 6. AMBIL STATUS DARI ESURAT_SYS
        // =========================================================

        $statusDraft = DRAFT;

        $statusProses = PROSES;

        $statusTerbit = TERBIT;

        if (!$statusDraft || !$statusProses || !$statusTerbit) {
            return response()->json([
                'success' => false,
                'message' => 'Status DRAFT, PROSES, atau TERBIT tidak ditemukan pada database.',
            ], 500);
        }

        $statusSurat = $isTerbit ? $statusTerbit : $statusProses;

        // =========================================================
        // 7. CEK SURAT DRAFT JIKA UPDATE
        // =========================================================

        $surat = null;

        if (!empty($validated['id'])) {
            $surat = Surat::query()
                ->where('id', $validated['id'])
                ->where('created_by', $idJuuLogin)
                ->where('status', $statusDraft)
                ->first();

            if (!$surat) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data surat draft tidak ditemukan atau Anda tidak memiliki akses.',
                ], 404);
            }
        }

        $isNew = is_null($surat);

        $oldValues = $surat
            ? $surat->only([
                'id_juu_penerbit',
                'id_sifat_surat',
                'status',
                'posisi',
                'is_send',
                'is_notified',
                'is_backdate',
                'tanggal_backdate',
                'id_bahasa',
            ])
            : null;

        // =========================================================
        // 8. TRANSAKSI DATABASE
        // =========================================================

        try {
            $result = DB::connection('esurat_trs')->transaction(function () use (
                $validated,
                $surat,
                $isNew,
                $idJuuLogin,
                $idJuuPenerbit,
                $statusSurat,
                $statusTerbit,
                $isTerbit,
                $posisiSurat,
                $daftarPemeriksa,
                $daftarPenerima,
                $daftarTembusan,
                $daftarReferensi,
                $isBackdate
            ) {
                // =================================================
                // 8.1. SIMPAN DATA UTAMA SURAT
                // =================================================

                $dataSurat = [
                    'id_juu_penerbit' => $idJuuPenerbit,
                    'id_sifat_surat' => $validated['id_sifat_surat'],
                    'status' => $statusSurat,
                    'id_jenis_surat' => JENIS_SURAT_SURAT_KELUAR,
                    'posisi' => $posisiSurat,
                    'waktu_terbit' => $isTerbit ? now() : null,
                    'is_send' => true,
                    'is_opened_by_posisi' => false,
                    'is_notified' => request()->boolean('return_receipt'),
                    'is_backdate' => $isBackdate,
                    'tanggal_backdate' => $isBackdate
                        ? date('Y-m-d', strtotime($validated['tanggal_backdate']))
                        : null,
                    'id_bahasa' => $validated['id_bahasa'],
                    'updated_by' => $idJuuLogin,
                ];

                if ($isNew) {
                    $dataSurat['created_by'] = $idJuuLogin;

                    $surat = Surat::create($dataSurat);
                } else {
                    // Kunci data surat agar tidak diproses bersamaan.
                    $surat = Surat::query()
                        ->where('id', $surat->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $surat->update($dataSurat);
                }

                // Buat direktori penyimpanan surat.
                $directory = base_path(
                    rtrim(FILE_SURAT_PATH, '/\\') .
                        DIRECTORY_SEPARATOR .
                        $surat->id
                );

                if (!File::isDirectory($directory)) {
                    File::makeDirectory($directory, 0775, true, true);
                }

                // =================================================
                // 8.2. SIMPAN DETAIL SURAT
                // =================================================

                $detailData = [
                    'tempat' => trim($validated['tempat']),
                    'lampiran' => trim($validated['lampiran'] ?? ''),
                    'perihal' => trim($validated['perihal']),
                    'isi' => trim($validated['isi']),
                    'tampilan_dari' => trim($validated['tampilan_dari'] ?? '') ?: null,
                    'tampilan_penerima' => trim($validated['tampilan_penerima'] ?? '') ?: null,
                    'tampilan_tembusan' => trim($validated['tampilan_tembusan'] ?? '') ?: null,
                    'id_jenis_pemberkasan' => $validated['id_jenis_pemberkasan'] ?? null,
                    'jumlah_ttd' => (int) $validated['counter_sign'],
                    'updated_by' => $idJuuLogin,
                ];

                $detail = $surat->detail_surat()->firstOrNew([
                    'id_surat' => $surat->id,
                ]);

                if (!$detail->exists) {
                    $detailData['created_by'] = $idJuuLogin;
                }

                $detail->fill($detailData);
                $detail->save();

                // =================================================
                // 8.3. HAPUS RELASI LAMA
                // =================================================

                $surat->pemeriksa_surat()->delete();
                $surat->penerima_surat()->delete();
                $surat->tembusan_surat()->delete();
                $surat->referensi_surat()->delete();

                // =================================================
                // 8.4. SIMPAN PEMERIKSA
                // =================================================

                foreach ($daftarPemeriksa as $pemeriksa) {
                    PemeriksaSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_pemeriksa' => $pemeriksa['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // =================================================
                // 8.5. SIMPAN PENERIMA
                // =================================================

                foreach ($daftarPenerima as $penerima) {
                    PenerimaSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_penerima' => $penerima['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // =================================================
                // 8.6. SIMPAN TEMBUSAN
                // =================================================

                foreach ($daftarTembusan as $tembusan) {
                    TembusanSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_tembusan' => $tembusan['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // =================================================
                // 8.7. SIMPAN REFERENSI
                // =================================================

                foreach ($daftarReferensi as $referensi) {
                    ReferensiSurat::create([
                        'id_surat' => $surat->id,
                        'id_surat_referensi' => $referensi['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // =================================================
                // 8.8. MUAT RELASI TERBARU
                // =================================================

                $surat->unsetRelations();

                $surat->load([
                    'detail_surat',
                    'juu_penerbit.user.karyawan',
                    'juu_penerbit.user.profil_user',
                    'juu_penerbit.jabatan_unit.unit.organisasi',
                    'juu_penerbit.jabatan_unit.jabatan',

                    'pemeriksa_surat.juu_pemeriksa.user.profil_user',
                    'pemeriksa_surat.juu_pemeriksa.jabatan_unit.jabatan',

                    'penerima_surat.juu_penerima.user.profil_user',
                    'penerima_surat.juu_penerima.jabatan_unit.jabatan',

                    'tembusan_surat.juu_tembusan',
                    'referensi_surat',
                ]);

                // =================================================
                // 8.9. TENTUKAN AKSI DAN SIMPAN RIWAYAT
                // =================================================

                $idAksiSurat = $isTerbit
                    ? AKSI_SURAT_TERBIT
                    : AKSI_SURAT_KIRIM;

                // Jika surat sudah pernah dikirim dan sekarang direvisi.
                if (
                    !$isTerbit &&
                    RiwayatSurat::where('id_surat', $surat->id)->exists()
                ) {
                    $idAksiSurat = AKSI_SURAT_REVISI;
                }

                $aksiSurat = AksiSurat::findOrFail($idAksiSurat);

                $surat->unsetRelation('updated_by_juu');
                $surat->load('updated_by_juu.user.profil_user');

                $namaUser = optional(
                    optional(
                        optional($surat->updated_by_juu)->user
                    )->profil_user
                )->nama;

                $namaPejabat = $surat->updated_by_juu
                    ? $this->convertNamaPejabat($surat->updated_by_juu)
                    : '';


                // Riwayat dibuat sebelum backdate().
                // Helper backdate() akan menyesuaikan created_at riwayat ini.
                RiwayatSurat::create([
                    'id_surat' => $surat->id,
                    'id_juu' => $idJuuLogin,
                    'id_aksi_surat' => $aksiSurat->id,
                    'detail_aksi' => trim(
                        ($namaUser ?? '') .
                            ' (' . $namaPejabat . ')' .
                            $aksiSurat->pesan
                    ),
                    'created_by' => $idJuuLogin,
                ]);

                // =================================================
                // 8.10. PROSES JIKA SURAT LANGSUNG TERBIT
                // =================================================

                if ($isTerbit) {

                    // ---------------------------------------------
                    // A. PENOMORAN BACKDATE
                    // ---------------------------------------------

                    if ($isBackdate) {
                        $juuPenerbit = JabatanUnitUser::findOrFail(
                            $idJuuPenerbit
                        );

                        $nomorBackdate = PenomoranSurat::query()
                            ->where(
                                'id_jenis_surat',
                                JENIS_SURAT_SURAT_KELUAR
                            )
                            ->where(
                                'id_jabatan_unit',
                                $juuPenerbit->id_jabatan_unit
                            )
                            ->where(
                                'status',
                                STATUS_PENOMORAN_KOSONG
                            )
                            ->whereDate(
                                'waktu',
                                $validated['tanggal_backdate']
                            )
                            ->lockForUpdate()
                            ->first();

                        if (!$nomorBackdate) {
                            throw new DomainException(
                                'Nomor surat backdate pada tanggal ' .
                                    $validated['tanggal_backdate'] .
                                    ' telah habis.'
                            );
                        }

                        $nomorBackdate->update([
                            'status' => STATUS_PENOMORAN_DIPESAN,
                            'id_surat' => $surat->id,
                        ]);

                        // Pastikan relasi penomoran membaca nomor terbaru.
                        $surat->unsetRelation('penomoran_surat');
                        $surat->load('penomoran_surat');

                        // Helper ini mengubah status penomoran,
                        // waktu terbit, dan created_at relasi terkait.
                        $this->backdate($surat);
                    } else {

                        // -----------------------------------------
                        // B. PENOMORAN NORMAL
                        // -----------------------------------------
                        $this->penomoran($surat);

                        $surat->unsetRelation('penomoran_surat');
                        $surat->load('penomoran_surat');
                    }

                    // ---------------------------------------------
                    // C. PENOMORAN SURAT RAHASIA
                    // ---------------------------------------------

                    if (
                        in_array(
                            $surat->id_sifat_surat,
                            SIFAT_SURAT_RAHASIA
                        )
                    ) {
                        $this->ubahPenomoranSuratRahasia($surat);

                        $surat->unsetRelation('penomoran_surat');
                        $surat->load('penomoran_surat');
                    }

                    // ---------------------------------------------
                    // D. PENOMORAN JENIS PEMBERKASAN
                    // ---------------------------------------------

                    $surat->unsetRelations();

                    $surat->load([
                        'detail_surat',
                        'penomoran_surat',
                        'juu_penerbit.jabatan_unit.unit.organisasi',
                        'juu_penerbit.jabatan_unit.jabatan',
                    ]);

                    $this->ubahPenomoranSesuaiJenisPemberkasan($surat);

                    // ---------------------------------------------
                    // E. MUAT ULANG RELASI UNTUK QR DAN PDF
                    // ---------------------------------------------

                    $surat->unsetRelations();

                    $surat->load([
                        'detail_surat',
                        'penomoran_surat',

                        'juu_penerbit.user.karyawan',
                        'juu_penerbit.user.profil_user',
                        'juu_penerbit.jabatan_unit.unit.organisasi',
                        'juu_penerbit.jabatan_unit.jabatan',

                        'pemeriksa_surat.juu_pemeriksa.user.profil_user',
                        'pemeriksa_surat.juu_pemeriksa.jabatan_unit.jabatan',

                        'penerima_surat.juu_penerima.user.profil_user',
                        'penerima_surat.juu_penerima.jabatan_unit.jabatan',

                        'tembusan_surat.juu_tembusan',
                    ]);

                    // ---------------------------------------------
                    // F. GENERATE QR CODE
                    // ---------------------------------------------

                    $this->generateQRCode($surat);

                    $surat->unsetRelation('qrcode_surat');
                    $surat->load('qrcode_surat');

                    // ---------------------------------------------
                    // G. GENERATE PDF PEMBERKASAN
                    // ---------------------------------------------

                    $this->generatePemberkasan($surat);

                    // ---------------------------------------------
                    // H. BUAT SURAT MASUK UNTUK PENERIMA
                    // ---------------------------------------------

                    foreach ($surat->penerima_surat as $penerima) {
                        SuratMasuk::create([
                            'id_surat' => $surat->id,
                            'id_juu_penerima' => $penerima->id_juu_penerima,
                            'id_jenis_surat_masuk' => JENIS_SURAT_MASUK_SURAT,
                            'created_by' => $idJuuLogin,
                        ]);
                    }

                    // ---------------------------------------------
                    // I. BUAT SURAT MASUK UNTUK TEMBUSAN
                    // ---------------------------------------------

                    foreach ($surat->tembusan_surat as $tembusan) {
                        SuratMasuk::create([
                            'id_surat' => $surat->id,
                            'id_juu_penerima' => $tembusan->id_juu_tembusan,
                            'id_jenis_surat_masuk' => JENIS_SURAT_MASUK_TEMBUSAN_SURAT,
                            'created_by' => $idJuuLogin,
                        ]);
                    }
                }

                // =================================================
                // 8.11. KEMBALIKAN HASIL TRANSAKSI
                // =================================================

                return [
                    'surat' => $surat->fresh(),
                    'aksi_awalan' => $aksiSurat->awalan ?? '',
                ];
            });

            // =====================================================
            // 9. AUDIT LOG SETELAH TRANSAKSI BERHASIL
            // =====================================================

            $surat = $result['surat'];

            $newValues = $surat->only([
                'id_juu_penerbit',
                'id_sifat_surat',
                'status',
                'posisi',
                'is_send',
                'is_notified',
                'is_backdate',
                'tanggal_backdate',
                'id_bahasa',
            ]);

            $logService->auditModel(
                $isNew ? 'CREATE' : 'UPDATE',
                $surat,
                $oldValues,
                $newValues
            );

            // =====================================================
            // 10. RESPONSE
            // =====================================================

            return response()->json([
                'success' => true,
                'message' => $result['aksi_awalan'] . 'surat Keluar berhasil.',
                'data' => [
                    'id' => $surat->id,
                    'status' => $surat->status,
                ],
            ], 200);
        } catch (DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            Log::error('Gagal mengirim surat keluar', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengirim surat keluar.',
            ], 500);
        }
    }

    public function ubah(Request $request, UserLogService $logService)
    {
        $validator = Validator::make($request->all(), [
            'id' => ['required', 'integer'],

            'id_jku_penerbit.id' => [
                'nullable',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_sifat_surat' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.sifat_surat', 'id'),
            ],

            'id_bahasa' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.bahasa', 'id'),
            ],

            'return_receipt' => ['required', 'in:1,0,true,false'],
            'backdate' => ['required', 'in:1,0,true,false'],
            'tanggal_backdate' => [
                'nullable',
                'required_if:backdate,true,1',
                'date',
            ],

            'tempat' => ['required', 'string'],
            'lampiran' => ['nullable', 'string'],
            'perihal' => ['required', 'string'],
            'isi' => ['required', 'string'],

            'tampilan_dari' => ['nullable', 'string'],
            'tampilan_penerima' => ['nullable', 'string'],
            'tampilan_tembusan' => ['nullable', 'string'],

            'id_jenis_pemberkasan' => ['nullable', 'integer'],
            'counter_sign' => ['required', 'integer', 'min:1'],

            'id_pemeriksa' => ['nullable', 'array'],
            'id_pemeriksa.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_penerima' => ['nullable', 'array'],
            'id_penerima.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_tembusan' => ['nullable', 'array'],
            'id_tembusan.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            'id_referensi_surat' => ['nullable', 'array'],
            'id_referensi_surat.*.id' => [
                'required',
                'integer',
                Rule::exists('esurat_trs.surat', 'id'),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $user = auth()->user();

        if (!$user || !$user->id_juu_aktif) {
            return response()->json([
                'success' => false,
                'message' => 'Jabatan Unit User aktif tidak ditemukan.',
            ], 403);
        }

        $idJuuLogin = $user->id_juu_aktif;

        // Pastikan JUU aktif memang milik user yang sedang login.
        $juuLogin = JabatanUnitUser::query()
            ->where('id', $idJuuLogin)
            ->where('id_user', $user->id)
            ->exists();

        if (!$juuLogin) {
            return response()->json([
                'success' => false,
                'message' => 'Jabatan Unit User tidak valid.',
            ], 403);
        }

        try {
            $connection = DB::connection('esurat_trs');

            // Ambil surat yang dibuat oleh JUU user login.
            $surat = Surat::query()
                ->where('id', $validated['id'])
                ->where('created_by', $idJuuLogin)
                ->first();

            if (!$surat) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data surat tidak ditemukan atau Anda tidak memiliki akses.',
                ], 404);
            }

            // Simpan data lama untuk audit.
            $oldValues = $surat->only([
                'id_juu_penerbit',
                'id_sifat_surat',
                'is_notified',
                'is_backdate',
                'tanggal_backdate',
                'id_bahasa',
            ]);

            $surat = $connection->transaction(function () use (
                $validated,
                $surat,
                $idJuuLogin,
                $request
            ) {
                $ubahSurat = [
                    'id_juu_penerbit' => $validated['id_jku_penerbit']['id'] ?? null,
                    'id_sifat_surat' => $validated['id_sifat_surat'],
                    'is_notified' => $request->boolean('return_receipt'),
                    'is_backdate' => $request->boolean('backdate'),
                    'tanggal_backdate' => $request->boolean('backdate')
                        ? date('Y-m-d', strtotime($validated['tanggal_backdate']))
                        : null,
                    'id_bahasa' => $validated['id_bahasa'],
                    'updated_by' => $idJuuLogin,
                ];

                $surat->update($ubahSurat);

                // Update atau buat detail surat.
                $detailSurat = [
                    'tempat' => trim($validated['tempat']),
                    'lampiran' => trim($validated['lampiran'] ?? ''),
                    'perihal' => trim($validated['perihal']),
                    'isi' => trim($validated['isi']),
                    'tampilan_dari' => trim($validated['tampilan_dari'] ?? '') ?: null,
                    'tampilan_penerima' => trim($validated['tampilan_penerima'] ?? '') ?: null,
                    'tampilan_tembusan' => trim($validated['tampilan_tembusan'] ?? '') ?: null,
                    'id_jenis_pemberkasan' => $validated['id_jenis_pemberkasan'] ?? null,
                    'jumlah_ttd' => $validated['counter_sign'],
                    'updated_by' => $idJuuLogin,
                ];

                $surat->detail_surat()->updateOrCreate(
                    ['id_surat' => $surat->id],
                    $detailSurat
                );

                // Hapus data relasi lama.
                $surat->pemeriksa_surat()->forceDelete();
                $surat->penerima_surat()->forceDelete();
                $surat->tembusan_surat()->forceDelete();
                $surat->referensi_surat()->forceDelete();

                // Buat ulang data pemeriksa.
                foreach ($validated['id_pemeriksa'] ?? [] as $pemeriksa) {
                    PemeriksaSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_pemeriksa' => $pemeriksa['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // Buat ulang data penerima.
                foreach ($validated['id_penerima'] ?? [] as $penerima) {
                    PenerimaSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_penerima' => $penerima['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // Buat ulang data tembusan.
                foreach ($validated['id_tembusan'] ?? [] as $tembusan) {
                    TembusanSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_tembusan' => $tembusan['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                // Buat ulang data referensi surat.
                foreach ($validated['id_referensi_surat'] ?? [] as $referensi) {
                    ReferensiSurat::create([
                        'id_surat' => $surat->id,
                        'id_surat_referensi' => $referensi['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                return $surat->fresh([
                    'detail_surat',
                    'pemeriksa_surat',
                    'penerima_surat',
                    'tembusan_surat',
                    'referensi_surat',
                ]);
            });

            // Audit perubahan surat.
            $newValues = $surat->only([
                'id_juu_penerbit',
                'id_sifat_surat',
                'is_notified',
                'is_backdate',
                'tanggal_backdate',
                'id_bahasa',
            ]);

            $logService->auditModel(
                'UPDATE',
                $surat,
                $oldValues,
                $newValues
            );

            return response()->json([
                'success' => true,
                'message' => 'Perubahan draft surat keluar berhasil.',
                'data' => [
                    'id' => $surat->id,
                ],
            ], 200);
        } catch (Throwable $e) {
            Log::error('Gagal mengubah draft surat keluar', [
                'surat_id' => $validated['id'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengubah draft surat keluar.',
            ], 500);
        }
    }

    /**
     * Membuat draf surat keluar.
     */
    public function store(Request $request, UserLogService $logService)
    {
        /*
         * 1. Validasi request
         */
        $validator = Validator::make($request->all(), [
            // Penerbit surat
            'id_jku_penerbit' => ['nullable', 'array'],
            'id_jku_penerbit.id' => [
                'required_with:id_jku_penerbit',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            // Informasi surat
            'id_sifat_surat' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.sifat_surat', 'id'),
            ],

            'id_bahasa' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.bahasa', 'id'),
            ],

            'return_receipt' => ['nullable', 'boolean'],
            'backdate' => ['nullable', 'boolean'],

            'tanggal_backdate' => [
                'nullable',
                'required_if:backdate,1',
                'date',
            ],

            // Detail surat
            'tempat' => ['nullable', 'string', 'max:255'],
            'lampiran' => ['nullable', 'string', 'max:255'],
            'perihal' => ['required', 'string'],
            'isi' => ['required', 'string'],

            'tampilan_dari' => ['nullable', 'string'],
            'tampilan_penerima' => ['nullable', 'string'],
            'tampilan_tembusan' => ['nullable', 'string'],

            'id_jenis_pemberkasan' => ['nullable', 'integer'],
            'counter_sign' => ['nullable', 'integer', 'min:1'],

            // Pemeriksa
            'id_pemeriksa' => ['nullable', 'array'],
            'id_pemeriksa.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            // Penerima
            'id_penerima' => ['nullable', 'array'],
            'id_penerima.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            // Tembusan
            'id_tembusan' => ['nullable', 'array'],
            'id_tembusan.*.id' => [
                'required',
                'integer',
                Rule::exists('master_sys.jabatan_unit_user', 'id'),
            ],

            // Referensi surat
            'id_referensi_surat' => ['nullable', 'array'],
            'id_referensi_surat.*.id' => [
                'required',
                'integer',
                Rule::exists('esurat_trs.surat', 'id'),
            ],

            'status' => [
                'required',
                'integer',
                Rule::exists('esurat_sys.status_surat', 'id'),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        /*
         * 2. Ambil JUU pengguna yang sedang login
         *
         * created_by dan posisi menggunakan ID JUU,
         * bukan ID users.
         */
        $user = auth()->user();

        $idJuuLogin = $user?->id_juu_aktif;

        if (!$idJuuLogin) {
            return response()->json([
                'status' => false,
                'message' => 'Jabatan aktif pengguna tidak ditemukan.',
            ], 422);
        }

        $juuLogin = JabatanUnitUser::query()
            ->where('id', $idJuuLogin)
            ->where('id_user', $user->id)
            ->exists();

        if (!$juuLogin) {
            return response()->json([
                'status' => false,
                'message' => 'Jabatan aktif pengguna tidak valid.',
            ], 422);
        }

        /*
         * 3. Ambil status awal draf
         *
         * Isi konfigurasi esurat.status_draft
         * dengan ID status DRAFT dari tabel status_surat.
         */
        $statusDraft = $request->input('status');

        if (!$statusDraft) {
            return response()->json([
                'success' => false,
                'message' => 'ID status surat wajib diisi.',
            ], 422);
        }

        try {
            /*
             * 4. Simpan seluruh data menggunakan transaksi
             */
            $connection = DB::connection('esurat_trs');

            $surat = $connection->transaction(function () use (
                $request,
                $idJuuLogin,
                $statusDraft
            ) {

                /*
                 * A. Data utama surat
                 */
                $surat = Surat::create([
                    'id_juu_penerbit' => $request->input('id_jku_penerbit.id'),

                    'id_jenis_surat' => JENIS_SURAT_SURAT_KELUAR,

                    'status' => $statusDraft,

                    'id_sifat_surat' => $request->id_sifat_surat,

                    // Posisi awal surat berada pada pembuat.
                    'posisi' => $idJuuLogin,

                    // Nomor surat belum diterbitkan.
                    'waktu_terbit' => null,

                    'is_notified' => $request->boolean('return_receipt'),
                    'is_send' => false,
                    'is_opened_by_posisi' => false,

                    'is_backdate' => $request->boolean('backdate'),

                    'tanggal_backdate' => $request->boolean('backdate')
                        ? $request->tanggal_backdate
                        : null,

                    'id_bahasa' => $request->id_bahasa,

                    'created_by' => $idJuuLogin,
                ]);

                /*
                 * B. Detail surat
                 */
                DetailSurat::create([
                    'id_surat' => $surat->id,

                    'tempat' => trim($request->tempat ?? ''),
                    'lampiran' => trim($request->lampiran ?? ''),
                    'perihal' => trim($request->perihal),
                    'isi' => trim($request->isi),

                    'tampilan_dari' => $this->nullableTrim(
                        $request->tampilan_dari
                    ),

                    'tampilan_penerima' => $this->nullableTrim(
                        $request->tampilan_penerima
                    ),

                    'tampilan_tembusan' => $this->nullableTrim(
                        $request->tampilan_tembusan
                    ),

                    'id_jenis_pemberkasan' => $request->id_jenis_pemberkasan,

                    'jumlah_ttd' => $request->counter_sign,

                    'created_by' => $idJuuLogin,
                ]);

                /*
                 * C. Pemeriksa surat
                 */
                foreach ($request->input('id_pemeriksa', []) ?? [] as $pemeriksa) {
                    PemeriksaSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_pemeriksa' => $pemeriksa['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                /*
                 * D. Penerima surat
                 */
                foreach ($request->input('id_penerima', []) ?? [] as $penerima) {
                    PenerimaSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_penerima' => $penerima['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                /*
                 * E. Tembusan surat
                 */
                foreach ($request->input('id_tembusan', []) ?? [] as $tembusan) {
                    TembusanSurat::create([
                        'id_surat' => $surat->id,
                        'id_juu_tembusan' => $tembusan['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                /*
                 * F. Referensi surat
                 */
                foreach ($request->input('id_referensi_surat', []) ?? [] as $referensi) {
                    ReferensiSurat::create([
                        'id_surat' => $surat->id,
                        'id_surat_referensi' => $referensi['id'],
                        'created_by' => $idJuuLogin,
                    ]);
                }

                return $surat;
            });

            /*
             * 5. Buat direktori surat setelah transaksi berhasil
             */
            $directory = base_path(
                rtrim(FILE_SURAT_PATH, '/\\')
                    . DIRECTORY_SEPARATOR
                    . $surat->id
            );

            if (!File::isDirectory($directory)) {
                File::makeDirectory($directory, 0775, true);
            }

            /*
             * 6. Catat aktivitas
             */
            $logService->auditModel(
                'CREATE',
                $surat,
                null,
                $surat->only([
                    'id',
                    'id_juu_penerbit',
                    'id_jenis_surat',
                    'status',
                    'id_sifat_surat',
                    'posisi',
                    'waktu_terbit',
                    'is_notified',
                    'is_send',
                    'is_backdate',
                    'tanggal_backdate',
                    'id_bahasa',
                ])
            );

            /*
             * 7. Response
             */
            return response()->json([
                'status' => true,
                'message' => 'Pembuatan draf surat keluar berhasil.',
                'data' => [
                    'id' => $surat->id,
                ],
            ], 201);
        } catch (Throwable $e) {

            report($e);

            return response()->json([
                'status' => false,
                'message' => 'Terjadi kesalahan saat membuat draf surat keluar.',
            ], 500);
        }
    }

    /**
     * Mengubah string kosong menjadi NULL.
     */
    private function nullableTrim(?string $value): ?string
    {
        $value = trim($value ?? '');

        return $value === '' ? null : $value;
    }

    private function ubahPenomoranSesuaiJenisPemberkasan(Surat $surat): bool
    {
        $surat->loadMissing([
            'detail_surat',
            'juu_penerbit.jabatan_unit.unit',
            'penomoran_surat',
        ]);

        $detail = $surat->detail_surat;
        $jabatanUnit = $surat->juu_penerbit?->jabatan_unit;
        $unit = $jabatanUnit?->unit;
        $penomoran = $surat->penomoran_surat;

        if (
            !$detail ||
            !$jabatanUnit ||
            !$unit ||
            !$penomoran ||
            $detail->id_jenis_pemberkasan == JENIS_PEMBERKASAN_PLN ||
            !$unit->tampilan_penomoran ||
            !$unit->nama_penomoran
        ) {
            return true;
        }

        $nomorLama = $jabatanUnit->kode . $unit->tampilan_penomoran;
        $nomorBaru = $jabatanUnit->kode . $unit->nama_penomoran;

        $nomor = str_replace($nomorLama, $nomorBaru, $penomoran->nomor);

        $penomoran->update($this->updatedBy([
            'nomor' => $nomor,
        ]));

        return true;
    }


    private function penomoran(Surat $surat): bool
    {
        $tanggal = now();
        $tahun = $tanggal->year;
        $bulan = $tanggal->month;

        // Pastikan relasi penerbit tersedia
        $surat->loadMissing([
            'juu_penerbit.jabatan_unit.unit.organisasi',
        ]);

        $juuPenerbit = $surat->juu_penerbit;
        $jabatanUnit = $juuPenerbit?->jabatan_unit;
        $unit = $jabatanUnit?->unit;
        $organisasi = $unit?->organisasi;

        if (!$juuPenerbit || !$jabatanUnit || !$unit || !$organisasi) {
            throw new \RuntimeException(
                'Data penerbit, jabatan unit, unit, atau organisasi tidak ditemukan.'
            );
        }

        // Ambil nomor terakhir berdasarkan jenis surat, jabatan unit, dan tahun
        $nomorTerakhir = PenomoranSurat::on('esurat_trs')
            ->where('id_jenis_surat', $surat->id_jenis_surat)
            ->where('id_jabatan_unit', $juuPenerbit->id_jabatan_unit)
            ->whereYear('waktu', $tahun)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $nomor = 0;

        if ($nomorTerakhir) {
            $bagianNomor = explode('/', $nomorTerakhir->nomor);
            $nomor = (int) ($bagianNomor[0] ?? 0);
        }

        // Format kode jabatan/unit
        $kodeJabatan = '';

        if ($jabatanUnit->kode) {
            if (in_array($jabatanUnit->kode, KODE_JABATAN_PAKAI_NAMA_UNIT)) {
                $namaUnit = $unit->tampilan_penomoran
                    ?? $unit->nama_penomoran;

                $kodeJabatan = $jabatanUnit->kode . $namaUnit . '-';
            } else {
                $kodeJabatan = $jabatanUnit->kode . '-';
            }
        }

        // Susun nomor surat
        $nomorSurat = sprintf('%04d', $nomor + 1)
            . '/'
            . $kodeJabatan
            . $organisasi->kode
            . '/'
            . BULAN_ROMAWI[$bulan]
            . '/'
            . $tahun;

        // Simpan nomor surat
        PenomoranSurat::on('esurat_trs')->create(
            $this->createdBy([
                'id_surat' => $surat->id,
                'nomor' => $nomorSurat,
                'waktu' => $tanggal->toDateString(),
                'status' => STATUS_PENOMORAN_TERBIT,
                'id_jenis_surat' => $surat->id_jenis_surat,
                'id_jabatan_unit' => $juuPenerbit->id_jabatan_unit,
            ])
        );

        return true;
    }


    private function backdate(Surat $surat): bool
    {
        if (!$surat->tanggal_backdate) {
            throw new \RuntimeException('Tanggal backdate belum ditentukan.');
        }

        $tanggalBackdate = \Carbon\Carbon::parse($surat->tanggal_backdate)
            ->startOfDay()
            ->format('Y-m-d H:i:s');

        $relasi = [
            'pemeriksa_surat',
            'penerima_surat',
            'tembusan_surat',
            'referensi_surat',
            'lampiran_surat',
            'riwayat_surat',
        ];

        foreach ($relasi as $namaRelasi) {
            if (!method_exists($surat, $namaRelasi)) {
                continue;
            }

            $items = $surat->{$namaRelasi};

            foreach ($items as $item) {
                $item->forceFill(
                    $this->updatedBy([
                        'created_at' => $tanggalBackdate,
                    ])
                )->save();
            }
        }

        if ($surat->detail_surat) {
            $surat->detail_surat->forceFill(
                $this->updatedBy([
                    'created_at' => $tanggalBackdate,
                ])
            )->save();
        }

        if ($surat->penomoran_surat) {
            $surat->penomoran_surat->update(
                $this->updatedBy([
                    'status' => STATUS_PENOMORAN_TERBIT,
                ])
            );
        }

        $surat->update(
            $this->updatedBy([
                'waktu_terbit' => $tanggalBackdate,
            ])
        );

        return true;
    }

    private function generateQRCode(Surat $surat): bool
    {
        $surat->loadMissing([
            'penomoran_surat',
            'juu_penerbit.user.karyawan',
        ]);

        $nomorSurat = $surat->penomoran_surat?->nomor;
        $nik = $surat->juu_penerbit?->user?->karyawan?->nik;

        if (!$nomorSurat) {
            throw new \RuntimeException('Nomor surat belum tersedia untuk membuat QR Code.');
        }

        if (!$nik) {
            throw new \RuntimeException('NIK penerbit tidak ditemukan.');
        }

        $folder = base_path(FILE_SURAT_PATH . $surat->id);

        \Illuminate\Support\Facades\File::ensureDirectoryExists($folder);

        $namaFile = str_replace(
            ['/', ' '],
            ['-', '_'],
            'QR Code ' . $nomorSurat . '.png'
        );

        $namaFileServer = time() . '_' . uniqid() . '_' . $namaFile;

        $tanggalTerbit = $surat->waktu_terbit
            ? $this->convertToIndonesiaDate(strtotime($surat->waktu_terbit))
            : $this->convertToIndonesiaDate(time());

        $isiQrCode = implode(' - ', [
            $surat->id,
            $nomorSurat,
            $tanggalTerbit,
            $nik,
        ]);

        $qrCode = new QrCode($isiQrCode);

        $pathFile = $folder . DIRECTORY_SEPARATOR . $namaFileServer;

        $qrCode->writeFile($pathFile);

        $pathRelatif = FILE_SURAT_PATH . $surat->id . '/' . $namaFileServer;

        $qrCodeSurat = QRCodeSurat::on('esurat_trs')
            ->firstOrNew([
                'id_surat' => $surat->id,
            ]);

        $data = [
            'path' => $pathRelatif,
            'nama' => $namaFile,
        ];

        if ($qrCodeSurat->exists) {
            $qrCodeSurat->update($this->updatedBy($data));
        } else {
            $qrCodeSurat->fill($this->createdBy($data + [
                'id_surat' => $surat->id,
            ]))->save();
        }

        return true;
    }

    private function generatePemberkasan($surat)
    {
        /*
    |--------------------------------------------------------------------------
    | 1. Load relasi yang dibutuhkan
    |--------------------------------------------------------------------------
    */

        $surat->loadMissing([
            'detail_surat',
            'penomoran_surat',
            'juu_penerbit.user.profil_user',
            'penerima_surat.juu_penerima.user.profil_user',
            'pemeriksa_surat.juu_pemeriksa.user.profil_user',
            'tembusan_surat.juu_tembusan.user.profil_user',
            'qrcode_surat',
        ]);

        if (!$surat->detail_surat) {
            throw new \RuntimeException('Detail surat tidak ditemukan.');
        }

        if (!$surat->penomoran_surat) {
            throw new \RuntimeException('Nomor surat belum tersedia.');
        }

        if (!$surat->juu_penerbit) {
            throw new \RuntimeException('Data penerbit surat belum tersedia.');
        }

        /*
    |--------------------------------------------------------------------------
    | 2. Persiapan data
    |--------------------------------------------------------------------------
    */

        $detail = $surat->detail_surat;

        $isIndonesia = $surat->id_bahasa == BAHASA_INDONESIA;

        $isPLN = $detail->id_jenis_pemberkasan == JENIS_PEMBERKASAN_PLN;

        $penerima = $surat->penerima_surat;
        $pemeriksa = $surat->pemeriksa_surat;
        $tembusan = $surat->tembusan_surat;

        $penerbit = $surat->juu_penerbit;

        $namaPenerbit = data_get(
            $penerbit,
            'user.profil_user.nama',
            ''
        );

        $namaPejabatPenerbit = $isPLN
            ? $this->convertNamaTampilanPejabat($penerbit, $surat->id_bahasa)
            : $this->convertNamaPejabat($penerbit, $surat->id_bahasa);

        $tanggalSurat = $surat->waktu_terbit
            ?? ($surat->is_backdate && $surat->tanggal_backdate
                ? $surat->tanggal_backdate
                : now());

        $tanggalSurat = $this->convertToIndonesiaDate(
            strtotime($tanggalSurat)
        );

        $nomorSurat = $surat->penomoran_surat->nomor;

        $tempatSurat = $detail->tempat ?? '';

        $lampiran = $detail->lampiran ?? '';

        $perihal = $detail->perihal ?? '';

        $isiSurat = $detail->isi ?? '';

        /*
    |--------------------------------------------------------------------------
    | 3. Helper untuk mengamankan teks HTML
    |--------------------------------------------------------------------------
    */

        $escape = function ($value) {
            return htmlspecialchars(
                (string) ($value ?? ''),
                ENT_QUOTES,
                'UTF-8'
            );
        };

        /*
    |--------------------------------------------------------------------------
    | 4. Helper nama dan jabatan pejabat
    |--------------------------------------------------------------------------
    */

        $getNama = function ($juu) {
            return data_get(
                $juu,
                'user.profil_user.nama',
                ''
            );
        };

        $getJabatan = function ($juu) use ($surat, $isPLN) {
            if (!$juu) {
                return '';
            }

            return $isPLN
                ? $this->convertNamaTampilanPejabat($juu, $surat->id_bahasa)
                : $this->convertNamaPejabat($juu, $surat->id_bahasa);
        };

        /*
    |--------------------------------------------------------------------------
    | 5. Menentukan pejabat yang tanda tangan
    |--------------------------------------------------------------------------
    |
    | Ketentuan mengikuti helper lama:
    | - Jika jumlah tanda tangan 1, tanda tangan penerbit.
    | - Jika pemeriksa lebih dari 1 dan jumlah tanda tangan lebih dari 1,
    |   tampilkan dua pemeriksa terakhir.
    |
    */

        $daftarPenandatangan = collect();

        if (
            $pemeriksa->count() > 1 &&
            (int) $detail->jumlah_ttd > 1
        ) {
            $daftarPenandatangan = $pemeriksa
                ->slice(-2)
                ->map(function ($item) {
                    return $item->juu_pemeriksa;
                })
                ->filter()
                ->values();
        } else {
            $daftarPenandatangan->push($penerbit);
        }

        /*
    |--------------------------------------------------------------------------
    | 6. Direktori penyimpanan
    |--------------------------------------------------------------------------
    */

        $directory = base_path(FILE_SURAT_PATH . $surat->id);

        File::ensureDirectoryExists($directory);

        /*
    |--------------------------------------------------------------------------
    | 7. Proses setiap konfigurasi pemberkasan
    |--------------------------------------------------------------------------
    */

        foreach (MODEL_PEMBERKASAN_SURAT as $model) {

            /*
        |--------------------------------------------------------------------------
        | 7.1 Header surat
        |--------------------------------------------------------------------------
        */

            $headerHtml = '';

            if (!empty($model['header_footer'])) {

                $headerHtml = '
                <htmlpageheader name="page-header-first" id="header">
                    <table width="100%" cellspacing="2" cellpadding="0"
                        border="0" bgcolor="#ffffff">
                        <tr>
                            <td width="5%"></td>
                            <td width="15%" style="text-align:center">
                                <img src="' . base_path('public/surat/nd/logo.PNG') . '">
                            </td>
                            <td width="80%" style="text-align:center">
                                <p style="
                                    font-weight:bold;
                                    font-size:30px;
                                    color:#44546A;
                                    text-align:center;
                                ">
                                    PT Sumber Segara Primadaya
                                </p>
                            </td>
                        </tr>
                    </table>
                </htmlpageheader>

                <htmlpageheader name="page-header" id="header">
                    <table width="100%" cellspacing="2" cellpadding="0"
                        border="0" bgcolor="#ffffff">
                        <tr>
                            <td width="50%">
                                <p style="
                                    font-weight:bold;
                                    font-size:20px;
                                    text-align:center;
                                    color:#677D89;
                                    border-bottom:3px solid #D3998E;
                                    padding-bottom:7px;
                                ">
                                    PT Sumber Segara Primadaya
                                </p>
                            </td>
                            <td width="50%"></td>
                        </tr>
                    </table>
                </htmlpageheader>
            ';
            } else {

                $headerHtml = '
                <htmlpageheader name="page-header" id="header">
                    <p></p>
                </htmlpageheader>
            ';
            }

            /*
        |--------------------------------------------------------------------------
        | 7.2 Informasi surat dan penerima
        |--------------------------------------------------------------------------
        */

            $penerimaHtml = '';

            if (!empty($detail->tampilan_penerima)) {

                $penerimaHtml = '
                <td width="25%" valign="top">
                    ' . $detail->tampilan_penerima . '
                </td>
                <td width="5%"></td>
            ';
            } else {

                if ($penerima->count()) {

                    $penerimaPertama = $penerima->first();

                    $juuPenerima = $penerimaPertama->juu_penerima;

                    $namaPenerima = $escape($getNama($juuPenerima));

                    $jabatanPenerima = $escape(
                        $getJabatan($juuPenerima)
                    );

                    $penerimaHtml = '
                    <td width="25%" valign="top">
                        ' . ($isIndonesia ? 'Kepada Yth,' : 'To,') . '
                        <br>
                        <b>' . $namaPenerima . '</b>
                        <br>
                        <b>' . $jabatanPenerima . '</b>
                        <br>
                        PT. Sumber Segara Primadaya
                        <br>
                        ' . $escape($tempatSurat) . '
                    </td>
                    <td width="5%"></td>
                ';
                }
            }

            $labelNo = $isIndonesia ? 'No' : 'Number';

            $labelLampiran = $isIndonesia ? 'Lampiran' : 'Attachment';

            $labelPerihal = $isIndonesia ? 'Perihal' : 'Subject';

            $headerHtml .= '
            <div style="margin-left:50px; padding-top:70px">

                <table width="100%" cellspacing="2" cellpadding="0"
                    border="0" bgcolor="#ffffff">

                    <tr>
                        <td width="12%" style="padding-top:20px">
                            ' . $labelNo . '
                        </td>

                        <td width="2%" style="padding-top:20px">:</td>

                        <td width="56%" style="padding-top:20px">
                            ' . $escape($nomorSurat) . '
                        </td>

                        <td width="25%" style="padding-top:20px">
                            ' . $escape($tempatSurat) . ',
                            ' . $escape($tanggalSurat) . '
                        </td>

                        <td width="5%"></td>
                    </tr>

                    <tr>
                        <td width="12%" style="padding-top:20px" valign="top">
                            ' . $labelLampiran . '
                        </td>

                        <td width="2%" style="padding-top:20px" valign="top">
                            :
                        </td>

                        <td width="56%" style="padding-top:20px" valign="top">
                            ' . $escape($lampiran) . '
                        </td>

                        ' . $penerimaHtml . '

                    </tr>

                </table>
            </div>
        ';

            /*
        |--------------------------------------------------------------------------
        | 7.3 Perihal
        |--------------------------------------------------------------------------
        */

            $perihalHtml = '
            <div style="margin-left:50px">

                <table width="100%" cellspacing="2" cellpadding="0"
                    border="0" bgcolor="#ffffff">

                    <tr>
                        <td width="12%" style="padding-top:30px" valign="top">
                            ' . $labelPerihal . '
                        </td>

                        <td width="2%" style="padding-top:30px" valign="top">
                            :
                        </td>

                        <td width="81%" style="padding-top:30px">
                            ' . $escape($perihal) . '
                        </td>

                        <td width="5%"></td>
                    </tr>

                </table>
            </div>
        ';

            /*
        |--------------------------------------------------------------------------
        | 7.4 Isi surat
        |--------------------------------------------------------------------------
        |
        | Isi surat tetap menggunakan HTML dari editor.
        |
        */

            $isiHtml = '
            <div style="
                margin-left:138px;
                margin-right:50px;
                margin-top:30px;
                text-align:justify;
            ">
                ' . $isiSurat . '
            </div>
        ';

            /*
        |--------------------------------------------------------------------------
        | 7.5 QR Code
        |--------------------------------------------------------------------------
        */

            $qrCodeHtml = '';

            if (!empty($model['qrcode'])) {

                if (!$surat->qrcode_surat || !$surat->qrcode_surat->path) {
                    throw new \RuntimeException(
                        'QR Code surat belum tersedia untuk pemberkasan.'
                    );
                }

                $qrPath = base_path($surat->qrcode_surat->path);

                if (!File::exists($qrPath)) {
                    throw new \RuntimeException(
                        'File QR Code tidak ditemukan: ' . $qrPath
                    );
                }

                $qrCodeHtml = '
                <div style="
                    margin-left:auto;
                    width:55%;
                    margin-top:30px;
                    text-align:justify;
                ">
                    <img
                        style="width:100px"
                        src="' . $qrPath . '"
                    >
                </div>

                <div style="
                    margin-left:130px;
                    margin-right:50px;
                    margin-top:30px;
                    text-align:justify;
                ">
            ';
            } else {

                $qrCodeHtml = '
                <div style="
                    margin-left:50px;
                    margin-right:0;
                    margin-top:30px;
                    text-align:justify;
                ">
            ';
            }

            /*
        |--------------------------------------------------------------------------
        | 7.6 Tanda tangan
        |--------------------------------------------------------------------------
        */

            $ttdHtml = '
            <table width="100%"
                style="margin-top:0"
                cellspacing="2"
                cellpadding="0"
                border="0"
                align="right"
                bgcolor="#ffffff">
                <tr>
        ';

            if ($daftarPenandatangan->count() === 1) {

                $penandatangan = $daftarPenandatangan->first();

                $nama = $escape($getNama($penandatangan));

                $jabatan = $escape($getJabatan($penandatangan));

                $ttdHtml .= '
                <td width="60%" height="20"></td>

                <td width="40%" height="20"
                    style="text-align:center">

                    <p style="
                        text-align:center;
                        font-weight:bold;
                        padding-bottom:-15px;
                    ">
                        <span style="
                            border-bottom:2px solid;
                            padding-bottom:3px;
                        ">
                            ' . $nama . '
                        </span>
                    </p>

                    <p style="text-align:center">
                        ' . $jabatan . '
                    </p>

                </td>
            ';
            } else {

                foreach ($daftarPenandatangan as $index => $penandatangan) {

                    $nama = $escape($getNama($penandatangan));

                    $jabatan = $escape($getJabatan($penandatangan));

                    $width = $index === 0 ? '45%' : '45%';

                    $ttdHtml .= '
                    <td width="' . $width . '"
                        height="20"
                        style="text-align:center">

                        <p style="
                            text-align:center;
                            font-weight:bold;
                            padding-bottom:-15px;
                        ">
                            <span style="
                                border-bottom:2px solid;
                                padding-bottom:3px;
                            ">
                                ' . $nama . '
                            </span>
                        </p>

                        <p style="text-align:center">
                            ' . $jabatan . '
                        </p>

                    </td>
                ';

                    if ($index === 0) {
                        $ttdHtml .= '
                        <td width="10%" height="20"></td>
                    ';
                    }
                }
            }

            $ttdHtml .= '
                </tr>
            </table>
            </div>
            <br>
        ';

            /*
        |--------------------------------------------------------------------------
        | 7.7 Tembusan
        |--------------------------------------------------------------------------
        */

            $tembusanHtml = '';

            if (
                !empty($detail->tampilan_tembusan) ||
                $tembusan->count()
            ) {

                $labelTembusan = $isIndonesia
                    ? 'Tembusan:'
                    : 'Cc:';

                $tembusanHtml = '
                <div style="
                    margin-left:138px;
                    margin-top:50px;
                ">
                    <table width="100%"
                        cellspacing="2"
                        cellpadding="0"
                        border="0"
                        bgcolor="#ffffff">

                        <tr>
                            <td width="100%"
                                height="20"
                                valign="top"
                                style="text-decoration:underline">
                                ' . $labelTembusan . '
                            </td>
                        </tr>
            ';

                if (!empty($detail->tampilan_tembusan)) {

                    $tembusanHtml .= '
                    <tr>
                        <td width="100%">
                            ' . $detail->tampilan_tembusan . '
                        </td>
                    </tr>
                ';
                } else {

                    foreach ($tembusan as $item) {

                        $juuTembusan = $item->juu_tembusan;

                        $namaJabatanTembusan = $escape(
                            $getJabatan($juuTembusan)
                        );

                        $tembusanHtml .= '
                        <tr>
                            <td width="100%" style="padding-left:20px">
                                - ' . $namaJabatanTembusan . '
                            </td>
                        </tr>
                    ';
                    }
                }

                $tembusanHtml .= '
                    </table>
                </div>
            ';
            }

            /*
        |--------------------------------------------------------------------------
        | 7.8 Footer
        |--------------------------------------------------------------------------
        */

            $footerHtml = '';

            if (!empty($model['header_footer'])) {

                $footerHtml = '
                <htmlpagefooter name="page-footer-first">

                    <table width="100%"
                        cellspacing="2"
                        cellpadding="0"
                        border="0"
                        bgcolor="#ffffff">

                        <tr>

                            <td width="7%"></td>

                            <td width="84%" style="text-align:center">

                                <p style="
                                    font-weight:bold;
                                    font-size:20px;
                                    text-align:center;
                                    color:white;
                                    border-bottom:2px solid #D3998E;
                                    padding-bottom:7px;
                                ">
                                    xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
                                </p>

                                <p style="font-size:12px;text-align:center">
                                    Head Office : Treasury Tower 39<sup>th</sup>
                                    FI. District 8 SCBD Lot 28,
                                    Jl. Jend. Sudirman Kav 52-53 Jakarta 12190
                                </p>

                                <p style="font-size:12px;text-align:center">
                                    Telp : +62 21 2912 6888
                                    Fax: +62 21 2912 6886
                                    E-Mail : jakarta@ssprimadaya.co.id
                                </p>

                                <p style="font-size:12px;text-align:center">
                                    Site Office : Jl. Lingkar Timur Desa Karangkandri
                                    Kec.Kesugihan Cilacap Jawa Tengah
                                </p>

                                <p style="font-size:12px;text-align:center">
                                    Telp: +62 282 549555
                                    Fax: +62 282 538863
                                    E-mail : cilacap@ssprimadaya.co.id
                                </p>

                                <p style="font-size:12px;text-align:center">
                                    www.ssprimadaya.co.id
                                </p>

                            </td>

                            <td width="7%"></td>

                        </tr>

                    </table>

                </htmlpagefooter>

                <htmlpagefooter name="page-footer"></htmlpagefooter>
            ';
            } else {

                $footerHtml = '
                <htmlpagefooter name="page-footer">
                    <p></p>
                </htmlpagefooter>
            ';
            }

            /*
        |--------------------------------------------------------------------------
        | 8. Gabungkan HTML
        |--------------------------------------------------------------------------
        */

            $html = '
            <html>
                <head>
                    <meta charset="UTF-8">

                    <style>
                        @page {
                            header: page-header;
                            footer: page-footer;
                        }

                        @page :first {
                            header: page-header-first;
                            footer: page-footer-first;
                        }

                        #header {
                            padding-bottom:200px;
                        }

                        body {
                            font-family: calibri, sans-serif;
                            font-size:12px;
                        }

                        table {
                            border-collapse:collapse;
                        }
                    </style>
                </head>

                <body>

                    ' . $headerHtml . '

                    ' . $perihalHtml . '

                    ' . $isiHtml . '

                    ' . $qrCodeHtml . '

                    ' . $ttdHtml . '

                    ' . $tembusanHtml . '

                    ' . $footerHtml . '

                </body>
            </html>
        ';

            /*
        |--------------------------------------------------------------------------
        | 9. Generate PDF
        |--------------------------------------------------------------------------
        */

            $setting = [
                'format' => 'A4',
                'margin_top' => '90px',
                'margin_bottom' => 50,
                'margin_footer' => 4,
            ];

            $pdf = PDF::loadHTML($html, $setting);

            /*
        |--------------------------------------------------------------------------
        | 10. Simpan PDF
        |--------------------------------------------------------------------------
        */

            $namaFile = str_replace(
                '/',
                '-',
                str_replace(
                    ' ',
                    '_',
                    $nomorSurat . $model['nama'] . '.pdf'
                )
            );

            $namaFileServer = now()->format('YmdHis')
                . '_'
                . Str::random(6)
                . '_'
                . $namaFile;

            $relativePath = FILE_SURAT_PATH
                . $surat->id
                . '/'
                . $namaFileServer;

            $fullPath = base_path($relativePath);

            $pdf->save($fullPath);

            /*
        |--------------------------------------------------------------------------
        | 11. Simpan metadata pemberkasan
        |--------------------------------------------------------------------------
        */

            PemberkasanSurat::on('esurat_trs')->create(
                $this->createdBy([
                    'id_surat' => $surat->id,
                    'is_qrcode' => $model['qrcode'],
                    'is_header_footer' => $model['header_footer'],
                    'path' => $relativePath,
                    'nama' => $namaFile,
                ])
            );
        }

        return true;
    }

    private function createdBy(array $input = []): array
    {
        $user = auth()->user();

        if (!$user || !$user->id_juu_aktif) {
            throw new \RuntimeException('JUU aktif pengguna tidak ditemukan.');
        }

        $idJuuAktif = $user->id_juu_aktif;

        $input['created_by'] = $idJuuAktif;
        $input['updated_by'] = $idJuuAktif;

        return $input;
    }
}
