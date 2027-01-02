<?php
/**
 * Navigasi bawah untuk layar HP (<= 768px): tab bar Beranda / Transaksi / Foto struk / Laporan / Atur
 * plus lembar "Catat transaksi". Di Beranda tombol kamera memakai form Catat cepat yang sudah ada.
 *
 * Sertakan tepat sebelum </body> pada halaman terkunci, setelah script.js.
 * Butuh   : $koneksi, $UID (dari auth.php)
 * Opsional: $AKTIF = 'dashboard' | 'transaksi' | 'laporan' | 'pengaturan'
 */
$AKTIF = $AKTIF ?? '';
$menu_bawah = [
    'dashboard'  => ['index.php', 'fa-house', 'Beranda'],
    'transaksi'  => ['transaksi.php', 'fa-receipt', 'Transaksi'],
    'foto'       => null,
    'laporan'    => ['laporan.php', 'fa-chart-line', 'Laporan'],
    'pengaturan' => ['pengaturan.php', 'fa-gear', 'Atur'],
];
?>
<div class="mnav-scrim" id="mnavScrim"></div>

<?php if ($AKTIF !== 'dashboard'): ?>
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
            <button type="button" class="mnav-fab" id="mnavFab" aria-label="Foto struk"><i class="fas fa-camera" aria-hidden="true"></i></button>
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
        var scrim = document.getElementById('mnavScrim');
        var sheet = document.getElementById('sheetTambah');
        var form = sheet ? sheet.querySelector('form') : document.querySelector('.catat-cepat form');
        if (!fab || !form) return;
        var tombol = function (nama) { return form.querySelector('[data-' + nama + ']'); };
        // Di Beranda yang naik hanya panel fotonya; isiannya tetap di Catat cepat
        var lembar = sheet || tombol('scan-struk');

        function buka() {
            kunciLatar(true);
            lembar.classList.add('show');
            scrim.classList.add('show');
        }
        function tutup() {
            if (!lembar.classList.contains('show')) return;
            lembar.classList.remove('show');
            scrim.classList.remove('show');
            kunciLatar(false);
            fab.focus({ preventScroll: true });
        }
        var batal = sheet ? tutup : function () { tombol('scan-tutup').click(); };

        if (sheet) {
            document.getElementById('sheetClose').addEventListener('click', tutup);
            tombol('scan-tutup').addEventListener('click', tutup);
        } else {
            form.addEventListener('transaction:mode', function (e) {
                if (e.detail === 'photo' && window.matchMedia('(max-width: 768px)').matches) return buka();
                var terbuka = lembar.classList.contains('show');
                tutup();
                if (terbuka && e.detail === 'review') window.scrollTo(0, 0); // totalnya masuk ke kotak Rp di atas
            });
        }
        // Kamera harus dibuka langsung di dalam ketukan; bila dibatalkan, lembarnya sudah menunggu
        fab.addEventListener('click', function () {
            if (sheet) buka();
            tombol('transaction-photo').click();
            tombol('scan-camera').click();
            tombol('scan-camera').focus({ preventScroll: true });
        });
        scrim.addEventListener('click', batal);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && lembar.classList.contains('show')) batal();
        });
    })();
</script>
