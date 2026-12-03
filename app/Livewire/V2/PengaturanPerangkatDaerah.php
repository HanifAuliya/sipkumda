<?php

namespace App\Livewire\V2;

use App\Exports\PerangkatDaerahExport;
use App\Models\PerangkatDaerah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Daftar Perangkat Daerah: menambah instansi baru, membetulkan namanya, dan menghapus yang belum dipakai.
 * Nama di sini muncul di pilihan pengguna, kartu naskah, tujuan nota dinas, dan dokumentasi.
 * Daftarnya bisa diunduh sebagai Excel, dan nama baru bisa ditambahkan sekaligus dari Excel.
 */
#[Layout('layouts.app')]
#[Title('Perangkat Daerah')]
class PengaturanPerangkatDaerah extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public int $perPage = 10;

    /** null = menambah; selain itu id yang sedang diubah namanya. */
    public ?int $idDiubah = null;

    public string $nama = '';

    /** File Excel yang diimpor, dan hasil bacanya sebelum disimpan. */
    public $fileImpor;

    /** @var list<string> nama yang belum ada dan akan ditambahkan */
    public array $imporBaru = [];

    /** @var array{ada: int, ganda: int, tidakSah: list<string>} */
    public array $imporLewat = ['ada' => 0, 'ganda' => 0, 'tidakSah' => []];

    public bool $imporDibaca = false;

    public function updated(string $properti): void
    {
        if (in_array($properti, ['search', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function tambah(): void
    {
        $this->reset('idDiubah', 'nama');
        $this->resetValidation();
        $this->dispatch('openModal', 'modalPerangkatDaerah');
    }

    public function ubah(int $id): void
    {
        $perangkat = PerangkatDaerah::findOrFail($id);

        $this->idDiubah = $perangkat->id;
        $this->nama = $perangkat->nama_perangkat_daerah;
        $this->resetValidation();
        $this->dispatch('openModal', 'modalPerangkatDaerah');
    }

    public function simpan(): void
    {
        // Spasi berlebih dirapikan dulu, supaya "Dinas  Kesehatan" tidak lolos sebagai nama baru.
        $this->nama = trim(preg_replace('/\s+/u', ' ', $this->nama));

        $this->validate([
            'nama' => ['required', 'string', 'min:3', 'max:255', Rule::unique('perangkat_daerah', 'nama_perangkat_daerah')->ignore($this->idDiubah)],
        ], [
            'nama.unique' => 'Perangkat Daerah dengan nama ini sudah ada.',
        ], [
            'nama' => 'nama Perangkat Daerah',
        ]);

        if ($this->idDiubah) {
            PerangkatDaerah::findOrFail($this->idDiubah)->update(['nama_perangkat_daerah' => $this->nama]);
            $pesan = 'Nama Perangkat Daerah diperbarui.';
        } else {
            PerangkatDaerah::create(['nama_perangkat_daerah' => $this->nama]);
            $pesan = "{$this->nama} ditambahkan.";
        }

        $this->reset('idDiubah', 'nama');
        $this->dispatch('closeModal', 'modalPerangkatDaerah');
        $this->dispatch('swal:toast', ['type' => 'success', 'message' => $pesan]);
    }

    public function unduhExcel()
    {
        return Excel::download(new PerangkatDaerahExport(), 'Perangkat Daerah ' . now()->format('Y-m-d') . '.xlsx');
    }

    public function bukaImpor(): void
    {
        $this->reset('fileImpor', 'imporBaru', 'imporLewat', 'imporDibaca');
        $this->resetValidation();
        $this->dispatch('openModal', 'modalImporPerangkatDaerah');
    }

    /**
     * Membaca nama dari Excel (atau CSV) tanpa menyimpan apa pun. Kolomnya yang berjudul "Nama"; bila tidak ada judul,
     * kolom pertama yang berisi tulisan (bukan nomor urut). Nama yang sudah ada, ganda, atau tidak sah dilewati.
     */
    public function bacaImpor(): void
    {
        $this->validate(['fileImpor' => 'required|file|mimes:xlsx,xls,csv,txt|max:2048'], [], ['fileImpor' => 'file Excel']);

        try {
            // Pembaca menurut jenis filenya: file .xlsx yang rusak jangan sampai terbaca sebagai teks CSV.
            $jenis = match (strtolower($this->fileImpor->getClientOriginalExtension())) {
                'xls' => 'Xls',
                'csv', 'txt' => 'Csv',
                default => 'Xlsx',
            };
            $pembaca = IOFactory::createReader($jenis);
            $pembaca->setReadDataOnly(true);
            $lembar = $pembaca->load($this->fileImpor->getRealPath())->getSheet(0)->toArray(null, true, false, false);
        } catch (Throwable) {
            $this->addError('fileImpor', 'File tidak bisa dibaca. Simpan sebagai .xlsx lalu coba lagi.');

            return;
        }

        $ada = PerangkatDaerah::pluck('nama_perangkat_daerah')->map(fn (string $n) => self::kunci($n))->flip();
        $terlihat = [];
        $this->imporBaru = [];
        $this->imporLewat = ['ada' => 0, 'ganda' => 0, 'tidakSah' => []];

        foreach (self::namaDariLembar($lembar) as $nama) {
            $kunci = self::kunci($nama);

            match (true) {
                mb_strlen($nama) < 3 || mb_strlen($nama) > 255 => $this->imporLewat['tidakSah'][] = Str::limit($nama, 60),
                isset($ada[$kunci]) => $this->imporLewat['ada']++,
                isset($terlihat[$kunci]) => $this->imporLewat['ganda']++,
                default => $this->imporBaru[] = $nama,
            };
            $terlihat[$kunci] = true;
        }

        $this->imporDibaca = true;
        $this->reset('fileImpor');
    }

    /** Menyimpan nama baru hasil bacaImpor(); diperiksa lagi, karena daftarnya bisa berubah sejak dibaca. */
    public function simpanImpor(): void
    {
        $ada = PerangkatDaerah::pluck('nama_perangkat_daerah')->map(fn (string $n) => self::kunci($n))->flip();
        $baru = collect($this->imporBaru)
            ->map(fn ($n) => self::rapikan((string) $n))
            ->filter(fn (string $n) => mb_strlen($n) >= 3 && mb_strlen($n) <= 255 && ! isset($ada[self::kunci($n)]))
            ->unique(fn (string $n) => self::kunci($n));

        DB::transaction(fn () => $baru->each(fn (string $n) => PerangkatDaerah::create(['nama_perangkat_daerah' => $n])));

        $this->reset('fileImpor', 'imporBaru', 'imporLewat', 'imporDibaca');
        $this->dispatch('closeModal', 'modalImporPerangkatDaerah');
        $this->dispatch('swal:toast', ['type' => 'success', 'message' => $baru->isEmpty() ? 'Tidak ada Perangkat Daerah baru.' : "{$baru->count()} Perangkat Daerah ditambahkan."]);
    }

    /** @return list<string> nama dari kolom yang dipilih, sudah dirapikan; baris kosong dilewati */
    private static function namaDariLembar(array $lembar): array
    {
        $teks = fn ($nilai) => self::rapikan(is_scalar($nilai) ? (string) $nilai : '');
        $judul = array_map($teks, $lembar[0] ?? []);
        $kolom = collect($judul)->search(fn (string $j) => preg_match('/\bnama\b|perangkat\s*daerah|instansi|opd|skpd/i', $j));
        $mulai = $kolom === false ? 0 : 1;

        if ($kolom === false) {
            // Tanpa judul: kolom pertama yang isinya kebanyakan tulisan, bukan angka.
            $lebar = max(array_map('count', $lembar ?: [[]]));
            $kolom = collect(range(0, max(0, $lebar - 1)))->first(function (int $k) use ($lembar, $teks) {
                $isi = array_filter(array_map(fn (array $baris) => $teks($baris[$k] ?? null), array_slice($lembar, 0, 50)), 'strlen');

                return $isi && count(array_filter($isi, fn (string $t) => ! is_numeric(rtrim($t, '.')))) > count($isi) / 2;
            }) ?? 0;
        }

        return array_values(array_filter(array_map(fn (array $baris) => $teks($baris[$kolom] ?? null), array_slice($lembar, $mulai)), 'strlen'));
    }

    private static function rapikan(string $nama): string
    {
        return trim(preg_replace('/\s+/u', ' ', $nama));
    }

    /** Pembanding nama: huruf besar-kecil dan spasi tidak dibedakan. */
    private static function kunci(string $nama): string
    {
        return mb_strtolower(self::rapikan($nama));
    }

    /** Hanya yang belum dipakai yang bisa dihapus; yang sudah punya pengguna atau dokumen cukup diubah namanya. */
    public function hapus(int $id): void
    {
        $perangkat = PerangkatDaerah::findOrFail($id);

        if ($alasan = $this->pemakaian([$id])[$id] ?? null) {
            $this->dispatch('swal:toast', ['type' => 'error', 'message' => "{$perangkat->nama_perangkat_daerah} tidak bisa dihapus karena sudah dipakai ({$alasan})."]);

            return;
        }

        $perangkat->delete();
        $this->dispatch('swal:toast', ['type' => 'success', 'message' => "{$perangkat->nama_perangkat_daerah} dihapus."]);
    }

    /** Keterangan pemakaian per id, mis. "3 pengguna, 2 dokumentasi". Id yang belum dipakai tidak ada di hasil. */
    private function pemakaian(array $ids): array
    {
        $hasil = [];

        foreach ([
            // Rancangan dan naskah terhubung lewat akun penggunanya, jadi cukup dua tabel ini yang diperiksa.
            'pengguna' => 'users',
            'dokumentasi' => 'dokumentasi_produk_hukum',
        ] as $label => $tabel) {
            $jumlah = DB::table($tabel)->whereIn('perangkat_daerah_id', $ids)
                ->selectRaw('perangkat_daerah_id, count(*) as jumlah')->groupBy('perangkat_daerah_id')
                ->pluck('jumlah', 'perangkat_daerah_id');

            foreach ($jumlah as $id => $n) {
                $hasil[$id][] = "{$n} {$label}";
            }
        }

        return array_map(fn (array $bagian) => implode(', ', $bagian), $hasil);
    }

    public function render()
    {
        $halaman = PerangkatDaerah::query()
            ->when($this->search !== '', fn ($q) => $q->where('nama_perangkat_daerah', 'like', "%{$this->search}%"))
            ->orderBy('nama_perangkat_daerah')
            ->paginate(max(5, min(50, $this->perPage)));

        return view('v2.pengaturan-perangkat-daerah', [
            'halaman' => $halaman,
            'pemakaian' => $this->pemakaian($halaman->pluck('id')->all()),
            'total' => PerangkatDaerah::count(),
        ]);
    }
}
