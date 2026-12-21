<?php
/**
 * Komponen UI yang dipakai ulang di halaman login & register.
 * Ubah tampilan field/ikon cukup di file ini + assets/css/style.css.
 */

/** Ikon SVG inline (warna mengikuti CSS). Tambah ikon baru di array ini. */
function icon(string $name): string
{
    static $icons = [
        'user'  => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><circle cx="16" cy="9" r="5.5"/><path d="M5.5 28c0-6 3.5-9 7-9h7c3.5 0 7 3 7 9z"/></svg>',
        'lock'  => '<svg viewBox="0 0 32 32" aria-hidden="true"><path d="M10 14v-4a6 6 0 0 1 12 0v4" fill="none" stroke="currentColor" stroke-width="2.2"/><rect x="5" y="13" width="22" height="16" rx="2.5" fill="currentColor"/><circle cx="16" cy="19.5" r="2.4" fill="#fff"/><path d="M16 21.5v4" stroke="#fff" stroke-width="1.8"/></svg>',
        'mail'  => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><rect x="3.5" y="7" width="25" height="18" rx="2.5"/><path d="M4.5 9.5 16 18l11.5-8.5"/></svg>',
        'eye'   => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M2.5 16S8 7 16 7s13.5 9 13.5 9-5.5 9-13.5 9S2.5 16 2.5 16z"/><circle cx="16" cy="16" r="4"/></svg>',
        'eye-off' => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M2.5 16S8 7 16 7s13.5 9 13.5 9-5.5 9-13.5 9S2.5 16 2.5 16z"/><circle cx="16" cy="16" r="4"/><path d="M5 27 27 5"/></svg>',
        'phone' => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><rect x="9" y="3.5" width="14" height="25" rx="3"/><path d="M14 24.5h4"/></svg>',
        'id'    => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><rect x="3" y="7" width="26" height="18" rx="2.5"/><circle cx="11" cy="14.5" r="3"/><path d="M6.5 21.5c.8-2.6 2.6-3.5 4.5-3.5s3.7.9 4.5 3.5M19 13.5h6M19 18h6"/></svg>',
        'profile' => '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><circle cx="16" cy="16" r="12.5"/><circle cx="16" cy="12.5" r="4"/><path d="M7.5 25c1.6-4 4.8-5.5 8.5-5.5s6.9 1.5 8.5 5.5"/></svg>',
        'arrow' => '<svg viewBox="0 0 48 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12h43M35 3l10 9-10 9"/></svg>',
    ];
    return $icons[$name] ?? '';
}

/**
 * Cetak satu kolom form (label + input).
 * $name harus sama dengan nama field yang dibaca back-end ($_POST[...]).
 * $opts: type | icon (user, lock, mail, id, profile, phone) | value | attrs (atribut HTML tambahan, ditulis developer).
 * Kolom type=password otomatis diberi tombol lihat/sembunyikan (perilakunya ada di assets/js/auth.js).
 */
function field(string $label, string $name, string $placeholder, array $opts = []): void
{
    static $i = 0; // nomor urut -> animasi muncul bertahap
    $e     = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $type  = $opts['type'] ?? 'text';
    $value = $type === 'password' ? '' : ($opts['value'] ?? ''); // password tidak pernah diisi ulang
    $icon  = isset($opts['icon']) ? icon($opts['icon']) : '';

    // Tombol lihat/sembunyikan password: type=button, tanpa name -> tidak ikut terkirim & tidak memicu submit
    $toggle = $type === 'password'
        ? '<button type="button" class="toggle-pw" aria-controls="f-' . $e($name) . '" aria-pressed="false"'
          . ' aria-label="Tampilkan password" title="Tampilkan password">'
          . '<span class="toggle-pw__show">' . icon('eye') . '</span>'
          . '<span class="toggle-pw__hide">' . icon('eye-off') . '</span></button>'
        : '';

    echo '<div class="field" style="--i:' . $i++ . '">'
       . '<label class="field__label" for="f-' . $e($name) . '">' . $e($label) . '</label>'
       . '<div class="input-box">' . $icon
       . '<input id="f-' . $e($name) . '" type="' . $e($type) . '" name="' . $e($name) . '"'
       . ' placeholder="' . $e($placeholder) . '" value="' . $e($value) . '" required ' . ($opts['attrs'] ?? '') . '>'
       . $toggle
       . '</div></div>';
}