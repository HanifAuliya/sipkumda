@php
    use App\Models\NaskahBaris as B;
    use App\Services\AlurNaskah as A;

    $awal = (string) $baris->rumusan_awal;
    $sempurna = (string) $baris->rumusan_penyempurnaan;
    $status = $baris->status;
    // Lampiran (editor atau PDF) memakai halaman kertas; namanya dihitung sendiri karena bisa berubah saat diisi.
    $judul = $kertas['nama'] ?? ($penanda ?: App\Support\TemplateNaskah::BAGIAN[$baris->bagian]);
    $areaKertas = '-mx-5 bg-slate-100 px-3 py-5 sm:-mx-6 sm:px-5 dark:bg-navy-950';
    // Lampiran bisa sangat panjang: tombolnya menempel di bawah layar.
    $bilahBawah = 'sticky bottom-0 z-20 -mx-5 -mb-5 rounded-b-xl border-t border-slate-200 bg-white px-5 py-3 sm:-mx-6 sm:px-6 dark:border-navy-700 dark:bg-navy-900';
    $bisaDiatur = in_array($baris->bagian, B::BAGIAN_BERULANG, true);
    // Lampiran bisa ditambah (Lampiran I, II), tetapi lampiran terakhir tidak bisa dihapus.
    $bisaDitambah = in_array($baris->bagian, B::BAGIAN_BISA_DITAMBAH, true);
    $bisaDihapus = $bisaDiatur || $lampiranTambahan;
    $pasal = $baris->bagian === 'batang_tubuh';
    // Pasal dan lampiran memakai editor bernomor dan bertabel; lampiran biasanya berupa daftar dan tabel.
    $pakaiEditor = $pasal || $baris->bagian === 'lampiran';
    $gayaAwal = $pasal ? 'ayat' : 'angka';
    // Naskah tanpa lampiran: satu baris lampiran yang kosong. Tidak bisa dibuang (lampiran terakhir), jadi
    // ditetapkan lewat tombol "Tanpa Lampiran" supaya pemeriksaan bisa selesai.
    $lampiranKosong = $baris->bagian === 'lampiran' && ! $lampiranTambahan && $baris->sisipan();
    // PD hanya boleh membuang sisipannya sendiri yang belum diperiksa Peneliti.
    $bisaDibuang = ($mode === A::MODE_TELITI || ($mode === A::MODE_SESUAIKAN && ($sisipanSaya ?? false))) && $baris->sisipan() && ! $lampiranKosong;
    $bisaDiberiPenanda = $pasal && $baris->sisipan() && in_array($mode, [A::MODE_TELITI, A::MODE_KOREKSI, A::MODE_SESUAIKAN], true);
    // Baris yang baru disisipkan langsung siap diisi.
    $baruDisisipkan = $bisaDibuang && in_array($status, [B::DIUBAH, B::DISESUAIKAN], true) && $sempurna === '' && blank($baris->label);

    // Isi naskah memakai huruf yang sama dengan hasil cetak.
    $serif = "font-['Bookman_Old_Style',Georgia,'Times_New_Roman',serif] text-[0.9375rem] leading-relaxed";
    $bidang = 'w-full rounded-lg border-slate-200 bg-white text-sm shadow-xs focus:border-primary-400 focus:ring-3 focus:ring-primary-100 dark:border-navy-700 dark:bg-navy-950 dark:focus:border-primary-500 dark:focus:ring-primary-500/20';
    $kepalaSisi = 'flex min-h-9 flex-wrap items-center justify-between gap-x-3 px-4 py-1.5 text-sm font-semibold';
    $judulKolom = 'block text-sm font-semibold text-slate-500 dark:text-slate-400';
    $petunjukTabel = 'Enter membuat butir berikutnya, Tab dan Shift+Tab mengatur tingkat. Tabel dari Word atau Excel bisa langsung ditempel (Ctrl+V).';

    // Saat menyusun: alasan baris ini menghalangi Ajukan (sama dengan daftar di atas lembar kerja).
    $kurangSusun = null;
    // Lampiran yang dipilih berupa PDF wajib diunggah; lampiran editor boleh kosong (tanpa lampiran).
    if ($mode === A::MODE_SUSUN && $baris->berkas() && ! $baris->berkasLampiran($awal)) {
        $kurangSusun = 'PDF lampiran belum diunggah.';
    }
    if ($mode === A::MODE_SUSUN && $baris->bagian !== 'lampiran') {
        $cuplikanIsian = App\Support\PemeriksaIsian::cuplikanIsian($baris);
        $kurangSusun = match (true) {
            blank($awal) => 'Belum diisi.',
            $cuplikanIsian !== null => "Masih ada titik-titik isian: “{$cuplikanIsian}”. Ganti dengan isi sebenarnya.",
            default => null,
        };
    }
