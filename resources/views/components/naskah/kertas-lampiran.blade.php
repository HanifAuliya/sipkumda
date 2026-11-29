{{--
    Selembar kertas lampiran: ukuran, tepi, dan huruf sama dengan PDF (FormatDokumen::gayaKertas), diperkecil bila layar
    lebih sempit. Garis abu-abu tipis memperkirakan batas halaman (.kertas-lampiran di resources/css/app.css); pergantian
    halaman yang disisipkan dipanjangkan sampai garis itu (resources/js/ruang-halaman.js).

    <x-naskah.kertas-lampiran :kertas="$kertas">isi</x-naskah.kertas-lampiran>   $kertas dari BarisKerja::kertasLampiran()
--}}
@props(['kertas'])

<div x-data="{
        skala: 1,
        ukur() {
            const lebar = this.$el.clientWidth;
            if (lebar > 0) this.skala = Math.min(1, lebar / {{ $kertas['lebarPx'] }});
        },
    }"
    x-init="ukur(); new ResizeObserver(() => ukur()).observe($el)" {{ $attributes }}>
    <div x-bind:style="{ zoom: skala }" style="{{ $kertas['gaya'] }}" class="kertas-naskah kertas-lampiran mx-auto shadow-card">
        <div class="isi-kertas" x-init="$ruangHalaman($el)">
            {{ $slot }}
        </div>
    </div>
</div>
