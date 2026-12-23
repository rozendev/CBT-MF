<?php
/**
 * Bar identitas sekolah. Dipakai di SEMUA halaman bundle supaya siswa selalu
 * melihat ini lembar ujian sekolahnya, bukan halaman uji coba.
 *
 * Variabel: $school (name/tagline/logo). Logo boleh kosong — barnya tetap rapi
 * tanpa gambar, jadi sekolah yang belum mengunggah logo tidak dapat kotak rusak.
 */
$school = ($school ?? []) + ['name' => 'CBT', 'tagline' => '', 'logo' => ''];
?>
<header class="k-appbar">
    <div class="k-appbar__inner">
    <?php if ($school['logo'] !== ''): ?>
        <img class="k-appbar__logo" src="<?= esc($school['logo']) ?>" alt="">
    <?php else: ?>
        <span class="k-appbar__emblem" aria-hidden="true">
            <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 5h13l5 5v17H7z"/><path d="M19 5v6h6M11 15h10M11 20h7"/></svg>
        </span>
    <?php endif; ?>
    <div class="k-appbar__id">
        <div class="k-appbar__school"><?= esc($school['name']) ?></div>
        <?php if ($school['tagline'] !== ''): ?>
            <div class="k-appbar__tagline"><?= esc($school['tagline']) ?></div>
        <?php endif; ?>
    </div>
    <span class="k-appbar__context">Ruang ujian</span>
    </div>
</header>
