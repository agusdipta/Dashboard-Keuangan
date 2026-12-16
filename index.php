<?php
require __DIR__ . '/auth.php';
$AKTIF = 'dashboard';

// Periode bulan ini & bulan lalu
$bulan_ini  = (int) date('m');
$tahun_ini  = (int) date('Y');
$bulan_lalu = (int) date('m', strtotime('first day of -1 month'));

/** Ambil transaksi satu bulan milik satu user, beserta data kategorinya. */
function transaksi_bulan(PDO $koneksi, int $user_id, int $bulan, int $tahun): array
{
    $stmt = $koneksi->prepare(
        "SELECT t.*, k.nama AS kategori_nama, k.ikon AS kategori_ikon, k.warna AS kategori_warna
         FROM transaksi t
         LEFT JOIN kategori k ON k.id = t.kategori_id
         WHERE t.user_id = ? AND EXTRACT(MONTH FROM t.tanggal) = ? AND EXTRACT(YEAR FROM t.tanggal) = ?
         ORDER BY t.tanggal DESC, t.id DESC"
    );
    $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    $stmt->bindValue(2, $bulan, PDO::PARAM_INT);
    $stmt->bindValue(3, $tahun, PDO::PARAM_INT);
    $stmt->execute();
    $res = $stmt;
    $rows = [];
    while ($row = $res->fetch()) {
        $rows[] = $row;
    }
    $stmt->closeCursor();
    return $rows;
}

/** Jumlahkan pemasukan & pengeluaran dari sekumpulan baris transaksi. */
function ringkas_transaksi(array $rows): array
{
    $masuk = 0;
    $keluar = 0;
    foreach ($rows as $r) {
        if ($r['tipe'] === 'pemasukan') {
            $masuk += $r['jumlah'];
        } else {
            $keluar += $r['jumlah'];
        }
    }
    return [$masuk, $keluar];
}

/** Kalimat perbandingan saldo dengan akhir bulan lalu, mis. "24,2% di atas akhir November". */
function trend_teks(float $now, float $prev, string $bulan_lalu): string
{
    if ($prev == 0.0) {
        return '';
    }
    $delta = ($now - $prev) / abs($prev) * 100;
    if (abs($delta) < 0.05) {
        return "Sama dengan akhir $bulan_lalu";
    }
    return number_format(abs($delta), 1, ',', '.') . '% ' . ($delta > 0 ? 'di atas' : 'di bawah') . " akhir $bulan_lalu";
}

$tx_ini  = transaksi_bulan($koneksi, $UID, $bulan_ini, $tahun_ini);

[$total_pemasukan_ini, $total_pengeluaran_ini]   = ringkas_transaksi($tx_ini);

// Saldo kumulatif: semua transaksi sampai hari ini; pembanding = saldo di akhir bulan lalu
$saldo_akhir_ini  = saldo_sebelum($koneksi, $UID, date('Y-m-d', strtotime('+1 day')));
$saldo_akhir_lalu = saldo_sebelum($koneksi, $UID, date('Y-m-01'));
$trend = trend_teks((float) $saldo_akhir_ini, (float) $saldo_akhir_lalu, NAMA_BULAN[$bulan_lalu]);

$nama_depan = strtok(trim($USER['nama_lengkap']), ' ') ?: 'kamu';
$hari_ini_teks = NAMA_HARI[(int) date('w')] . ', ' . date('j') . ' ' . NAMA_BULAN[$bulan_ini];

// Catatan bulan ini: kategori terbesar, porsi terpakai, transaksi tanpa kategori
$per_kategori = [];
$tanpa_kategori = 0;
foreach ($tx_ini as $r) {
    if (!$r['kategori_id']) {
        $tanpa_kategori++;
    }
    if ($r['tipe'] === 'pengeluaran') {
        $nama = $r['kategori_nama'] ?: 'Tanpa kategori';
        $per_kategori[$nama] = ($per_kategori[$nama] ?? 0) + (float) $r['jumlah'];
    }
}
arsort($per_kategori);
$sisa_hari = (int) date('t') - (int) date('j');

