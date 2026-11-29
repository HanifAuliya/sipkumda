import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import Swal from 'sweetalert2';

import './theme';
import './navigasi';
import chart from './alpine/chart';
import editorRumusan from './alpine/editor-rumusan';
import editorLampiran from './alpine/editor-lampiran';
import halamanNaskah from './alpine/halaman-naskah';
import gabungPdf from './gabung-pdf';
import { bacaPdfLampiran } from './lampiran-dari-file';
import ruangHalaman from './ruang-halaman';
import turPengenalan from './alpine/tur';
import pilihan from './alpine/pilihan';
import padTtd from './alpine/pad-ttd';
import tabelDariClipboard from './tempel-tabel';

Alpine.data('chart', chart);
Alpine.data('editorRumusan', editorRumusan);
Alpine.data('editorLampiran', editorLampiran);
Alpine.data('halamanNaskah', halamanNaskah);
Alpine.data('gabungPdf', gabungPdf);
Alpine.data('turPengenalan', turPengenalan);
Alpine.data('pilihan', pilihan);
Alpine.data('padTtd', padTtd);

window.Swal = Swal;
window.tabelDariClipboard = tabelDariClipboard;

/** Lonceng berayun saat halaman dibuka bila ada notifikasi, dan setiap jumlahnya bertambah. */
window.pasangLonceng = (ikon) => {
    const ayun = () => {
        ikon.classList.remove('berayun');
        void ikon.offsetWidth; // Memaksa animasi mulai dari awal.
        ikon.classList.add('berayun');
    };

    let jumlah = Number(ikon.dataset.jumlah);

    ikon.addEventListener('animationend', () => ikon.classList.remove('berayun'));
    new MutationObserver(() => {
        const baru = Number(ikon.dataset.jumlah);
        if (baru > jumlah) ayun();
        jumlah = baru;
    }).observe(ikon, { attributes: true, attributeFilter: ['data-jumlah'] });

    if (jumlah > 0) setTimeout(ayun, 600);
};

/** Chart.js hanya dimuat di halaman yang membutuhkannya: const Chart = await loadChart(); */
window.loadChart = () => import('chart.js/auto').then((module) => module.default);

/*
|--------------------------------------------------------------------------
| Payload event Livewire
|--------------------------------------------------------------------------
| $this->dispatch('x', ['a' => 1]) menghasilkan detail [{a: 1}], sedangkan
| $this->dispatch('x', a: 1) menghasilkan {a: 1}. Normalisasi keduanya.
*/
const payload = (detail) => (Array.isArray(detail) ? detail[0] ?? {} : detail ?? {});

/*
|--------------------------------------------------------------------------
| Modal
|--------------------------------------------------------------------------
| Komponen <x-ui.modal id="..."> mendengarkan event "modal-open" dan
| "modal-close". Dari PHP cukup: $this->dispatch('openModal', 'idModal').
*/
const modalId = (detail) => {
    const data = payload(detail);
    return typeof data === 'string' ? data : data.id ?? data.modalId;
};

window.openModal = (id) => window.dispatchEvent(new CustomEvent('modal-open', { detail: id }));
window.closeModal = (id) => window.dispatchEvent(new CustomEvent('modal-close', { detail: id }));

window.addEventListener('openModal', (e) => window.openModal(modalId(e.detail)));
window.addEventListener('closeModal', (e) => window.closeModal(modalId(e.detail)));

/*
|--------------------------------------------------------------------------
| SweetAlert
|--------------------------------------------------------------------------
| Semua notifikasi dari server bermuara ke dua bentuk: dialog atau toast.
| Nama event lama tetap didukung agar komponen PHP tidak perlu diubah.
*/
const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 6000,
    timerProgressBar: true,
});

window.notify = {
    dialog: ({ type = 'info', title = 'Informasi', message = '' } = {}) =>
        Swal.fire({ icon: type, title, text: message, confirmButtonText: 'OK' }),
    toast: ({ type = 'success', title = '', message = '' } = {}) =>
        toast.fire({ icon: type, title, text: message }),
};

['swal:modal', 'swal:error', 'swal:reset', 'swal:ttd', 'swal:notif', 'swal:denied', 'swal:user'].forEach((name) =>
    window.addEventListener(name, (e) => window.notify.dialog(payload(e.detail))),
);

['swal:toast', 'swal:delete', 'swal:modalPersetujuan'].forEach((name) =>
    window.addEventListener(name, (e) => window.notify.toast(payload(e.detail))),
);

window.addEventListener('hideLoadingSwal', () => Swal.close());

