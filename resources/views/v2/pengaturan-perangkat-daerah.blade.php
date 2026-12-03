<div class="mx-auto max-w-4xl">
    <x-ui.page-header title="Perangkat Daerah" description="Daftar instansi yang bisa dipilih pada akun pengguna dan dokumen." icon="building" :back="route('dashboard')">
        <x-slot:actions>
            <x-ui.button variant="outline" icon="file-earmark-spreadsheet" wire:click="unduhExcel" loading="unduhExcel" title="Seluruh daftar; bisa dipakai sebagai contoh untuk impor">Unduh Excel</x-ui.button>
            <x-ui.button variant="outline" icon="upload" wire:click="bukaImpor" loading="bukaImpor">Impor Excel</x-ui.button>
            <x-ui.button icon="plus-lg" wire:click="tambah" loading="tambah">Tambah Perangkat Daerah</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :title="$total . ' Perangkat Daerah'">
        <x-ui.list-toolbar placeholder="Cari nama Perangkat Daerah..." :options="[10, 20, 50]" />

        <x-ui.table>
            <x-slot:head>
                <th>Nama</th>
                <th class="max-sm:hidden">Dipakai oleh</th>
                <th class="text-right">Aksi</th>
            </x-slot:head>

            @forelse ($halaman as $perangkat)
                @php $dipakai = $pemakaian[$perangkat->id] ?? null; @endphp
                <tr wire:key="pd-{{ $perangkat->id }}">
                    <td>
                        <p class="sel-utama">{{ $perangkat->nama_perangkat_daerah }}</p>
                        <p class="sel-kedua mt-1 sm:hidden">{{ $dipakai ?? 'Belum dipakai' }}</p>
                    </td>
                    <td class="sel-kedua max-sm:hidden">{{ $dipakai ?? 'Belum dipakai' }}</td>
                    <td>
                        <div class="flex justify-end gap-2">
                            <x-ui.button size="sm" variant="outline" icon="pencil" wire:click="ubah({{ $perangkat->id }})" loading="ubah({{ $perangkat->id }})">Ubah</x-ui.button>
                            @if ($dipakai)
                                {{-- Yang sudah dipakai tidak bisa dihapus, supaya pengguna dan dokumennya tidak kehilangan instansi. --}}
                                <span title="Sudah dipakai, jadi hanya bisa diubah namanya">
                                    <x-ui.button size="sm" variant="outline-danger" icon="trash" disabled>Hapus</x-ui.button>
                                </span>
                            @else
                                <x-ui.button size="sm" variant="outline-danger" icon="trash" wire:click="hapus({{ $perangkat->id }})" loading="hapus({{ $perangkat->id }})"
                                    wire:confirm="Hapus {{ $perangkat->nama_perangkat_daerah }}? Tindakan ini tidak bisa dibatalkan.">Hapus</x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <x-ui.empty-row colspan="3" icon="building" :message="$search !== '' ? 'Tidak ada Perangkat Daerah yang cocok dengan pencarian.' : 'Belum ada Perangkat Daerah.'">
                    <x-ui.reset-filter :aktif="$search !== ''" :nilai="['search' => '']" />
                </x-ui.empty-row>
            @endforelse
        </x-ui.table>

        <div class="mt-5">{{ $halaman->links() }}</div>
    </x-ui.card>

    <x-ui.modal id="modalImporPerangkatDaerah" title="Impor Perangkat Daerah dari Excel" size="lg">
        @if (! $imporDibaca)
            <form wire:submit="bacaImpor" id="formImporPerangkatDaerah" class="space-y-3">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Nama diambil dari kolom <strong>Nama Perangkat Daerah</strong> (atau kolom pertama yang berisi nama). Yang sudah ada dilewati,
                    jadi file hasil <strong>Unduh Excel</strong> cukup ditambah baris baru di bawahnya. Tidak ada yang diubah atau dihapus.
                </p>
                <x-form.field label="File Excel" for="fileImpor" error="fileImpor" required hint="Format .xlsx, .xls, atau .csv, paling besar 2 MB.">
                    <input id="fileImpor" type="file" wire:model="fileImpor" accept=".xlsx,.xls,.csv"
                        class="block min-h-10 w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold dark:file:bg-navy-800 dark:file:text-slate-200">
                </x-form.field>
            </form>
        @else
            <div class="space-y-3 text-sm">
                <p class="font-semibold text-navy-900 dark:text-white">{{ count($imporBaru) ? count($imporBaru) . ' Perangkat Daerah baru akan ditambahkan:' : 'Tidak ada Perangkat Daerah baru di file ini.' }}</p>
                @if ($imporBaru)
                    <ol class="max-h-64 list-decimal space-y-0.5 overflow-y-auto rounded-lg bg-slate-50 py-2 pr-3 pl-9 dark:bg-navy-800/60">
                        @foreach ($imporBaru as $namaBaru)
                            <li wire:key="impor-{{ $loop->index }}">{{ $namaBaru }}</li>
                        @endforeach
                    </ol>
                @endif
                @if ($imporLewat['ada'] || $imporLewat['ganda'] || $imporLewat['tidakSah'])
                    <p class="text-slate-500 dark:text-slate-400">
                        Dilewati: {{ collect([$imporLewat['ada'] ? $imporLewat['ada'] . ' sudah ada' : null, $imporLewat['ganda'] ? $imporLewat['ganda'] . ' tertulis dua kali' : null, $imporLewat['tidakSah'] ? count($imporLewat['tidakSah']) . ' terlalu pendek atau panjang (' . implode(', ', array_slice($imporLewat['tidakSah'], 0, 3)) . ')' : null])->filter()->implode(', ') }}.
                    </p>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="close()">Batal</x-ui.button>
            @if (! $imporDibaca)
                <x-ui.button type="submit" form="formImporPerangkatDaerah" icon="search" loading="bacaImpor" wire:loading.attr="disabled" wire:target="fileImpor">Baca File</x-ui.button>
            @elseif ($imporBaru)
                <x-ui.button icon="check2" wire:click="simpanImpor" loading="simpanImpor">Tambahkan {{ count($imporBaru) }} Perangkat Daerah</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal id="modalPerangkatDaerah" :title="$idDiubah ? 'Ubah Nama Perangkat Daerah' : 'Tambah Perangkat Daerah'" size="lg">
        <form wire:submit="simpan" id="formPerangkatDaerah">
            <x-form.field label="Nama Perangkat Daerah" for="namaPerangkatDaerah" error="nama" required
                :hint="$idDiubah ? 'Nama baru langsung tampil pada pengguna, naskah, dan dokumen yang memakai Perangkat Daerah ini.' : 'Tulis nama lengkap tanpa singkatan, misalnya Dinas Kesehatan.'">
                <x-form.input id="namaPerangkatDaerah" wire:model="nama" maxlength="255" placeholder="Contoh: Dinas Kesehatan" autocomplete="off" />
            </x-form.field>
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="close()">Batal</x-ui.button>
            <x-ui.button type="submit" form="formPerangkatDaerah" icon="check2" loading="simpan">{{ $idDiubah ? 'Simpan Nama' : 'Tambah' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