if ($per_kategori) {
    $kat_terbesar = array_key_first($per_kategori);
    $catatan_kategori = $kat_terbesar . ' paling banyak: ' . rupiah($per_kategori[$kat_terbesar])
        . ' (' . number_format($per_kategori[$kat_terbesar] / $total_pengeluaran_ini * 100, 0) . '%)';
} else {
    $catatan_kategori = 'Belum ada pengeluaran bulan ini';
}
$catatan_terpakai = $total_pemasukan_ini > 0
    ? 'Baru ' . number_format(min(100, $total_pengeluaran_ini / $total_pemasukan_ini * 100), 0) . "% pemasukan terpakai. Sisa $sisa_hari hari."
    : "Belum ada pemasukan bulan ini. Sisa $sisa_hari hari.";

$daftar_kategori = ambil_kategori($koneksi, $UID);
$flash = get_flash();

// Riwayat di Beranda hanya pratinjau, dikelompokkan per hari — sisanya di halaman Transaksi
const RIWAYAT_MAKS = 6;
$rentang_ini = 'tanggal_mulai=' . date('Y-m-01') . '&tanggal_akhir=' . date('Y-m-t');
$riwayat_hari = kelompok_per_hari(array_slice($tx_ini, 0, RIWAYAT_MAKS));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Beranda — FinTrack</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
    <script>(function(){try{var t=localStorage.getItem("appTheme");if(!t)t=window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);}catch(e){}})();</script>
