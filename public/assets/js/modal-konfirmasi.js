/**
 * Modal konfirmasi bersama — pengganti window.confirm() di seluruh halaman.
 * Elemen <dialog id="dlg-konfirmasi"> dicetak includes/modal-konfirmasi.php, tampilannya assets/css/modal-konfirmasi.css.
 *
 * 1. Lewat atribut HTML (tanpa JS tambahan di halaman):
 *      <form method="POST" data-konfirmasi="Hapus kategori X?"> ... </form>
 *      <button type="submit" name="action" value="tolak" data-konfirmasi="Tolak withdraw #5?">Tolak</button>
 *    Atribut pada tombol didahulukan daripada atribut pada form (untuk satu form dengan beberapa tombol berpesan beda).
 *    Atribut opsional (di form atau tombol): data-konfirmasi-judul, data-konfirmasi-ya, data-konfirmasi-batal (teks),
 *    data-konfirmasi-jenis="bahaya" (aksen & tombol setuju jadi marun).
 * 2. Lewat JS:  konfirmasi(pesan, { judul, ya, batal, jenis }) -> Promise<boolean>
 *      konfirmasi("Hapus item ini?", { jenis: "bahaya" }).then((setuju) => { if (setuju) ... });
 *
 * Batal / Esc / klik di luar kotak => false: form TIDAK dikirim.
 * Setuju => form dikirim ulang lewat requestSubmit(tombol), jadi name/value tombol yang ditekan tetap ikut terkirim.
 * Bila <dialog> tidak ada / tidak didukung browser, otomatis kembali ke window.confirm().
 */
(() => {
    "use strict";

    const dlg       = document.getElementById("dlg-konfirmasi");
    const bisaModal = !!dlg && typeof dlg.showModal === "function";
    const cari      = (sel) => (dlg ? dlg.querySelector(sel) : null);
    const elJudul   = cari(".dlg-konf__judul");
    const elPesan   = cari(".dlg-konf__pesan");
    const btnYa     = cari("[data-dlg-ya]");
    const btnBatal  = cari("[data-dlg-batal]");

    let selesai = null;   // penyelesai Promise dari pertanyaan yang sedang menunggu jawaban

    function tanya(pesan, opsi) {
        if (!bisaModal) return Promise.resolve(window.confirm(pesan));

        const o = opsi || {};
        if (selesai) selesai(false);   // pertanyaan lama yang belum terjawab dianggap batal

        elJudul.textContent  = o.judul || "Konfirmasi";
        elPesan.textContent  = pesan;   // textContent: nama produk/akun tidak pernah dibaca sebagai HTML
        btnYa.textContent    = o.ya || "Ya, lanjutkan";
        btnBatal.textContent = o.batal || "Batal";
        dlg.classList.toggle("dlg-konf--bahaya", o.jenis === "bahaya");

        return new Promise((resolve) => {
            selesai = resolve;
            dlg.returnValue = "";
            if (!dlg.open) dlg.showModal();
            btnBatal.focus();   // fokus awal di Batal: Enter tidak sengaja tidak menjalankan aksi
        });
    }
    window.konfirmasi = tanya;

    if (bisaModal) {
        // Dialog tertutup (tombol, Esc, atau klik luar) -> jawab Promise. returnValue "ya" hanya dari tombol setuju.
        dlg.addEventListener("close", () => {
            const s = selesai;
            selesai = null;
            if (s) s(dlg.returnValue === "ya");
        });
        btnYa.addEventListener("click", () => dlg.close("ya"));
        btnBatal.addEventListener("click", () => dlg.close("batal"));

        // Klik di area gelap (di luar kotak) = batal. Hanya bila tekan DAN lepas di latar, supaya
        // menyeleksi teks lalu melepas mouse di luar kotak tidak menutup modal.
        let tekanDiLatar = false;
        dlg.addEventListener("mousedown", (e) => { tekanDiLatar = e.target === dlg; });
        dlg.addEventListener("click", (e) => { if (tekanDiLatar && e.target === dlg) dlg.close("batal"); });
    }

    // ---------- Form / tombol ber-atribut data-konfirmasi ----------
    const sudahSetuju = new WeakSet();   // form yang baru saja disetujui: kirim ulang tidak ditanya lagi

    function kirimUlang(form, pengirim) {
        if (typeof form.requestSubmit === "function") {
            sudahSetuju.add(form);
            try { form.requestSubmit(pengirim || undefined); } finally { sudahSetuju.delete(form); }
            return;
        }
        // Safari < 16 tidak punya requestSubmit: salin name/value tombol ke input tersembunyi, lalu submit().
        let salinan = null;
        if (pengirim && pengirim.name) {
            salinan = document.createElement("input");
            salinan.type = "hidden";
            salinan.name = pengirim.name;
            salinan.value = pengirim.value;
            form.appendChild(salinan);
        }
        form.submit();
        if (salinan) salinan.remove();
    }

    // Fase capture + stopPropagation: pada pengiriman yang BELUM disetujui, listener submit lain
    // (mis. pengunci tombol) tidak ikut jalan; mereka baru jalan pada pengiriman ulang setelah setuju.
    document.addEventListener("submit", (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || sudahSetuju.has(form)) return;

        const pengirim = e.submitter || null;
        const sumber = pengirim && pengirim.hasAttribute("data-konfirmasi") ? pengirim
                     : form.hasAttribute("data-konfirmasi") ? form
                     : null;
        if (!sumber) return;

        e.preventDefault();
        e.stopPropagation();
        tanya(sumber.getAttribute("data-konfirmasi"), {
            judul: sumber.dataset.konfirmasiJudul,
            ya:    sumber.dataset.konfirmasiYa,
            batal: sumber.dataset.konfirmasiBatal,
            jenis: sumber.dataset.konfirmasiJenis,
        }).then((setuju) => { if (setuju) kirimUlang(form, pengirim); });
    }, true);
})();
