<?php

use App\Enums\TahapNaskah;
use App\Models\Naskah;
use App\Models\NaskahBaris;
use App\Support\TemplateNaskah;
use Illuminate\Database\Migrations\Migration;

/**
 * Judul draf yang terlanjur memuat nomor dari file Word (kadang rusak hasil konversi PDF ke Word) memakai judul baku:
 * nomor kosong dari template ditambah judul pengajuan. Hanya draf, karena rumusan awal yang sudah diajukan beku;
 * sesudahnya dirapikan lewat Ubah Judul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Naskah::where('tahap', TahapNaskah::Draf)->each(function (Naskah $naskah) {
            $judul = NaskahBaris::where('naskah_id', $naskah->id)->where('bagian', 'judul')->first();
            $baku = TemplateNaskah::judulBaku($naskah->jenis, $naskah->tentang);

            if ($judul && $judul->rumusan_awal !== $baku) {
                $judul->rumusan_awal = $baku;
                $judul->save();
            }
        });
    }

    public function down(): void
    {
        // Nomor lama tidak disimpan, jadi tidak bisa dikembalikan.
    }
};
