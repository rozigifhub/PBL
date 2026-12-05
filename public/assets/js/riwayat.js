/**
 * Riwayat Pesanan mahasiswa (mahasiswa/riwayat.php) — interaksi kecil, tanpa mengubah data.
 * Pencarian, dropdown filter status, dan "Pilih Semua" ada di assets/js/pesanan-tools.js (dimuat lebih dulu).
 * Semua fitur bersifat tambahan: tanpa JS, tabel tetap menampilkan seluruh pesanan dan
 * tautan nomor pesanan / tombol Detail tetap berfungsi.
 *
 * Baris tabel: seluruh baris bisa diklik untuk membuka detail pesanan (Ctrl/Cmd + klik = tab baru).
 * Klik pada tautan, tombol, atau checkbox di dalam baris tetap bekerja seperti biasa, dan memilih/menyalin teks tidak memicu pindah halaman.
 */
(() => {
    "use strict";

    const tabel = document.querySelector("[data-pt-table]");
    if (!tabel) return;                                   // tidak ada pesanan: tidak ada yang perlu dijalankan

    tabel.classList.add("is-clickable");
    tabel.addEventListener("click", (e) => {
        const tr = e.target.closest("tr[data-href]");
        if (!tr || e.target.closest("a, button, input, label, .pt-td-check")) return;   // kontrol asli diurus browser
        if (String(window.getSelection()).length > 0) return;                            // sedang menyeleksi teks

        if (e.ctrlKey || e.metaKey) {
            window.open(tr.dataset.href, "_blank", "noopener");
        } else {
            window.location.href = tr.dataset.href;
        }
    });

    // HP (<= 900px): dropdown filter tampil sebagai deretan chip yang bisa digeser (lihat riwayat.css).
    // Chip yang sedang terpilih digeser ke tengah, supaya filter hasil pulihan dari #hash tidak tersembunyi di luar layar.
    // Di desktop menu tidak bisa digeser (scrollWidth == clientWidth), jadi fungsi ini tidak berbuat apa-apa.
    const menu = document.querySelector("[data-pt-menu]");
    if (menu) {
        const geserKeTerpilih = (halus) => {
            const aktif = menu.querySelector("[aria-checked='true']");
            if (!aktif || menu.scrollWidth <= menu.clientWidth) return;
            const m = menu.getBoundingClientRect();
            const a = aktif.getBoundingClientRect();
            const tujuan = menu.scrollLeft + (a.left - m.left) - (menu.clientWidth - a.width) / 2;
            menu.scrollTo({ left: Math.max(0, tujuan), behavior: halus ? "smooth" : "auto" });
        };
        menu.addEventListener("click", (e) => { if (e.target.closest("[role^='menuitem']")) geserKeTerpilih(true); });
        document.querySelectorAll("[data-pt-reset]").forEach((t) => t.addEventListener("click", () => geserKeTerpilih(true)));
        geserKeTerpilih(false);
        window.addEventListener("load", () => geserKeTerpilih(false));
    }
})();
