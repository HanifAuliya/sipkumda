<?php

namespace App\Support;

use App\Models\Naskah;
use App\Models\NaskahBaris;
use App\Models\Pengaturan;
use Illuminate\Support\Collection;

/**
 * Susunan matriks per jenis produk hukum dan penomoran otomatisnya.
 * Peraturan Bupati memakai BAB/Pasal; Keputusan Bupati memakai KESATU, KEDUA, dst.
 */
class TemplateNaskah
{
    public const BAGIAN = [
        'judul' => 'Judul',
        'menimbang' => 'Konsiderans Menimbang',
        'mengingat' => 'Dasar Hukum Mengingat',
        'memperhatikan' => 'Memperhatikan',
        'diktum' => 'Diktum',
        'batang_tubuh' => 'Batang Tubuh',
        'penutup' => 'Penutup',
        'lampiran' => 'Lampiran',
    ];

    /** Tuntunan singkat untuk Perangkat Daerah saat menyusun tiap bagian. */
    public const PETUNJUK = [
        'judul' => 'Judul mengikuti judul pengajuan; ubah lewat tombol Ubah Judul supaya bunyi Menetapkan ikut sama. Nomor dan tahun dikosongkan, karena diisi saat penetapan.',
        'menimbang' => 'Satu baris untuk satu pertimbangan, diawali "bahwa". Huruf a, b, c dibuat otomatis.',
        'mengingat' => 'Satu baris untuk satu peraturan, dari yang tertinggi. Nomor urut dibuat otomatis.',
        'memperhatikan' => 'Opsional. Satu baris untuk satu hal yang diperhatikan, misalnya surat rekomendasi atau berita acara. Nomor urut dibuat otomatis; bila hanya satu, ditulis tanpa nomor.',
        'diktum' => 'Isi bagian yang ditetapkan. Pada Keputusan Bupati, KESATU, KEDUA, dan seterusnya dibuat otomatis; rincian a., b. ditulis per baris di dalam diktumnya.',
        'batang_tubuh' => 'Satu baris untuk satu BAB atau Pasal. Ayat dan butir ditulis di dalam isi pasalnya.',
        'penutup' => 'Nama pejabat diambil dari Pengaturan. Tanggal dan nomor dikosongkan untuk tanda tangan basah.',
        'lampiran' => 'Opsional. Lembar bebas seperti Word: tulis sendiri judul LAMPIRAN, isi, dan tanda tangannya, atau ambil dari file Word/PDF. Dicetak di halaman baru sesudah isi naskah.',
    ];

    private const DIKTUM = [
        'KESATU', 'KEDUA', 'KETIGA', 'KEEMPAT', 'KELIMA', 'KEENAM', 'KETUJUH', 'KEDELAPAN', 'KESEMBILAN', 'KESEPULUH',
        'KESEBELAS', 'KEDUA BELAS', 'KETIGA BELAS', 'KEEMPAT BELAS', 'KELIMA BELAS',
    ];

    /**
     * Bagian yang dipakai suatu jenis, berurutan. Memperhatikan hanya ada pada Keputusan Bupati
     * dan bersifat opsional: tidak ada di kerangka, ditambahkan lewat tombol di panel bagian.
     */
    public static function bagian(string $jenis): array
    {
        return $jenis === 'Keputusan Bupati'
            ? array_diff_key(self::BAGIAN, ['batang_tubuh' => true])
            : array_diff_key(self::BAGIAN, ['memperhatikan' => true]);
    }

    /** Baris awal untuk naskah yang diketik langsung tanpa unggah Word. */
    public static function kerangka(string $jenis, string $tentang): array
    {
        $tentang = mb_strtoupper($tentang);
        $penutup = self::penutup($jenis);

        if ($jenis === 'Keputusan Bupati') {
            return [
                // Nomor Keputusan: kode klasifikasi/nomor urut/kode unit/TAHUN, misalnya 412/44/412.31/TAHUN 2025.
                ['bagian' => 'judul', 'label' => null, 'teks' => "KEPUTUSAN BUPATI HULU SUNGAI TENGAH\nNOMOR .../.../.../TAHUN ...\nTENTANG\n{$tentang}"],
                ['bagian' => 'menimbang', 'label' => null, 'teks' => 'bahwa ...'],
                ['bagian' => 'mengingat', 'label' => null, 'teks' => ''],
                ['bagian' => 'diktum', 'label' => null, 'teks' => ''],
                ['bagian' => 'diktum', 'label' => null, 'teks' => 'Keputusan Bupati ini mulai berlaku pada tanggal ditetapkan.'],
                ['bagian' => 'penutup', 'label' => null, 'teks' => $penutup],
                ['bagian' => 'lampiran', 'label' => null, 'teks' => ''],
            ];
        }

        return [
            ['bagian' => 'judul', 'label' => null, 'teks' => "PERATURAN BUPATI HULU SUNGAI TENGAH\nNOMOR ... TAHUN ...\nTENTANG\n{$tentang}"],
            ['bagian' => 'menimbang', 'label' => null, 'teks' => 'bahwa ...'],
            ['bagian' => 'mengingat', 'label' => null, 'teks' => ''],
            ['bagian' => 'diktum', 'label' => null, 'teks' => "MEMUTUSKAN:\nMenetapkan: PERATURAN BUPATI TENTANG {$tentang}."],
            ['bagian' => 'batang_tubuh', 'label' => 'BAB I', 'teks' => 'KETENTUAN UMUM'],
            ['bagian' => 'batang_tubuh', 'label' => 'Pasal 1', 'teks' => ''],
            ['bagian' => 'batang_tubuh', 'label' => 'BAB II', 'teks' => 'KETENTUAN PENUTUP'],
            ['bagian' => 'batang_tubuh', 'label' => 'Pasal 2', 'teks' => "Peraturan Bupati ini mulai berlaku pada tanggal diundangkan.\nAgar setiap orang mengetahuinya, memerintahkan pengundangan Peraturan Bupati ini dengan penempatannya dalam Berita Daerah Kabupaten Hulu Sungai Tengah."],
            ['bagian' => 'penutup', 'label' => null, 'teks' => $penutup],
            ['bagian' => 'lampiran', 'label' => null, 'teks' => ''],
        ];
    }

