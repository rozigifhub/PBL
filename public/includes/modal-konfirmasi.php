<?php
/**
 * Modal konfirmasi bersama (pengganti window.confirm) — satu elemen <dialog> untuk seluruh halaman.
 *
 * Pemakaian di halaman (3 baris):
 *   <head>   <link rel="stylesheet" href="/assets/css/modal-konfirmasi.css?v=...">
 *            <script src="/assets/js/modal-konfirmasi.js?v=..." defer></script>
 *   <body>   sebelum </body>:  require __DIR__ . "/../includes/modal-konfirmasi.php";
 *
 * Cara memakainya ada di komentar assets/js/modal-konfirmasi.js (atribut data-konfirmasi pada <form> atau tombol submit).
 * Teks judul, pesan, dan tombol diisi oleh JS setiap kali modal dibuka; isi di bawah hanya nilai awal.
 */
?>
<dialog id="dlg-konfirmasi" class="dlg-konf" aria-labelledby="dlg-konfirmasi-judul" aria-describedby="dlg-konfirmasi-pesan">
    <div class="dlg-konf__kotak">
        <h2 class="dlg-konf__judul" id="dlg-konfirmasi-judul">Konfirmasi</h2>
        <p class="dlg-konf__pesan" id="dlg-konfirmasi-pesan"></p>
        <div class="dlg-konf__aksi">
            <button type="button" class="dlg-konf__btn dlg-konf__btn--batal" data-dlg-batal>Batal</button>
            <button type="button" class="dlg-konf__btn dlg-konf__btn--ya" data-dlg-ya>Ya, lanjutkan</button>
        </div>
    </div>
</dialog>
