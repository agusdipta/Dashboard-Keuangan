<?php
/**
 * Navigasi samping untuk layar lebar (di HP digantikan tab bar partial_mobilenav.php).
 *
 * Butuh   : $USER (dari auth.php)
 * Opsional: $AKTIF = 'dashboard' | 'transaksi' | 'laporan' | 'pengaturan'
 */
$AKTIF = $AKTIF ?? '';
$menu_samping = [
    'dashboard'  => ['index.php', 'fa-house', 'Beranda'],
    'transaksi'  => ['transaksi.php', 'fa-receipt', 'Transaksi'],
    'laporan'    => ['laporan.php', 'fa-chart-line', 'Laporan'],
    'pengaturan' => ['pengaturan.php', 'fa-gear', 'Atur'],
];
?>
<nav class="sidebar" aria-label="Navigasi utama">
    <p class="sidebar-merek"><i class="fas fa-wallet" aria-hidden="true"></i> <span>FinTrack</span></p>
    <ul class="sidebar-menu">
        <?php foreach ($menu_samping as $kunci => [$tujuan, $ikon, $nama]): ?>
            <li><a href="<?= $tujuan ?>"<?= $AKTIF === $kunci ? ' aria-current="page"' : '' ?>><i class="fas <?= $ikon ?>" aria-hidden="true"></i> <span><?= $nama ?></span></a></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($AKTIF !== 'dashboard'): ?>
        <a class="sidebar-catat" href="index.php#catat"><i class="fas fa-plus" aria-hidden="true"></i> <span>Catat</span></a>
    <?php endif; ?>
    <div class="sidebar-akun">
        <span class="avatar" aria-hidden="true"><?= e(inisial($USER['nama_lengkap'])) ?></span>
        <span class="sidebar-akun-nama"><b><?= e($USER['nama_lengkap']) ?></b><?php if ($USER['peran'] === 'admin'): ?><small>admin</small><?php endif; ?></span>
        <a href="logout.php" class="sidebar-keluar" title="Keluar" aria-label="Keluar"><i class="fas fa-right-from-bracket" aria-hidden="true"></i></a>
    </div>
</nav>