/** Tampilkan dialog loading (mis. saat membuat PDF); ditutup oleh event hideLoadingSwal. */
window.showLoading = (title = 'Memproses...', text = 'Mohon tunggu sebentar.') =>
    Swal.fire({ title, text, allowOutsideClick: false, didOpen: () => Swal.showLoading() });

/*
|--------------------------------------------------------------------------
| Konfirmasi
|--------------------------------------------------------------------------
| Pemakaian di Blade:
|   x-on:click="$confirm({ text: 'Hapus data ini?' }).then(ok => ok && $wire.hapus(1))"
*/
window.confirmAction = ({
    title = 'Apakah Anda yakin?',
    text = 'Data yang dihapus tidak dapat dikembalikan!',
    confirmText = 'Ya, lanjutkan',
    cancelText = 'Batal',
    icon = 'warning',
    danger = true,
} = {}) =>
    Swal.fire({
        title,
        text,
        icon,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        confirmButtonColor: danger ? '#e11d48' : undefined,
    }).then((result) => result.isConfirmed);

Alpine.magic('confirm', () => window.confirmAction);
Alpine.magic('ruangHalaman', () => ruangHalaman);

/** Isi lampiran PDF yang sudah diunggah sebagai HTML editor: $bacaPdf(url, $wire) -> { html, catatan } atau { galat }. */
Alpine.magic('bacaPdf', () => async (url, wire) => {
    try {
        const jawaban = await fetch(url, { credentials: 'same-origin' });
        if (!jawaban.ok) throw new Error(`Gagal mengambil PDF (${jawaban.status})`);

        return await bacaPdfLampiran(await jawaban.arrayBuffer(), wire);
    } catch (e) {
        console.error(e);

        return { galat: 'PDF tidak bisa dibaca. Muat ulang halaman, lalu coba lagi.' };
    }
});

/*
 * wire:confirm="..." memakai dialog yang sama, bukan confirm() bawaan peramban, supaya semua konfirmasi
 * seragam. Livewire menyimpan pemeriksanya di el.__livewire_confirm(action, instead); di sini diganti.
 * wire:confirm.prompt (atributnya bernama lain) tetap memakai bawaan Livewire.
 */
Object.defineProperty(HTMLElement.prototype, '__livewire_confirm', {
    configurable: true,
    set(bawaan) {
        this.__konfirmasiBawaan = bawaan;
    },
    get() {
        const pesan = this.getAttribute('wire:confirm');
        if (pesan === null) return this.__konfirmasiBawaan;

        return (action, instead) =>
            window.confirmAction({ title: 'Lanjutkan?', text: pesan.replaceAll('\\n', '\n') || 'Apakah Anda yakin?', confirmText: 'Ya' })
                .then((ok) => (ok ? action() : instead()));
    },
});

/**
 * Minta catatan wajib lewat dialog; menghasilkan teks, atau null bila dibatalkan.
 *   x-on:click="$prompt({ title: 'Setujui berkas?' }).then(c => c && $wire.setujui(1, c))"
 */
window.promptNote = ({
    title = 'Tambahkan catatan',
    label = 'Catatan',
    placeholder = 'Tulis catatan...',
    confirmText = 'Simpan',
    icon = 'question',
} = {}) =>
    Swal.fire({
        title,
        icon,
        input: 'textarea',
        inputLabel: label,
        inputPlaceholder: placeholder,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: confirmText,
        cancelButtonText: 'Batal',
        inputValidator: (value) => (!value?.trim() ? 'Catatan tidak boleh kosong!' : undefined),
    }).then((result) => (result.isConfirmed ? result.value.trim() : null));

Alpine.magic('prompt', () => window.promptNote);

/**
 * Minta pengguna memilih satu opsi; menghasilkan nilai terpilih, atau null bila dibatalkan.
 *   x-on:click="$choose({ title: 'Pilih peneliti', options: { 5: 'Budi' } }).then(id => id && $wire.pilih(1, id))"
 */
window.chooseOption = ({ title = 'Pilih', label = '', options = {}, placeholder = 'Pilih salah satu', confirmText = 'Pilih' } = {}) =>
    Swal.fire({
        title,
        input: 'select',
        inputLabel: label,
        inputOptions: options,
        inputPlaceholder: placeholder,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: confirmText,
        cancelButtonText: 'Batal',
        inputValidator: (value) => (!value ? 'Anda harus memilih salah satu!' : undefined),
    }).then((result) => (result.isConfirmed ? result.value : null));

Alpine.magic('choose', () => window.chooseOption);

Livewire.start();
