/**
 * Perilaku kecil halaman Kelola Admin (admin/akun-admin.php). Hanya mengatur tampilan di browser;
 * validasi password yang sebenarnya tetap dilakukan server (akun-admin.php), jadi tidak ada yang diblokir di sini.
 *
 * 1. Tombol lihat/sembunyikan password ([data-ak-eye]) — ikon mata ditukar lewat aria-pressed (CSS: admin-akun.css).
 * 2. Petunjuk kecocokan password: form [data-ak-match] berisi [data-ak-pw], [data-ak-pw2], dan teks petunjuk [data-ak-hint].
 * 3. Panel "Reset Password" (<details class="ak-reset">): hanya satu yang terbuka sekaligus, dan kolom pertamanya langsung difokus.
 */
(() => {
    "use strict";

    // ---------- 1. Lihat / sembunyikan password ----------
    document.querySelectorAll("[data-ak-eye]").forEach((tombol) => {
        const input = document.getElementById(tombol.getAttribute("aria-controls"));
        if (!input) return;

        tombol.addEventListener("click", () => {
            const tampil = input.type === "password";
            const label = tampil ? "Sembunyikan password" : "Tampilkan password";
            input.type = tampil ? "text" : "password";
            tombol.setAttribute("aria-pressed", String(tampil));
            tombol.setAttribute("aria-label", label);
            tombol.title = label;
        });
    });

    // ---------- 2. Petunjuk kecocokan password ----------
    document.querySelectorAll("form[data-ak-match]").forEach((form) => {
        const pw    = form.querySelector("[data-ak-pw]");
        const pw2   = form.querySelector("[data-ak-pw2]");
        const hint  = form.querySelector("[data-ak-hint]");
        if (!pw || !pw2 || !hint) return;

        const teksAwal = hint.textContent;

        const periksa = () => {
            hint.classList.remove("is-ok", "is-bad");
            if (pw2.value === "") {
                hint.textContent = teksAwal;
            } else if (pw.value === pw2.value) {
                hint.textContent = "Password sudah cocok.";
                hint.classList.add("is-ok");
            } else {
                hint.textContent = "Konfirmasi belum sama dengan password.";
                hint.classList.add("is-bad");
            }
        };

        pw.addEventListener("input", periksa);
        pw2.addEventListener("input", periksa);
    });

    // ---------- 3. Satu panel Reset Password terbuka sekaligus ----------
    const panel = Array.from(document.querySelectorAll("details.ak-reset"));
    panel.forEach((d) => {
        d.addEventListener("toggle", () => {
            if (!d.open) return;
            panel.forEach((lain) => { if (lain !== d) lain.open = false; });
            const pertama = d.querySelector("input[type='password'], input[type='text']");
            if (pertama) pertama.focus();
        });
    });
})();
