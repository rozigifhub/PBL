/* Navbar global: menu burger (HP / tablet, <= 900px).
   Panel memakai <details>, jadi buka/tutup lewat ikon burger sudah jalan TANPA file ini.
   File ini hanya menambah kenyamanan: panel menutup saat ketuk di luar panel, tekan Esc,
   layar dibesarkan ke ukuran desktop, atau halaman dibuka lagi lewat tombol Back. */
(() => {
  const burger = document.querySelector('.navbar__burger');
  if (!burger) return;

  const tutup = () => { burger.open = false; };

  // Ketuk tautan di dalam panel: tutup. Untuk tautan ke halaman lain tidak terasa, tetapi tautan ke halaman yang SAMA
  // (mis. "Cari Produk" -> katalog.php#cari-produk saat sudah di katalog) tidak memuat ulang halaman, sehingga panel akan menutupi isi halaman.
  burger.addEventListener('click', (e) => { if (e.target.closest('.navbar__panel a')) tutup(); });

  // Ketuk di luar panel. Latar gelap di bawah navbar adalah ::before milik <details> itu sendiri,
  // sehingga ketukan di sana tercatat dengan target = burger.
  document.addEventListener('click', (e) => {
    if (burger.open && (e.target === burger || !burger.contains(e.target))) tutup();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && burger.open) {
      tutup();
      burger.querySelector('summary').focus();
    }
  });

  // Layar dilebarkan (mis. HP diputar / jendela diperbesar): panel tidak boleh "tertinggal" terbuka
  window.matchMedia('(min-width: 901px)').addEventListener('change', (e) => { if (e.matches) tutup(); });

  // Tombol Back browser: halaman bisa dipulihkan dalam keadaan panel terbuka
  window.addEventListener('pageshow', tutup);
})();