</head>
<body>
    <div class="app-container">
        <nav class="sidebar">
            <div class="sidebar-header">
                <h3><i class="fas fa-wallet"></i> <span>FinTrack</span></h3>
            </div>
            <ul class="sidebar-menu">
                <li class="active"><a href="index.php"><i class="fas fa-home"></i> <span>Beranda</span></a></li>
                <li><a href="transaksi.php"><i class="fas fa-receipt"></i> <span>Transaksi</span></a></li>
                <li><a href="laporan.php"><i class="fas fa-chart-line"></i> <span>Laporan</span></a></li>
                <li><a href="pengaturan.php"><i class="fas fa-cog"></i> <span>Pengaturan</span></a></li>
            </ul>
        </nav>

        <main class="content">
            <header class="content-header">
                <?= topbar_user($USER) ?>
                <p class="sapa-tgl"><?= e($hari_ini_teks) ?></p>
                <h1>Halo, <?= e($nama_depan) ?></h1>
                <section class="saldo" aria-label="Saldo">
                    <div>
                        <h2 class="saldo-label">Saldo kamu</h2>
                        <p class="saldo-amount"><?= rupiah($saldo_akhir_ini) ?></p>
                    </div>
                    <dl class="saldo-split">
                        <div><dt>Masuk</dt><dd><?= rupiah($total_pemasukan_ini) ?></dd></div>
                        <div><dt>Keluar</dt><dd><?= rupiah($total_pengeluaran_ini) ?></dd></div>
                    </dl>
                    <?php if ($trend): ?><p class="saldo-trend"><?= e($trend) ?></p><?php endif; ?>
                </section>
            </header>

            <?php if ($flash && $flash['tipe'] === 'tercatat'): ?>
                <div class="app-flash tercatat" role="status">
                    <span class="tercatat-cap">Tercatat</span>
                    <p><?= e($flash['pesan']) ?></p>
                </div>
            <?php elseif ($flash): ?>
                <div class="alert alert-<?= e($flash['tipe']) ?> app-flash">
                    <i class="fas fa-<?= $flash['tipe'] === 'success' ? 'circle-check' : 'circle-exclamation' ?>"></i>
                    <?= e($flash['pesan']) ?>
                </div>
            <?php endif; ?>

            <div class="beranda-grid">
                <section class="catat-cepat" aria-labelledby="catatJudul">
                    <h2 id="catatJudul" class="catat-cepat-judul">Catat cepat</h2>
                    <form action="tambah.php" method="post" class="transaction-form">
                        <?= csrf_field() ?>
                        <?php $scan_mulai_manual = true; require __DIR__ . '/partial_scan_struk.php'; ?>
                        <?php $transaction_prefix = ''; $transaction_categories = $daftar_kategori; require __DIR__ . '/partial_transaction_fields.php'; ?>
                    </form>
                </section>

                <div>
                    <section class="dash-section" aria-labelledby="catatanJudul">
                        <h2 id="catatanJudul" class="dash-section-title">Catatan <?= e(NAMA_BULAN[$bulan_ini]) ?></h2>
                        <ul class="catatan-list">
                            <li><?= e($catatan_kategori) ?></li>
                            <li><?= e($catatan_terpakai) ?></li>
                            <?php if ($tanpa_kategori > 0): ?>
                                <li><?= $tanpa_kategori ?> transaksi belum berkategori. <a href="<?= e('transaksi.php?' . $rentang_ini) ?>">Rapikan</a></li>
                            <?php else: ?>
                                <li>Rata-rata pengeluaran <?= rupiah($total_pengeluaran_ini / (int) date('j')) ?> per hari.</li>
                            <?php endif; ?>
                        </ul>
                        <div class="catatan-aksi">
                            <a class="link-btn" href="laporan.php"><i class="fas fa-chart-line" aria-hidden="true"></i> Laporan lengkap</a>
                            <button type="button" class="link-btn" id="exportCurrentMonth"><i class="fas fa-download" aria-hidden="true"></i> Ekspor PDF bulan ini</button>
                        </div>
                    </section>

                    <section class="dash-section" aria-labelledby="riwayatJudul">
                        <div class="dash-section-head">
                            <h2 id="riwayatJudul" class="dash-section-title">Riwayat</h2>
                            <?php if ($tx_ini): ?>
                                <a class="card-link" href="<?= e('transaksi.php?' . $rentang_ini) ?>">Lihat semua (<?= count($tx_ini) ?>)</a>
                            <?php endif; ?>
                        </div>
                        <?php if (!$riwayat_hari): ?>
                            <p class="empty-state"><i class="fas fa-receipt"></i> Belum ada transaksi bulan ini.</p>
                        <?php endif; ?>
                        <?php foreach ($riwayat_hari as $tgl => $hari): ?>
                            <?= judul_hari($tgl, $hari['total']) ?>
                            <?php foreach ($hari['rows'] as $r): ?>
                                <?= tx_item($r, 'index.php') ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </section>
                </div>
            </div>
        </main>
    </div>

    <!-- Form untuk ekspor PDF (tersembunyi) -->
    <form id="pdfFormCurrentMonth" action="generate_pdf_html.php" method="post" target="_blank" style="display: none;">
        <?= csrf_field() ?>
        <input type="hidden" name="tanggal_mulai" value="<?= date('Y-m-01') ?>">
        <input type="hidden" name="tanggal_akhir" value="<?= date('Y-m-t') ?>">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <script>
        // Saring pilihan kategori sesuai tipe transaksi
        (function () {
            const tipe = document.getElementById('tipe');
            const kategori = document.getElementById('kategori_id');
            if (!tipe || !kategori) return;
            const semua = Array.from(kategori.options)
                .filter(o => o.value !== '')
                .map(o => ({ value: o.value, text: o.textContent.trim(), tipe: o.dataset.tipe }));
            function sync() {
                const t = tipe.value;
                const sebelumnya = kategori.value;
                kategori.innerHTML = '<option value="">— Tanpa kategori —</option>';
                semua.filter(o => o.tipe === t).forEach(o => {
                    const opt = document.createElement('option');
                    opt.value = o.value;
                    opt.textContent = o.text;
                    if (o.value === sebelumnya) opt.selected = true;
                    kategori.appendChild(opt);
                });
            }
            tipe.addEventListener('change', sync);
            sync();
        })();

        // Ekspor PDF bulan ini
        document.getElementById('exportCurrentMonth').addEventListener('click', function () {
            document.getElementById('pdfFormCurrentMonth').submit();
        });
    </script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
