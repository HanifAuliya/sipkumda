/**
 * Pergantian halaman di kertas lampiran (components/naskah/kertas-lampiran): tingginya diisi sampai garis batas halaman
 * berikutnya, jadi isi sesudahnya mulai di atas halaman, seperti di Word dan di cetakan.
 */
export default function ruangHalaman(isi) {
    let menunggu = false;

    const atur = () => {
        menunggu = false;
        const putus = [...isi.querySelectorAll('.halaman-baru')];
        if (!putus.length || !isi.offsetHeight) return;

        // Tinggi minimal kertas satu halaman dikurangi 2 px (lihat app.css); skala karena kertasnya bisa diperkecil.
        const halaman = parseFloat(getComputedStyle(isi).minHeight) + 2;
        const skala = isi.getBoundingClientRect().height / isi.offsetHeight || 1;

        for (const el of putus) {
            const atas = (el.getBoundingClientRect().top - isi.getBoundingClientRect().top) / skala;
            const tinggi = Math.round((halaman - (atas % halaman)) * 10) / 10;
            if (Math.abs(tinggi - (parseFloat(el.style.height) || 0)) > 0.5) el.style.height = `${tinggi}px`;
        }
    };

    const nanti = () => {
        if (menunggu) return;
        menunggu = true;
        requestAnimationFrame(atur);
    };

    // Isi yang belum memenuhi satu halaman tidak mengubah tinggi kertasnya, jadi perubahan isinya juga diamati.
    new ResizeObserver(nanti).observe(isi);
    new MutationObserver(nanti).observe(isi, { childList: true, characterData: true, subtree: true });
}
