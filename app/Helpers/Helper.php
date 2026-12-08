<?php

namespace App\Helpers;

use App\Models\ELembur\PenerimaLembur;
use App\Models\EReimburse\PejabatPemeriksaReimburse;
use App\Models\ECuti\PenerimaCuti;
use App\Models\ELPD\PenerimaLPD;

trait Helper
{
    /**
     * Mengubah nama Jabatan Unit.
     */
    protected function convertNamaJabatanUnit($ju, $bahasa = BAHASA_INDONESIA)
    {
        $jabatan = $ju->jabatan ?? null;
        $unit = $ju->unit ?? null;

        $namaJabatan = $bahasa == BAHASA_INDONESIA
            ? ($jabatan->nama ?? '')
            : ($jabatan->nama_en ?? $jabatan->nama ?? '');

        if ($ju->is_nama_jabatan_unit ?? false) {
            $namaUnit = $unit->nama ?? '';

            if ($bahasa != BAHASA_INDONESIA && !empty($jabatan->nama_en)) {
                return trim($jabatan->nama_en . ' of ' . $namaUnit);
            }

            return trim($namaJabatan . ' ' . $namaUnit);
        }

        return trim($namaJabatan);
    }

    /**
     * Mengubah nama pejabat berdasarkan Jabatan Unit User.
     */
    protected function convertNamaPejabat($juu, $bahasa = BAHASA_INDONESIA)
    {
        $jabatanUnit = $juu->jabatan_unit ?? null;
        $jabatan = $jabatanUnit->jabatan ?? null;
        $unit = $jabatanUnit->unit ?? null;
        $unitKhusus = $juu->unit_khusus ?? null;

        $namaJabatan = $bahasa == BAHASA_INDONESIA
            ? ($jabatan->nama ?? '')
            : ($jabatan->nama_en ?? $jabatan->nama ?? '');

        if (!empty($juu->id_unit_khusus)) {
            $namaUnit = $unitKhusus->nama ?? '';

            $nama = trim($namaJabatan . ' ' . $namaUnit);
        } elseif ($jabatanUnit->is_nama_jabatan_unit ?? false) {
            $namaUnit = $unit->nama ?? '';

            if ($bahasa != BAHASA_INDONESIA && !empty($jabatan->nama_en)) {
                $nama = trim($jabatan->nama_en . ' ' . $namaUnit);
            } else {
                $nama = trim($namaJabatan . ' ' . $namaUnit);
            }
        } else {
            $nama = trim($namaJabatan);
        }

        if (($juu->id_jenis_juu ?? null) == JENIS_JKU_DELEGASI) {
            $nama = 'Kuasa - ' . $nama;
        }

        return $nama;
    }

    /**
     * Mengubah nama tampilan pejabat.
     */
    protected function convertNamaTampilanPejabat($juu, $bahasa = BAHASA_INDONESIA)
    {
        $jabatanUnit = $juu->jabatan_unit ?? null;
        $jabatan = $jabatanUnit->jabatan ?? null;
        $unit = $jabatanUnit->unit ?? null;

        $namaJabatan = $bahasa == BAHASA_INDONESIA
            ? ($jabatan->nama ?? '')
            : ($jabatan->nama_en ?? $jabatan->nama ?? '');

        if ($jabatanUnit->is_nama_jabatan_unit ?? false) {
            $namaUnit = $unit->tampilan
                ?? $unit->nama
                ?? '';

            if ($bahasa != BAHASA_INDONESIA && !empty($jabatan->nama_en)) {
                $nama = trim($jabatan->nama_en . ' of ' . $namaUnit);
            } else {
                $nama = trim($namaJabatan . ' ' . $namaUnit);
            }
        } else {
            $nama = trim($namaJabatan);
        }

        if (($juu->id_jenis_juu ?? null) == JENIS_JKU_DELEGASI) {
            $nama = 'Kuasa - ' . $nama;
        }

        return $nama;
    }

    /**
     * Mengubah timestamp menjadi format tanggal dan waktu Indonesia.
     */
    protected function convertToIndonesiaTime($date)
    {
        if (empty($date)) {
            return null;
        }

        $timestamp = is_numeric($date) ? (int) $date : strtotime($date);

        if ($timestamp === false) {
            return null;
        }

        $tanggal = date('j', $timestamp);
        $bulan = date('n', $timestamp);
        $tahun = date('Y', $timestamp);
        $pukul = date('H:i', $timestamp);

        return $tanggal . ' ' . NAMA_BULAN[$bulan] . ' ' . $tahun . ' ' . $pukul;
    }

    /**
     * Mengubah timestamp menjadi format tanggal Indonesia.
     */
    protected function convertToIndonesiaDate($date)
    {
        if (empty($date)) {
            return null;
        }

        $timestamp = is_numeric($date) ? (int) $date : strtotime($date);

        if ($timestamp === false) {
            return null;
        }

        $tanggal = date('j', $timestamp);
        $bulan = date('n', $timestamp);
        $tahun = date('Y', $timestamp);

        return $tanggal . ' ' . NAMA_BULAN[$bulan] . ' ' . $tahun;
    }

    /**
     * Mengubah timestamp menjadi format tanggal Inggris.
     */
    protected function convertToEnglishDate($date)
    {
        if (empty($date)) {
            return null;
        }

        $timestamp = is_numeric($date) ? (int) $date : strtotime($date);

        if ($timestamp === false) {
            return null;
        }

        $tanggal = date('j', $timestamp);
        $bulan = date('F', $timestamp);
        $tahun = date('Y', $timestamp);

        return $bulan . ' ' . $tanggal . ', ' . $tahun;
    }

    /**
     * Mengecek apakah JUU terdaftar dalam grup HRD.
     */
    protected function cekGrupHRD($id_juu = null)
    {
        if (empty($id_juu)) {
            return false;
        }

        return PenerimaLembur::where('id_juu', $id_juu)->exists()
            || PejabatPemeriksaReimburse::where('id_juu', $id_juu)->exists()
            || PenerimaCuti::where('id_juu', $id_juu)->exists()
            || PenerimaLPD::where('id_juu', $id_juu)->exists();
    }
}
