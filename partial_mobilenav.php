<?php
/**
 * Navigasi bawah untuk layar HP (<= 768px): tab bar Beranda / Transaksi / + / Laporan / Atur
 * plus lembar "Catat transaksi". Di Beranda tombol + memakai form Catat cepat yang sudah ada.
 *
 * Sertakan tepat sebelum </body> pada halaman terkunci, setelah script.js.
 * Butuh   : $koneksi, $UID (dari auth.php)
 * Opsional: $AKTIF = 'dashboard' | 'transaksi' | 'laporan' | 'pengaturan'
 */
$AKTIF = $AKTIF ?? '';
$menu_bawah = [
    'dashboard'  => ['index.php', 'fa-house', 'Beranda'],
    'transaksi'  => ['transaksi.php', 'fa-receipt', 'Transaksi'],
    'tambah'     => null,
    'laporan'    => ['laporan.php', 'fa-chart-line', 'Laporan'],
    'pengaturan' => ['pengaturan.php', 'fa-gear', 'Atur'],
];
?>
<?php if ($AKTIF !== 'dashboard'): ?>
<div class="mnav-scrim" id="mnavScrim"></div>

<div class="sheet-tambah" id="sheetTambah" role="dialog" aria-modal="true" aria-label="Catat transaksi">
    <div class="sheet-grip"></div>
    <div class="sheet-head">
        <h3>Catat transaksi</h3>
        <button type="button" class="sheet-close" id="sheetClose" aria-label="Tutup"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <form action="tambah.php" method="post" class="sheet-form">
        <?= csrf_field() ?>
        <?php require __DIR__ . '/partial_scan_struk.php'; ?>
        <?php $transaction_prefix = 's_'; $transaction_categories = ambil_kategori($koneksi, $UID); $transaction_scan = true; require __DIR__ . '/partial_transaction_fields.php'; ?>
    </form>
</div>
<?php endif; ?>

<nav class="mnav" aria-label="Navigasi utama">
    <?php foreach ($menu_bawah as $kunci => $menu): ?>
        <?php if (!$menu): ?>
            <button type="button" class="mnav-fab" id="mnavFab" aria-label="Catat transaksi"><i class="fas fa-plus" aria-hidden="true"></i></button>
        <?php else: [$tujuan, $ikon, $nama] = $menu; ?>
            <a href="<?= $tujuan ?>" class="mnav-item"<?= $AKTIF === $kunci ? ' aria-current="page"' : '' ?>><i class="fas <?= $ikon ?>" aria-hidden="true"></i><span><?= $nama ?></span></a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>

<script src="receipt-parser.js?v=<?= filemtime(__DIR__ . '/receipt-parser.js') ?>" defer></script>
<script src="scan-struk.js?v=<?= filemtime(__DIR__ . '/scan-struk.js') ?>" data-worker="scan-worker.js?v=<?= filemtime(__DIR__ . '/scan-worker.js') ?>" defer></script>

<script>
    (function () {
        var fab = document.getElementById('mnavFab');
        var sheet = document.getElementById('sheetTambah');
        var form = sheet ? sheet.querySelector('form') : document.querySelector('.catat-cepat form');
        if (!fab || !form) return;

        // fokus() harus langsung di dalam ketukan: iPhone hanya memunculkan keyboard bila begitu
        function mulaiCatat() {
            form.dispatchEvent(new Event('transaction:open'));
            var jumlah = form.elements.namedItem('jumlah');
            if (!jumlah.matches(':disabled')) jumlah.focus({ preventScroll: true });
        }

        if (!sheet) {
            fab.addEventListener('click', function () {
                window.scrollTo(0, 0);
                mulaiCatat();
            });
            return;
        }

        var scrim = document.getElementById('mnavScrim');
        function bukaSheet() {
            kunciLatar(true);
            sheet.classList.add('show');
            scrim.classList.add('show');
            mulaiCatat();
        }
        function tutupSheet() {
            sheet.classList.remove('show');
            scrim.classList.remove('show');
            kunciLatar(false);
            fab.focus({ preventScroll: true });
        }
        fab.addEventListener('click', bukaSheet);
        scrim.addEventListener('click', tutupSheet);
        document.getElementById('sheetClose').addEventListener('click', tutupSheet);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && sheet.classList.contains('show')) tutupSheet();
        });
    })();
</script>