    /**
     * Judul baku rancangan: jenis dan nomor kosong dari template, lalu judul pengajuan. Nomor diberikan saat penetapan,
     * jadi nomor dari file Word (sering naskah lama, kadang rusak hasil konversi PDF) tidak dipakai.
     */
    public static function judulBaku(string $jenis, string $tentang): string
    {
        return self::judulDenganTentang(self::kerangka($jenis, $tentang)[0]['teks'], $tentang);
    }

    /** Judul dengan bagian sesudah "TENTANG" diganti judul pengajuan (huruf kapital). */
    public static function judulDenganTentang(string $judul, string $tentang): string
    {
        $tentang = PemeriksaIsian::judulKapital($tentang);
        $baris = preg_split('/\R/u', trim($judul));
        $i = collect($baris)->search(fn ($l) => preg_match('/^\s*TENTANG\s*$/iu', $l));

        if ($i === false) {
            return trim($judul) === '' ? "TENTANG\n{$tentang}" : trim($judul) . "\nTENTANG\n{$tentang}";
        }

        return implode("\n", [...array_slice($baris, 0, $i + 1), $tentang]);
    }

    /**
     * Diktum Peraturan Bupati dengan "Menetapkan: PERATURAN BUPATI TENTANG ..." mengikuti judul pengajuan.
     * Bila belum ada baris Menetapkan, ditambahkan di awal. Keputusan Bupati tidak memakai baris ini.
     */
    public static function diktumDenganTentang(string $diktum, string $tentang): string
    {
        $menetapkan = 'Menetapkan: PERATURAN BUPATI TENTANG ' . PemeriksaIsian::judulKapital($tentang) . '.';
        $baris = preg_split('/\R/u', trim($diktum));
        $i = collect($baris)->search(fn ($l) => preg_match('/^\s*menetapkan\s*:/iu', $l));

        if ($i !== false) {
            $baris[$i] = $menetapkan;

            return implode("\n", $baris);
        }

        $baris = array_values(array_filter($baris, fn ($l) => trim($l) !== ''));
        $j = collect($baris)->search(fn ($l) => preg_match('/^\s*MEMUTUSKAN\s*:?\s*$/iu', $l));

        if ($j === false) {
            return implode("\n", ['MEMUTUSKAN:', $menetapkan, ...$baris]);
        }

        array_splice($baris, $j + 1, 0, [$menetapkan]);

        return implode("\n", $baris);
    }

    /**
     * Baris hasil baca Word diselaraskan dengan judul pengajuan: judul (lihat judulBaku) dan "Menetapkan"
     * Peraturan Bupati memakai Tentang dari formulir, supaya judul hanya diketik sekali.
     */
    public static function selaraskanJudul(array $baris, string $jenis, string $tentang): array
    {
        $diktumPertama = true;

        foreach ($baris as &$b) {
            if ($b['bagian'] === 'judul') {
                $b['teks'] = self::judulBaku($jenis, $tentang);
            } elseif ($b['bagian'] === 'diktum' && $jenis === 'Peraturan Bupati' && $diktumPertama) {
                $b['teks'] = self::diktumDenganTentang((string) $b['teks'], $tentang);
                $diktumPertama = false;
            }
        }

        return $baris;
    }

