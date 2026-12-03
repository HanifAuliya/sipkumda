<?php

use App\Livewire\V2\PengaturanPerangkatDaerah;
use App\Models\PerangkatDaerah;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
});

it('menu Perangkat Daerah hanya untuk Admin', function () {
    $pd = tap(User::factory()->create())->assignRole('Perangkat Daerah');
    $verifikator = tap(User::factory()->create())->assignRole('Verifikator');

    $this->actingAs($pd)->get(route('perangkat-daerah'))->assertForbidden();
    $this->actingAs($verifikator)->get(route('perangkat-daerah'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('perangkat-daerah'))
        ->assertOk()->assertSee('Tambah Perangkat Daerah');
});

it('menambah, menolak nama ganda, dan mengubah nama', function () {
    PerangkatDaerah::create(['nama_perangkat_daerah' => 'Dinas Kesehatan']);

    $halaman = Livewire::actingAs($this->admin)->test(PengaturanPerangkatDaerah::class)
        ->call('tambah')
        ->call('simpan')->assertHasErrors('nama')
        // Spasi berlebih dirapikan, jadi nama yang sama tetap ditolak.
        ->set('nama', '  Dinas   Kesehatan ')->call('simpan')->assertHasErrors('nama')
        ->set('nama', 'Dinas Perhubungan')->call('simpan')->assertHasNoErrors()
        ->assertSee('Dinas Perhubungan');

    $baru = PerangkatDaerah::where('nama_perangkat_daerah', 'Dinas Perhubungan')->firstOrFail();

    $halaman->call('ubah', $baru->id)->assertSet('nama', 'Dinas Perhubungan')
        // Menyimpan tanpa mengganti nama tidak dianggap ganda dengan dirinya sendiri.
        ->call('simpan')->assertHasNoErrors()
        ->call('ubah', $baru->id)->set('nama', 'Dinas Perhubungan dan Kominfo')->call('simpan')->assertHasNoErrors();

    expect($baru->fresh()->nama_perangkat_daerah)->toBe('Dinas Perhubungan dan Kominfo');
});

it('hanya menghapus Perangkat Daerah yang belum dipakai', function () {
    $dipakai = PerangkatDaerah::create(['nama_perangkat_daerah' => 'Dinas Dipakai']);
    $kosong = PerangkatDaerah::create(['nama_perangkat_daerah' => 'Dinas Kosong']);
    User::factory()->create(['perangkat_daerah_id' => $dipakai->id]);

    Livewire::actingAs($this->admin)->test(PengaturanPerangkatDaerah::class)
        ->assertSee('1 pengguna')
        ->assertSee('Belum dipakai')
        ->call('hapus', $dipakai->id)
        ->call('hapus', $kosong->id);

    expect(PerangkatDaerah::find($dipakai->id))->not->toBeNull()
        ->and(PerangkatDaerah::find($kosong->id))->toBeNull();
});

it('mengunduh daftar sebagai Excel yang bisa diimpor lagi', function () {
    PerangkatDaerah::create(['nama_perangkat_daerah' => 'Dinas Kesehatan']);

    $unduh = Livewire::actingAs($this->admin)->test(PengaturanPerangkatDaerah::class)->call('unduhExcel');
    $unduh->assertFileDownloaded('Perangkat Daerah ' . now()->format('Y-m-d') . '.xlsx');

    $lembar = (new App\Exports\PerangkatDaerahExport())->collection()->all();
    // Urut nama, dengan jumlah penggunanya (akun Admin uji juga punya Perangkat Daerah).
    expect($lembar)->toHaveCount(PerangkatDaerah::count())
        ->and(collect($lembar)->firstWhere(1, 'Dinas Kesehatan'))->toBe([array_search('Dinas Kesehatan', PerangkatDaerah::orderBy('nama_perangkat_daerah')->pluck('nama_perangkat_daerah')->all()) + 1, 'Dinas Kesehatan', 0]);
});

/** File Excel sementara dari baris-baris. */
function excelPd(array $baris, string $nama = 'pd.xlsx'): Illuminate\Http\UploadedFile
{
    $buku = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $buku->getActiveSheet()->fromArray($baris, null, 'A1', true);
    $berkas = tempnam(sys_get_temp_dir(), 'pd') . '.xlsx';
    PhpOffice\PhpSpreadsheet\IOFactory::createWriter($buku, 'Xlsx')->save($berkas);

    return Illuminate\Http\UploadedFile::fake()->createWithContent($nama, file_get_contents($berkas));
}

it('impor Excel hanya menambah nama baru: yang sudah ada, ganda, atau kosong dilewati, dan tidak ada yang diubah', function () {
    PerangkatDaerah::create(['nama_perangkat_daerah' => 'Dinas Kesehatan']);
    $awal = PerangkatDaerah::count();

    $halaman = Livewire::actingAs($this->admin)->test(PengaturanPerangkatDaerah::class)
        ->call('bukaImpor')
        ->set('fileImpor', excelPd([
            ['No', 'Nama Perangkat Daerah', 'Jumlah Pengguna'],
            [1, 'dinas   kesehatan', 3],
            [2, ' Dinas Perhubungan ', 0],
            [3, 'Badan Pendapatan Daerah', null],
            [4, 'DINAS PERHUBUNGAN', null],
            [5, '', null],
            [6, 'AB', null],
        ]))
        ->call('bacaImpor')->assertHasNoErrors()
        ->assertSet('imporBaru', ['Dinas Perhubungan', 'Badan Pendapatan Daerah'])
        ->assertSet('imporLewat', ['ada' => 1, 'ganda' => 1, 'tidakSah' => ['AB']])
        ->assertSee('2 Perangkat Daerah baru akan ditambahkan');

    // Belum tersimpan sebelum dikonfirmasi.
    expect(PerangkatDaerah::count())->toBe($awal);

    // Sementara itu ada yang menambahkan salah satunya dengan tangan: tidak menjadi ganda.
    PerangkatDaerah::create(['nama_perangkat_daerah' => 'Dinas Perhubungan']);
    $halaman->call('simpanImpor');

    expect(PerangkatDaerah::count())->toBe($awal + 2)
        ->and(PerangkatDaerah::where('nama_perangkat_daerah', 'Dinas Perhubungan')->count())->toBe(1)
        ->and(PerangkatDaerah::where('nama_perangkat_daerah', 'Badan Pendapatan Daerah')->exists())->toBeTrue()
        ->and(PerangkatDaerah::where('nama_perangkat_daerah', 'Dinas Kesehatan')->exists())->toBeTrue();

    // Tanpa judul kolom: kolom nomor dilewati, nama diambil dari kolom tulisan pertama.
    Livewire::actingAs($this->admin)->test(PengaturanPerangkatDaerah::class)
        ->set('fileImpor', excelPd([[1, 'Inspektorat'], [2, 'Dinas Sosial']]))
        ->call('bacaImpor')->assertSet('imporBaru', ['Inspektorat', 'Dinas Sosial']);

    // Bukan Excel.
    Livewire::actingAs($this->admin)->test(PengaturanPerangkatDaerah::class)
        ->set('fileImpor', Illuminate\Http\UploadedFile::fake()->createWithContent('pd.xlsx', 'bukan excel'))
        ->call('bacaImpor')->assertHasErrors('fileImpor');
});
