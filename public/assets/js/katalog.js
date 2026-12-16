/* Katalog: filter kategori (tombol + dropdown) dan pencarian instan, keduanya di browser (query PHP tidak berubah),
   plus tombol keranjang.
   Filter kategori meniru filter status di riwayat.php (pesanan-tools.js): buka/tutup dropdown, navigasi keyboard,
   pilihan disimpan di URL tanpa menambah riwayat browser. */
(() => {
  'use strict';

  const input = document.getElementById('cari-produk');
  const cards = [...document.querySelectorAll('.pcard')];
  const root = document.querySelector('[data-kf]');
  const kosong = document.querySelector('[data-kf-empty]');
  const judulEl = document.querySelector('[data-kf-judul]');
  const info = document.querySelector('[data-kf-info]');

  const state = { kat: 0, label: '', query: input ? input.value : '' };

  // ---------- 1. Dropdown filter kategori ----------
  const dd = root ? root.querySelector('[data-kf-dropdown]') : null;
  const trigger = dd ? dd.querySelector('[data-kf-trigger]') : null;
  const menu = dd ? dd.querySelector('[data-kf-menu]') : null;
  const labelEl = dd ? dd.querySelector('[data-kf-label]') : null;
  const items = menu ? [...menu.querySelectorAll('[role^="menuitem"]')] : [];

  const terbuka = () => !!dd && dd.classList.contains('is-open');

  const buka = (fokusOpsi) => {
    if (!dd || terbuka()) return;
    dd.classList.add('is-open');
    trigger.setAttribute('aria-expanded', 'true');
    if (fokusOpsi) {
      const target = items.find((i) => i.getAttribute('aria-checked') === 'true') || items[0];
      if (target) target.focus();
    }
  };

  const tutup = (fokusTombol) => {
    if (!terbuka()) return;
    dd.classList.remove('is-open');
    trigger.setAttribute('aria-expanded', 'false');
    if (fokusTombol) trigger.focus();
  };

  if (dd && trigger && menu) {
    trigger.addEventListener('click', (e) => {
      if (terbuka()) tutup(false);
      else buka(e.detail === 0);                 // detail 0 = diaktifkan lewat keyboard: langsung fokus ke opsi
    });
    trigger.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); buka(true); }
    });

    menu.addEventListener('keydown', (e) => {
      const i = items.indexOf(document.activeElement);
      let tujuan = null;
      if (e.key === 'ArrowDown') tujuan = items[(i + 1) % items.length];
      else if (e.key === 'ArrowUp') tujuan = items[(i - 1 + items.length) % items.length];
      else if (e.key === 'Home') tujuan = items[0];
      else if (e.key === 'End') tujuan = items[items.length - 1];
      else if (e.key === ' ' && i >= 0) { e.preventDefault(); items[i].click(); return; }   // opsi berupa <a>: Spasi tidak mengaktifkannya sendiri
      else if (e.key === 'Escape') { e.preventDefault(); tutup(true); return; }
      else if (e.key === 'Tab') { tutup(false); return; }
      if (tujuan) { e.preventDefault(); tujuan.focus(); }
    });

    document.addEventListener('click', (e) => { if (terbuka() && !dd.contains(e.target)) tutup(false); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && terbuka()) tutup(true); });
  }

  // ---------- 2. Terapkan filter kategori + pencarian ke kartu ----------
  const susunPesanKosong = () => {
    const q = state.query.trim();
    if (q && state.label) return { judul: 'Produk tidak ditemukan', teks: 'Tidak ada hasil untuk \u201C' + q + '\u201D pada kategori \u201C' + state.label + '\u201D.' };
    if (q) return { judul: 'Produk tidak ditemukan', teks: 'Tidak ada hasil untuk \u201C' + q + '\u201D. Coba kata kunci lain atau pilih kategori yang berbeda.' };
    if (state.label) return { judul: 'Belum ada produk', teks: 'Belum ada produk pada kategori \u201C' + state.label + '\u201D untuk saat ini.' };
    return { judul: 'Belum ada produk', teks: 'Belum ada produk untuk saat ini.' };
  };

  const terapkan = () => {
    const q = state.query.trim().toLowerCase();
    let tampil = 0;

    cards.forEach((c) => {
      const cocokKat = state.kat === 0 || Number(c.dataset.kategori) === state.kat;
      const cocokCari = c.dataset.cari.toLowerCase().includes(q);   // nama / kategori / ukuran (atribut data-cari)
      const ok = cocokKat && cocokCari;
      c.hidden = !ok;
      if (ok) tampil++;
    });

    if (judulEl) judulEl.textContent = state.label ? ' \u2014 ' + state.label : '';

    if (kosong) {
      const pesan = susunPesanKosong();
      const j = kosong.querySelector('[data-kf-empty-judul]');
      const t = kosong.querySelector('[data-kf-empty-teks]');
      if (j) j.textContent = pesan.judul;
      if (t) t.textContent = pesan.teks;
      kosong.hidden = tampil > 0 || cards.length === 0;
    }

    if (info) {
      info.textContent = tampil === 0
        ? susunPesanKosong().teks
        : 'Menampilkan ' + tampil + ' produk' + (state.label ? ' pada kategori ' + state.label : '') + '.';
    }
  };

  // ---------- 3. Pilih kategori ----------
  const pilihKategori = (item, { fokus = false } = {}) => {
    items.forEach((i) => i.setAttribute('aria-checked', i === item ? 'true' : 'false'));
    state.kat = Number(item.dataset.key) || 0;
    state.label = state.kat ? item.dataset.label : '';
    if (labelEl) labelEl.textContent = item.dataset.label;

    terapkan();
    tutup(fokus);

    // Simpan pilihan di URL (?kategori=ID, tanpa menambah riwayat browser) supaya tetap terpilih saat kembali dari halaman detail
    // dan tautan yang disalin ikut membawa kategorinya. Parameter & hash lain (mis. #cari-produk) dibiarkan.
    const params = new URLSearchParams(location.search);
    if (state.kat) params.set('kategori', state.kat);
    else params.delete('kategori');
    const qs = params.toString();
    history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
  };

  items.forEach((item) => item.addEventListener('click', (e) => {
    e.preventDefault();                           // tanpa JS tautan ini memuat ulang halaman dengan ?kategori=ID
    pilihKategori(item, { fokus: true });
  }));

  // Pencarian instan
  if (input) {
    input.addEventListener('input', () => { state.query = input.value; terapkan(); });

    // Datang dari menu "Cari Produk" (katalog.php#cari-produk): langsung fokus ke kolom cari
    const fokusCari = () => { if (location.hash === '#cari-produk') input.focus(); };
    fokusCari();
    window.addEventListener('hashchange', fokusCari);

    // Tombol Enter/Cari di keyboard HP: tutup keyboard supaya hasil pencarian terlihat
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') input.blur(); });
  }

  // Tautan "Lihat semua produk" pada keadaan kosong: kosongkan pencarian & kembali ke "Semua" tanpa muat ulang
  document.querySelectorAll('[data-kf-reset]').forEach((a) => a.addEventListener('click', (e) => {
    const semua = items.find((i) => Number(i.dataset.key) === 0);
    if (!semua) return;                           // tanpa dropdown: biarkan tautan memuat ulang halaman
    e.preventDefault();
    if (input) { input.value = ''; state.query = ''; }
    pilihKategori(semua);
    if (input) input.focus();
  }));

  // Keadaan awal: ikuti opsi yang sudah ditandai server (dari ?kategori=ID) dan isi kolom cari bila browser memulihkannya
  const awal = items.find((i) => i.getAttribute('aria-checked') === 'true');
  if (awal) {
    state.kat = Number(awal.dataset.key) || 0;
    state.label = state.kat ? awal.dataset.label : '';
  }
  terapkan();

  // ---------- 4. Tombol "+ Keranjang": beri umpan balik & cegah klik ganda ----------
  document.querySelectorAll('.pcard form').forEach((form) => {
    form.addEventListener('submit', (e) => {
      const btn = form.querySelector('.pbtn'), label = btn.querySelector('span');
      if (btn.classList.contains('is-loading')) return e.preventDefault();
      btn.dataset.label = label.textContent;
      label.textContent = 'Menambah…';
      btn.classList.add('is-loading');
    });
  });

  // Tombol Back browser: kembalikan tombol seperti semula, dan samakan kartu dengan isi kolom cari yang dipulihkan browser
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('.pbtn.is-loading').forEach((b) => {
      b.classList.remove('is-loading');
      b.querySelector('span').textContent = b.dataset.label || '+ Keranjang';
    });
    if (input && input.value !== state.query) { state.query = input.value; terapkan(); }
  });
})();