    /**
     * Teks penutup dengan nama pejabat dari Pengaturan. Tanggal dan nomor dikosongkan,
     * karena diisi saat penandatanganan basah.
     */
    public static function penutup(string $jenis): string
    {
        $titik = '.......................';
        $bupati = Pengaturan::ambil(Pengaturan::NAMA_BUPATI, $titik);

        // Tempat penetapan diatur di menu Format Dokumen; berlaku untuk naskah yang dibuat sesudahnya.
        $tempat = FormatDokumen::naskah($jenis)['penutup']['tempat'];
        $ditetapkan = "Ditetapkan di {$tempat}\npada tanggal ...\n\nBUPATI HULU SUNGAI TENGAH,\n\n\n\n{$bupati}";

        if ($jenis === 'Keputusan Bupati') {
            return $ditetapkan;
        }

        $sekda = Pengaturan::ambil(Pengaturan::NAMA_SEKDA, $titik);

        return "{$ditetapkan}\n\nDiundangkan di {$tempat}\npada tanggal ...\n\nSEKRETARIS DAERAH\nKABUPATEN HULU SUNGAI TENGAH,\n\n\n\n{$sekda}"
            . "\n\nBERITA DAERAH KABUPATEN HULU SUNGAI TENGAH TAHUN ... NOMOR ...";
    }

    /**
     * Mengganti penutup hasil pembacaan Word: nama pejabat di file bisa sudah usang.
     *
     * @param  array<int, array{bagian: string, label: ?string, teks: ?string}>  $baris
     */
    public static function denganPenutup(array $baris, string $jenis): array
    {
        $baru = ['bagian' => 'penutup', 'label' => null, 'teks' => self::penutup($jenis)];
        $hasil = array_values(array_filter($baris, fn ($b) => $b['bagian'] !== 'penutup'));

        // Penutup berada tepat sebelum baris Lampiran.
        $posisi = array_search('lampiran', array_column($hasil, 'bagian'), true);
        array_splice($hasil, $posisi === false ? count($hasil) : $posisi, 0, [$baru]);

        return $hasil;
    }

    /**
     * Penanda tiap baris: a./b. pada Menimbang, 1./2. pada Mengingat dan Memperhatikan, KESATU/KEDUA pada
     * diktum SK, Lampiran I/II bila lampirannya lebih dari satu, sisanya label yang ditulis pengguna (BAB I, Pasal 5).
     * Baris dihapus tidak ikut dihitung; lampiran yang masih kosong juga tidak, karena tidak dicetak.
     * Pertimbangan atau hal yang diperhatikan yang hanya satu ditulis tanpa nomor, seperti pada produk hukum yang terbit.
     *
     * @param  Collection<int, NaskahBaris>  $baris  urut menurut kolom urutan
     * @return array<int, string|null> id baris => penanda
     */
    public static function penanda(Naskah $naskah, Collection $baris): array
    {
        $hitung = ['menimbang' => 0, 'mengingat' => 0, 'memperhatikan' => 0, 'diktum' => 0, 'lampiran' => 0];
        $hasil = [];
        $hanyaSatu = fn (string $bagian) => $baris->filter(fn (NaskahBaris $b) => $b->bagian === $bagian && ! $b->terhapus())->count() === 1;
        $satuPertimbangan = $hanyaSatu('menimbang');
        $satuPerhatian = $hanyaSatu('memperhatikan');
        $lampiranTerisi = fn (NaskahBaris $b) => $b->bagian === 'lampiran' && ! $b->terhapus() && filled($b->teksAkhir());
        $banyakLampiran = $baris->filter($lampiranTerisi)->count() > 1;

        foreach ($baris as $item) {
            $hidup = ! $item->terhapus();

            $hasil[$item->id] = match (true) {
                ! $hidup => $item->label,
                $item->bagian === 'menimbang' && $satuPertimbangan => null,
                $item->bagian === 'menimbang' => self::huruf(++$hitung['menimbang']) . '.',
                $item->bagian === 'mengingat' => ++$hitung['mengingat'] . '.',
                $item->bagian === 'memperhatikan' && $satuPerhatian => null,
                $item->bagian === 'memperhatikan' => ++$hitung['memperhatikan'] . '.',
                $item->bagian === 'diktum' && $naskah->jenis === 'Keputusan Bupati' => self::DIKTUM[$hitung['diktum']++] ?? null,
                $item->bagian === 'lampiran' && filled($item->label) => $item->label,
                $item->bagian === 'lampiran' => $banyakLampiran && $lampiranTerisi($item) ? 'Lampiran ' . self::romawi(++$hitung['lampiran']) : null,
                default => $item->label,
            };
        }

        return $hasil;
    }

    private static function romawi(int $n): string
    {
        $hasil = '';

        foreach (['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $angka => $nilai) {
            for (; $n >= $nilai; $n -= $nilai) {
                $hasil .= $angka;
            }
        }

        return $hasil;
    }

    private static function huruf(int $urutan): string
    {
        return $urutan <= 26 ? chr(96 + $urutan) : chr(96 + (int) (($urutan - 1) / 26)) . chr(97 + ($urutan - 1) % 26);
    }
}