@endphp

{{--
    Isi dari server ada di atribut data-*, bukan di x-data: Alpine memasang ulang x-data yang berubah, sehingga ketikan
    yang masuk selama menyimpan akan tertimpa isi yang sudah tersimpan. Saat menyusun isinya tidak pernah disamakan lagi.
--}}
<article id="baris-{{ $baris->id }}" data-baris="{{ $baris->id }}"
    data-label="{{ $baris->label }}" data-teks="{{ $sempurna !== '' ? $sempurna : $awal }}" data-ket="{{ $baris->keterangan }}"
    @if ($mode === A::MODE_SUSUN) data-susun @endif @if ($baruDisisipkan) data-baru @endif
    x-data="{
        ubah: false,
        minta: false,
        ketSemula: '',
        sorotan: false,
        lihat: 'baru',
        label: '',
        teks: '',
        semula: '',
        ket: '',
        kartu: null,
        pengamat: null,
        tersimpan: true,
        jedaSimpan: null,
        init() {
            this.kartu = this.$el;
            this.label = this.kartu.dataset.label;
            this.ket = this.kartu.dataset.ket;
            this.teks = this.semula = this.kartu.dataset.teks;
            this.pengamat = new MutationObserver(() => this.samakan());
            this.pengamat.observe(this.kartu, { attributeFilter: ['data-label', 'data-teks', 'data-ket'] });
            if ('baru' in this.kartu.dataset) this.buka();
        },
        destroy() { this.pengamat?.disconnect(); },
        {{-- Yang sedang diubah tidak disentuh. --}}
        samakan() {
            const isi = this.kartu.dataset;
            if (! this.catat && ! this.minta) this.ket = isi.ket;
            if ('susun' in isi || this.ubah) return;
            this.label = isi.label;
            this.teks = this.semula = isi.teks;
        },
        {{-- x-show baru menampilkan editor setelah microtask, jadi $nextTick kadang masih terlalu awal. --}}
        buka() { this.ubah = true; setTimeout(() => this.fokusEditor(), 30); },
        {{-- Rumusan pasal dan lampiran memakai editor bernomor; editor-nya pembungkus, bukan kotak teks. --}}
        fokusEditor() {
            const editor = this.$refs.editor;
            if (! editor) return;
            (editor.matches('textarea') ? editor : editor.querySelector('textarea, [contenteditable=true]'))?.focus();
        },
        {{-- Bentuk lampiran diganti: isi lama tidak berlaku lagi, termasuk simpan otomatis yang masih menunggu. --}}
        gantiFormat(format, akibat) {
            const ganti = () => {
                clearTimeout(this.jedaSimpan);
                this.jedaSimpan = null;
                this.teks = this.semula = '';
                this.$wire.aturFormat(format);
            };
            if (! this.teks) return ganti();
            this.$confirm({ title: 'Ganti bentuk lampiran?', text: akibat, confirmText: 'Ya, ganti' }).then((ok) => ok && ganti());
        },
        {{-- Lampiran PDF menjadi isi editor. PDF-nya baru dilepas sesudah isinya terbaca. --}}
        membacaPdf: false,
        async pdfKeEditor(url) {
            if (this.membacaPdf || ! await this.$confirm({ title: 'Ubah PDF menjadi isi editor?', text: 'Tulisan dan tabelnya dibaca dari PDF, lalu bisa diubah. PDF-nya tidak dipakai lagi sebagai lampiran.', confirmText: 'Ya, ubah', danger: false })) return;
            this.membacaPdf = true;
            const hasil = await this.$bacaPdf(url, this.$wire);
            if (hasil.html && await this.$wire.pdfMenjadiEditor(hasil.html)) this.teks = this.semula = hasil.html;
            this.membacaPdf = false;
            if (hasil.galat || hasil.catatan) window.notify.dialog({ type: hasil.galat ? 'error' : 'info', title: hasil.galat ? 'PDF tidak bisa diubah' : 'Periksa hasilnya', message: hasil.galat ?? hasil.catatan });
        },
        batal() { this.ubah = false; this.teks = this.semula; },
        bukaMinta() { this.ketSemula = this.ket; this.minta = true; setTimeout(() => this.$refs.arahan.focus(), 30); },
        batalMinta() { this.minta = false; this.ket = this.ketSemula; this.$wire.$refresh(); },
        {{-- Keterangan disimpan sendiri, tanpa mengubah status baris. --}}
        catat: false,
        bukaCatat() { this.ketSemula = this.ket; this.catat = true; setTimeout(() => this.$refs.catatan.focus(), 30); },
        batalCatat() { this.catat = false; this.ket = this.ketSemula; },
        simpanCatat() { this.$wire.simpanKeterangan(this.ket).then((berhasil) => { if (berhasil) this.catat = false; }); },
        selesai() { this.ubah = false; this.semula = this.teks; },
        kembalikan() { this.teks = this.semula = this.kartu.dataset.teks; },
        {{-- Diberi event input supaya simpan otomatis saat menyusun ikut berjalan. --}}
        setel(nilai) { this.teks = nilai; this.$nextTick(() => this.$refs.editor.dispatchEvent(new Event('input'))); },
        {{--
            Simpan otomatis saat menyusun: 0,8 detik setelah berhenti mengetik, atau langsung saat kursor keluar
            dari isian. Yang kedua mencegah ketikan terakhir hilang bila pengguna langsung pindah bagian.
            $wire diambil saat mengetik, karena saat waktunya tiba barisnya bisa sudah tidak tampil.
        --}}
        simpanNanti() {
            const wire = this.$wire;
            clearTimeout(this.jedaSimpan);
            this.jedaSimpan = setTimeout(() => this.simpanSekarang(wire), 800);
        },
        simpanSekarang(wire = this.$wire) {
            if (this.jedaSimpan === null) return;
            clearTimeout(this.jedaSimpan);
            this.jedaSimpan = null;
            this.tersimpan = false;
            wire.simpanSusun(this.label, this.teks).then(() => this.tersimpan = true);
        },
    }"
    x-on:click="$dispatch('pratinjau-fokus', { id: {{ $baris->id }} })"
    x-on:focusin="$dispatch('pratinjau-fokus', { id: {{ $baris->id }} })"
    x-on:buka-editor="@if ($mode) buka(); @endif sorotan = true; setTimeout(() => sorotan = false, 1800)"
    x-on:sorot-baris="sorotan = true; setTimeout(() => sorotan = false, 1800)"
    x-bind:class="sorotan && 'outline-2 outline-offset-2 outline-primary-400'"
    @class([
        '@container scroll-mt-4 rounded-xl bg-white px-5 py-5 sm:px-6 dark:bg-navy-900',
        'ring-1 ring-slate-200 dark:ring-navy-700' => ! $kurangSusun,
        'ring-2 ring-rose-300 dark:ring-rose-500/50' => $kurangSusun,
    ])>

    @if ($mode === A::MODE_SUSUN && $kertas)
        {{-- PD menyusun lampiran di selembar kertas; tersimpan otomatis saat berhenti mengetik atau begitu PDF diunggah. --}}
        <header class="-mx-5 -mt-5 flex flex-wrap items-center justify-between gap-2 rounded-t-xl border-b border-slate-200 px-5 py-3 sm:-mx-6 sm:px-6 dark:border-navy-700">
            <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                <h3 class="text-base font-bold">{{ $judul }}</h3>
                <p x-show="!tersimpan" x-cloak class="text-sm text-slate-500"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i> Menyimpan…</p>
                @if ($kurangSusun)
                    <p class="text-sm font-medium text-rose-600 dark:text-rose-300"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $kurangSusun }}</p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($baris->berkas())
                    @php $pdfAwal = $baris->berkasLampiran($awal); @endphp
                    @if ($pdfAwal)
                        <x-ui.button size="rapat" icon="pencil-square" title="Isi PDF dibaca lalu masuk ke editor, jadi bisa diubah" :data-url="route('naskah.berkas', [$naskah, $pdfAwal, 'lihat' => 1])"
                            x-on:click="pdfKeEditor($el.dataset.url)" x-bind:disabled="membacaPdf"><span x-text="membacaPdf ? 'Membaca PDF…' : 'Ubah jadi bisa diedit'">Ubah jadi bisa diedit</span></x-ui.button>
                    @endif
                    <x-ui.button size="rapat" variant="outline-primary" icon="type" x-on:click="gantiFormat('{{ B::FORMAT_HTML }}', 'PDF lampiran ini dilepas dan lampiran diketik di editor.')">Ketik di editor</x-ui.button>
                @else
                    <x-ui.button size="rapat" variant="outline" icon="file-earmark-pdf" title="Untuk lampiran hasil pindai atau yang sulit dibuat di editor: PDF-nya disisipkan utuh dan tidak bisa diubah" x-on:click="gantiFormat('{{ B::FORMAT_BERKAS }}', 'Isi lampiran di editor dikosongkan dan diganti PDF.')">Pakai PDF apa adanya</x-ui.button>
                @endif
                @if ($lampiranTambahan)
                    <x-ui.button size="rapat" square variant="outline" icon="arrow-up" title="Majukan urutan lampiran" aria-label="Majukan urutan lampiran" wire:click="geser(-1)" />
                    <x-ui.button size="rapat" square variant="outline" icon="arrow-down" title="Mundurkan urutan lampiran" aria-label="Mundurkan urutan lampiran" wire:click="geser(1)" />
                    <x-ui.button size="rapat" square variant="soft-danger" icon="trash" title="Hapus lampiran ini" aria-label="Hapus lampiran ini" wire:click="buang" wire:confirm="Hapus lampiran ini?" />
                @endif
            </div>
        </header>

        <div class="{{ $areaKertas }} -mb-5 rounded-b-xl">
            @if ($baris->berkas())
                <div class="space-y-4">
                    @if ($awal !== '')
                        @include('v2.partials.isi-lampiran', ['nilai' => $awal])
                    @endif
                    @include('v2.partials.unggah-lampiran', ['teksTombol' => $awal !== '' ? 'Ganti PDF' : 'Unggah PDF'])
                </div>
            @else
                <div x-ref="editor" x-on:input="simpanNanti()" x-on:focusout="$el.contains($event.relatedTarget) || simpanSekarang()">
                    @include('v2.partials.editor-lampiran', ['label' => "Rumusan {$judul}"])
                </div>
            @endif
        </div>
    @elseif ($mode === A::MODE_SUSUN)
        {{-- PD menyusun rumusan: penanda di kiri, isian di kanan. Tersimpan otomatis saat berhenti mengetik. --}}
        <div class="grid gap-3 @xl:grid-cols-[11rem_minmax(0,1fr)] @xl:gap-6">
            <div class="min-w-0">
                @if ($pasal)
                    <label class="{{ $judulKolom }}" for="penanda-{{ $baris->id }}">BAB / Pasal</label>
                    <input id="penanda-{{ $baris->id }}" type="text" x-model="label" placeholder="Contoh: Pasal 5"
                        x-on:input="simpanNanti()" x-on:blur="simpanSekarang()"
                        class="{{ $bidang }} mt-1.5 font-semibold">
                @else
                    <h3 class="text-base font-bold">{{ $judul }}</h3>
                @endif
                <p x-show="!tersimpan" x-cloak class="mt-2 text-sm text-slate-500"><i class="bi bi-cloud-arrow-up"></i> Menyimpan…</p>
                @if ($kurangSusun)
                    <p class="mt-2 flex items-start gap-1.5 text-sm font-medium text-rose-600 dark:text-rose-300" x-show="tersimpan">
                        <i class="bi bi-exclamation-circle mt-0.5" aria-hidden="true"></i>
                        <span class="min-w-0 break-words">{{ $kurangSusun }}</span>
                    </p>
                @endif
            </div>

            <div class="min-w-0">
                <p class="{{ $judulKolom }}">Rumusan</p>
                @php $barisAwal = min(14, max(3, substr_count($awal, "\n") + 2 + (int) (mb_strlen($awal) / 90))); @endphp
                @if ($baris->bagian === 'judul')
                    {{-- Judul mengikuti judul pengajuan; diubah lewat Ubah Judul supaya Tentang dan Menetapkan ikut sama. --}}
                    <div class="{{ $serif }} mt-1.5 rounded-lg bg-slate-50 px-3.5 py-3 whitespace-pre-line dark:bg-navy-800/60">{{ $awal }}</div>
                    <div class="mt-3 flex justify-end">
                        <x-ui.button size="rapat" variant="outline-primary" icon="type" x-on:click="$wire.$parent.bukaUbahJudul()">Ubah Judul</x-ui.button>
                    </div>
                @elseif ($pakaiEditor)
                    <div x-ref="editor" class="mt-1.5" x-on:input="simpanNanti()" x-on:focusout="$el.contains($event.relatedTarget) || simpanSekarang()">
                        @include('v2.partials.editor-rumusan', ['barisMinimal' => $barisAwal, 'label' => "Rumusan {$judul}"])
                    </div>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $petunjukTabel }}</p>
                @else
                    <textarea x-ref="editor" rows="{{ $barisAwal }}" x-model="teks" aria-label="Rumusan {{ $judul }}"
                        x-on:input="simpanNanti()" x-on:blur="simpanSekarang()"
                        class="{{ $bidang }} {{ $serif }} mt-1.5"></textarea>
                @endif

                @if ($bisaDitambah)
                    <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
                        <x-ui.button size="rapat" variant="outline-primary" icon="plus-lg" wire:click="tambah">{{ $baris->bagian === 'lampiran' ? 'Tambah Lampiran' : 'Tambah Baris' }}</x-ui.button>
                        <x-ui.button size="rapat" square variant="outline" icon="arrow-up" title="Pindah ke atas" aria-label="Pindah ke atas" wire:click="geser(-1)" />
                        <x-ui.button size="rapat" square variant="outline" icon="arrow-down" title="Pindah ke bawah" aria-label="Pindah ke bawah" wire:click="geser(1)" />
                        @if ($bisaDihapus)
                            <x-ui.button size="rapat" square variant="soft-danger" icon="trash" title="Hapus baris ini" aria-label="Hapus baris ini" wire:click="buang" wire:confirm="Hapus baris ini?" />
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @else
        @php
            // Keterangan ditulis lewat tombolnya sendiri. Pada baris Perlu perbaikan PD isinya arahan ke PD,
            // yang diubah lewat Ubah Arahan ke PD.
            $bisaKeterangan = in_array($mode, [A::MODE_TELITI, A::MODE_KOREKSI], true) && $status !== B::PERLU_PD;
        @endphp

        {{-- Kepala kartu: setiap baris (pasal, butir) berkartu sendiri supaya batasnya jelas saat diperiksa. --}}
        <header class="-mx-5 -mt-5 mb-4 flex flex-wrap items-center justify-between gap-2 rounded-t-xl border-b border-slate-200 bg-slate-50 px-5 py-3 sm:-mx-6 sm:px-6 dark:border-navy-700 dark:bg-navy-800/60">
            <h3 class="text-base font-bold">{{ $judul }}</h3>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                @if ($jejak && $status !== B::BELUM)
                    <p class="text-sm text-slate-500 dark:text-slate-400" title="Terakhir diperiksa atau diubah">{{ $jejak['nama'] }} · {{ $jejak['waktu'] }}</p>
                @endif
                <x-ui.badge size="lg" :color="B::WARNA_STATUS[$status]" :icon="B::IKON_STATUS[$status]">{{ B::LABEL_STATUS[$status] }}</x-ui.badge>
            </div>
        </header>

        @if ($kertas)
            <div class="{{ $areaKertas }} -mt-4">
                @include('v2.partials.halaman-lampiran')
            </div>
        @else
        {{--
            Rumusan penyempurnaan di bawah rumusan awal, keduanya selebar kartu. Yang dihapus ditandai di rumusan awal,
            yang ditambah di penyempurnaan, jadi tiap sisi tetap terbaca utuh.
        --}}
        @php
            $adaPerubahan = $banding['hapus'] + $banding['tambah'] > 0;
            $isiSempurna = match (true) {
                $status === B::DIHAPUS => ['Dihapus', 'text-rose-600 dark:text-rose-300'],
                $status === B::USUL_HAPUS => ['Diusulkan dihapus PD', 'text-rose-600 dark:text-rose-300'],
                $status === B::TETAP => ['Tetap, sama dengan rumusan awal', 'text-emerald-600 dark:text-emerald-300'],
                $sempurna !== '' => null,
                $status === B::PERLU_PD => ['Menunggu perbaikan PD', 'text-orange-600 dark:text-orange-300'],
                default => ['Belum ada penyempurnaan', 'text-slate-400'],
            };
        @endphp
        <div class="v2-diff divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 dark:divide-navy-700 dark:border-navy-700">
            <section aria-label="Rumusan awal">
                <div class="{{ $kepalaSisi }} border-b border-slate-100 bg-slate-50 text-slate-500 dark:border-navy-800 dark:bg-navy-800/60 dark:text-slate-400">
                    <p>Rumusan Awal</p>
                    @if ($banding['hapus'] > 0)
                        <p class="text-rose-600 dark:text-rose-300">{{ $banding['hapus'] }} kata dihapus</p>
                    @endif
                </div>
                <div class="{{ $serif }} px-4 py-3 text-slate-700 dark:text-slate-200">
                    @if ($awal !== '')
                        @include('v2.partials.rumusan', ['potongan' => $banding['awal']])
                    @else
                        <span class="font-sans text-sm text-slate-400">Tidak ada. Baris ini ditambahkan sesudah pengajuan.</span>
                    @endif
                </div>
            </section>

            <section aria-label="Rumusan penyempurnaan">
                <div class="{{ $kepalaSisi }} border-b border-slate-100 bg-slate-50 text-slate-500 dark:border-navy-800 dark:bg-navy-800/60 dark:text-slate-400">
                    <p>Rumusan Penyempurnaan</p>
                    @if ($banding['tambah'] > 0)
                        <p class="text-emerald-700 dark:text-emerald-300" x-show="!ubah">{{ $banding['tambah'] }} kata ditambah</p>
                    @elseif ($isiSempurna === null && ! $adaPerubahan)
                        <p class="font-normal" x-show="!ubah">Kata-katanya sama</p>
                    @endif
                </div>
                <div class="px-4 py-3">
                    <div x-show="!ubah" class="{{ $serif }} text-navy-900 dark:text-slate-100">
                        @if ($isiSempurna)
                            <span class="font-sans text-sm font-semibold {{ $isiSempurna[1] }}">{{ $isiSempurna[0] }}</span>
                        @else
                            @include('v2.partials.rumusan', ['potongan' => $banding['sempurna']])
                        @endif
                    </div>

                    <div x-show="ubah" x-cloak class="space-y-2">
                        @if ($bisaDiberiPenanda)
                            <div>
                                <label class="{{ $judulKolom }}" for="penanda-{{ $baris->id }}">BAB / Pasal</label>
                                <input id="penanda-{{ $baris->id }}" type="text" x-model="label" placeholder="Contoh: Pasal 5" class="{{ $bidang }} mt-1.5 font-semibold">
                            </div>
                        @endif
                        @php $barisAwal = min(16, max(5, substr_count($awal, "\n") + 3 + (int) (mb_strlen($awal) / 50))); @endphp
                        @if ($pakaiEditor)
                            <div x-ref="editor">
                                @include('v2.partials.editor-rumusan', ['barisMinimal' => $barisAwal, 'label' => "Rumusan penyempurnaan {$judul}"])
                            </div>
                            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $petunjukTabel }}</p>
                        @else
                            <textarea x-ref="editor" rows="{{ $barisAwal }}" x-model="teks" aria-label="Rumusan penyempurnaan {{ $judul }}"
                                class="{{ $bidang }} {{ $serif }}"></textarea>
                        @endif
                    </div>
                    @error('rumusan')
                        <p class="mt-1 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>
            </section>
        </div>
        @endif

        {{-- Keterangan tersimpan; hanya tampil bila ada isinya. --}}
        @if (filled($baris->keterangan))
            <div class="mt-4 rounded-lg bg-amber-50 px-3.5 py-2.5 text-sm ring-1 ring-amber-200/70 ring-inset dark:bg-amber-500/10 dark:ring-amber-400/20" x-show="!catat && !minta">
                <p class="font-semibold text-amber-800 dark:text-amber-200">{{ $status === B::PERLU_PD ? 'Arahan ke PD' : 'Keterangan' }}</p>
                <p class="mt-0.5 leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-200">{{ $baris->keterangan }}</p>
            </div>
        @endif

        @if ($bisaKeterangan)
            {{-- Dibuka tombol Tambah/Ubah Keterangan; tersimpan tanpa mengubah status baris. --}}
            <div x-show="catat" x-cloak class="mt-4 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200 ring-inset dark:bg-navy-800/60 dark:ring-navy-700">
                <label class="{{ $judulKolom }}" for="ket-{{ $baris->id }}">Keterangan</label>
                <textarea id="ket-{{ $baris->id }}" x-ref="catatan" x-model="ket" rows="3" placeholder="Alasan perubahan atau catatan untuk baris ini" class="{{ $bidang }} mt-1.5"></textarea>
                @error('keterangan')
                    <p class="mt-1 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ $baris->bagian === 'lampiran' ? 'Terlihat di layar ini saja, tidak ikut dicetak.' : 'Tercetak di kolom Keterangan pada matriks.' }} Status baris tidak berubah.</p>
                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    <x-ui.button size="rapat" variant="outline" x-on:click="batalCatat()">Batal</x-ui.button>
                    <x-ui.button size="rapat" icon="check2" x-on:click="simpanCatat()">Simpan Keterangan</x-ui.button>
                </div>
            </div>
        @endif

        @if ($mode === A::MODE_TELITI)
            {{-- Dibuka tombol Minta PD Perbaiki: kapan dipakai, apa yang ditulis, dan apa yang terjadi sesudahnya. --}}
            <div x-show="minta" x-cloak class="mt-4 rounded-xl bg-primary-50 p-4 ring-1 ring-primary-100 ring-inset dark:bg-primary-500/10 dark:ring-primary-500/20">
                <p class="text-sm font-semibold text-navy-900 dark:text-white">Minta PD memperbaiki baris ini</p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                    Pakai ini bila hanya PD yang tahu isinya, misalnya data, besaran, atau dasar kebijakan. Bila Anda bisa merumuskannya sendiri, pilih Batal lalu Ubah.
                </p>

                <label class="{{ $judulKolom }} mt-3" for="arahan-{{ $baris->id }}">Apa yang perlu diperbaiki PD?</label>
                <textarea id="arahan-{{ $baris->id }}" x-ref="arahan" x-model="ket" rows="3" placeholder="Contoh: Mohon lengkapi besaran tarif dan dasar perhitungannya." class="{{ $bidang }} mt-1.5"></textarea>
                @error('keterangan')
                    <p class="mt-1 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror

                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">
                    Belum langsung terkirim. Baris ini ditandai dulu, lalu semua baris bertanda dikirim sekaligus lewat tombol Kirim ke PD setelah seluruh baris diperiksa.
                </p>

                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    <x-ui.button size="rapat" variant="outline" x-on:click="batalMinta()">Batal</x-ui.button>
                    <x-ui.button size="rapat" icon="check2" x-on:click="$wire.mintaPd(null, ket).then((berhasil) => { if (berhasil) minta = false; })">Tandai untuk PD</x-ui.button>
                </div>
            </div>
        @endif

        @if ($mode === A::MODE_TELITI || $mode === A::MODE_KOREKSI)
            @if ($status === B::DISESUAIKAN)
                <p class="mt-4 flex items-start gap-2 text-sm text-teal-700 dark:text-teal-300" x-show="!ubah && !minta && !catat">
                    <i class="bi bi-info-circle mt-0.5" aria-hidden="true"></i>
                    {{ $baris->sisipan() ? 'Perangkat Daerah menyisipkan baris ini. Periksa lalu Terima Perbaikan, Ubah, atau Hapus Baris bila tidak perlu.' : 'Perangkat Daerah sudah memperbaiki baris ini. Periksa lalu Terima Perbaikan, atau Ubah bila masih perlu disempurnakan.' }}
                </p>
            @elseif ($status === B::USUL_HAPUS)
                <p class="mt-4 flex items-start gap-2 text-sm text-rose-700 dark:text-rose-300" x-show="!ubah && !minta && !catat">
                    <i class="bi bi-info-circle mt-0.5" aria-hidden="true"></i>
                    Perangkat Daerah mengusulkan baris ini dihapus. Terima Hapus, atau Pakai Rumusan Awal bila baris ini tetap diperlukan.
                </p>
            @endif
            <div @class(['mt-4 flex flex-wrap items-center justify-between gap-2', $bilahBawah => $kertas]) x-show="!ubah && !minta && !catat">
                <div class="flex flex-wrap gap-2">
                    @if ($bisaKeterangan)
                        <x-ui.button size="rapat" variant="ghost" icon="chat-left-text" x-on:click="bukaCatat()">{{ filled($baris->keterangan) ? 'Ubah Keterangan' : 'Tambah Keterangan' }}</x-ui.button>
                    @endif
                    @if ($mode === A::MODE_TELITI && $bisaDitambah && ! $kertas)
                        <x-ui.button size="rapat" variant="ghost" icon="plus-lg" wire:click="tambah">{{ $baris->bagian === 'lampiran' ? 'Sisipkan Lampiran' : 'Sisipkan Baris' }}</x-ui.button>
                    @endif
                    @if ($bisaDibuang)
                        <x-ui.button size="rapat" variant="ghost" icon="trash" wire:click="buangSisipan" wire:confirm="Hapus baris sisipan ini?">Hapus Baris</x-ui.button>
                    @elseif ($bisaDihapus)
                        <x-ui.button size="rapat" variant="ghost" icon="trash" x-on:click="$wire.hapus(ket).then(() => kembalikan())">Hapus Rumusan</x-ui.button>
                    @endif
                </div>
                <div class="ml-auto flex flex-wrap justify-end gap-2">
                    @if ($mode === A::MODE_TELITI)
                        <x-ui.button size="rapat" variant="outline" icon="person-exclamation" title="Hanya PD yang tahu isinya, misalnya data atau besaran" x-on:click="bukaMinta()">{{ $status === B::PERLU_PD ? 'Ubah Arahan ke PD' : 'Minta PD Perbaiki' }}</x-ui.button>
                    @endif
                    @if ($baris->bagian === 'judul')
                        <x-ui.button size="rapat" variant="outline-primary" icon="type" title="Judul pengajuan, judul naskah, dan Menetapkan diubah bersama" x-on:click="$wire.$parent.bukaUbahJudul()">Ubah Judul</x-ui.button>
                    @else
                        <x-ui.button size="rapat" variant="outline-primary" icon="pencil" title="Anda perbaiki sendiri rumusannya" x-on:click="buka()">Ubah</x-ui.button>
                    @endif
                    @if ($lampiranKosong)
                        <x-ui.button size="rapat" variant="primary" icon="check2" title="Naskah ini tidak memiliki lampiran" x-on:click="$wire.tetap(ket).then(() => kembalikan())">Tanpa Lampiran</x-ui.button>
                    @elseif (in_array($status, B::USULAN_PD, true))
                        {{-- Perbaikan PD harus diterima dulu sebelum dihitung diperiksa. "Tetap" di sini akan membuangnya, jadi dinamai jelas dan dikonfirmasi. --}}
                        @unless ($baris->sisipan())
                            <x-ui.button size="rapat" variant="outline" icon="arrow-counterclockwise" title="Buang perbaikan PD dan pakai rumusan awal"
                                x-on:click="$confirm({ title: 'Pakai rumusan awal?', text: 'Perbaikan dari Perangkat Daerah pada baris ini akan dibuang.', confirmText: 'Ya, pakai rumusan awal' }).then((ok) => ok && $wire.tetap(ket).then(() => kembalikan()))">Pakai Rumusan Awal</x-ui.button>
                        @endunless
                        @if ($status === B::USUL_HAPUS)
                            <x-ui.button size="rapat" variant="danger" icon="trash" title="Baris ini memang dihapus" x-on:click="$wire.terimaSesuaian(ket).then(() => kembalikan())">Terima Hapus</x-ui.button>
                        @else
                            <x-ui.button size="rapat" variant="primary" icon="check2" title="Perbaikan PD sudah benar" x-on:click="$wire.terimaSesuaian(ket).then(() => kembalikan())">Terima Perbaikan</x-ui.button>
                        @endif
                    @elseif (! $baris->sisipan())
                        <x-ui.button size="rapat" variant="primary" icon="check2" title="Rumusan sudah benar, tidak perlu diubah" x-on:click="$wire.tetap(ket).then(() => kembalikan())">Tetap</x-ui.button>
                    @endif
                </div>
            </div>
        @elseif ($mode === A::MODE_SESUAIKAN)
            {{-- PD menyempurnakan sendiri: memperbaiki, menyisipkan, atau mengusulkan hapus. Semuanya diperiksa Peneliti. --}}
            <div @class(['mt-4 flex flex-wrap items-center justify-between gap-2', $bilahBawah => $kertas]) x-show="!ubah">
                <div class="flex flex-wrap gap-2">
                    @if ($bisaDitambah && ! $kertas)
                        <x-ui.button size="rapat" variant="ghost" icon="plus-lg" wire:click="tambah">{{ $baris->bagian === 'lampiran' ? 'Sisipkan Lampiran' : 'Sisipkan Baris' }}</x-ui.button>
                    @endif
                    @if ($bisaDibuang)
                        <x-ui.button size="rapat" variant="ghost" icon="trash" wire:click="buangSisipan" wire:confirm="Hapus baris sisipan ini?">Hapus Baris</x-ui.button>
                    @elseif ($bisaDihapus && ! $baris->sisipan() && ! $baris->terhapus())
                        <x-ui.button size="rapat" variant="ghost" icon="trash"
                            x-on:click="$confirm({ title: 'Usulkan hapus?', text: 'Baris ini tidak ikut dicetak. Peneliti akan memeriksa usulan ini.', confirmText: 'Ya, usulkan hapus' }).then((ok) => ok && $wire.usulHapus())">Hapus Rumusan</x-ui.button>
                    @endif
                </div>
                <div class="ml-auto flex flex-wrap justify-end gap-2">
                    @if ($status === B::PERLU_PD)
                        <x-ui.button size="rapat" variant="outline" icon="check2" x-on:click="$wire.simpanSesuaian(teks)">Sudah Disesuaikan</x-ui.button>
                    @endif
                    <x-ui.button size="rapat" icon="pencil" :variant="$status === B::PERLU_PD ? 'primary' : 'outline-primary'" x-on:click="buka()">{{ $status === B::USUL_HAPUS ? 'Batalkan Hapus & Perbaiki' : 'Perbaiki Rumusan' }}</x-ui.button>
                </div>
            </div>
        @endif

        {{-- Saat mengubah, hanya tombol penyimpanan yang tampil. --}}
        @if (in_array($mode, [A::MODE_TELITI, A::MODE_KOREKSI, A::MODE_SESUAIKAN], true))
            <div @class(['mt-4 flex flex-wrap items-center justify-between gap-2', $bilahBawah => $kertas]) x-show="ubah" x-cloak>
                <div class="flex flex-wrap gap-2">
                    @if ($bisaDibuang)
                        <x-ui.button size="rapat" variant="ghost" icon="trash" wire:click="buangSisipan" wire:confirm="Hapus baris sisipan ini?">Hapus Baris</x-ui.button>
                    @endif
                </div>
                <div class="ml-auto flex flex-wrap justify-end gap-2">
                    <x-ui.button size="rapat" variant="outline" x-on:click="batal()">{{ $baris->berkas() ? 'Tutup' : 'Batal' }}</x-ui.button>
                    @if ($baris->berkas())
                        {{-- Lampiran PDF tersimpan begitu diunggah; tidak ada yang perlu disimpan lagi. --}}
                    @elseif ($mode === A::MODE_SESUAIKAN)
                        <x-ui.button size="rapat" icon="check2" x-on:click="$wire.simpanSesuaian(teks, label).then((berhasil) => berhasil && selesai())">Simpan</x-ui.button>
                    @else
                        <x-ui.button size="rapat" icon="check2" x-on:click="$wire.simpanPerbaikan(teks, ket, label).then((berhasil) => berhasil && selesai())">Simpan</x-ui.button>
                    @endif
                </div>
            </div>
        @endif
    @endif
</article>
