<?php
require __DIR__ . '/auth.php';
$AKTIF = 'laporan';

// Filter tanggal (validasi format YYYY-MM-DD)
$tanggal_mulai = $_GET['tanggal_mulai'] ?? date('Y-m-01');
$tanggal_akhir = $_GET['tanggal_akhir'] ?? date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_mulai)) {
    $tanggal_mulai = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_akhir)) {
    $tanggal_akhir = date('Y-m-t');
}

// Total pemasukan & pengeluaran pada periode
$stmt = $koneksi->prepare(
    "SELECT COALESCE(SUM(CASE WHEN tipe = 'pemasukan'   THEN jumlah END), 0) AS masuk,
            COALESCE(SUM(CASE WHEN tipe = 'pengeluaran' THEN jumlah END), 0) AS keluar
     FROM transaksi
     WHERE user_id = ? AND tanggal BETWEEN ? AND ?"
);
$stmt->bindValue(1, $UID, PDO::PARAM_INT);
$stmt->bindValue(2, $tanggal_mulai, PDO::PARAM_STR);
$stmt->bindValue(3, $tanggal_akhir, PDO::PARAM_STR);
$stmt->execute();
$tot = $stmt->fetch();
$stmt->closeCursor();
$total_pemasukan   = (float) $tot['masuk'];
$total_pengeluaran = (float) $tot['keluar'];

// Saldo awal periode = saldo awal (Pengaturan) + semua transaksi sebelum tanggal mulai
$saldo_awal  = saldo_sebelum($koneksi, $UID, $tanggal_mulai);
$arus_kas    = $total_pemasukan - $total_pengeluaran;
$saldo_akhir = $saldo_awal + $arus_kas;

// Rincian pengeluaran per kategori (daftar peringkat)
$stmt = $koneksi->prepare(
    "SELECT COALESCE(k.nama, 'Tanpa Kategori') AS nama,
            COALESCE(k.ikon, 'fa-tag')        AS ikon,
            COALESCE(k.warna, '#9e9e9e')      AS warna,
            SUM(t.jumlah)                     AS total
     FROM transaksi t
     LEFT JOIN kategori k ON k.id = t.kategori_id
     WHERE t.user_id = ? AND t.tipe = 'pengeluaran' AND t.tanggal BETWEEN ? AND ?
     GROUP BY k.id, k.nama, k.ikon, k.warna
     ORDER BY total DESC"
);
$stmt->bindValue(1, $UID, PDO::PARAM_INT);
$stmt->bindValue(2, $tanggal_mulai, PDO::PARAM_STR);
$stmt->bindValue(3, $tanggal_akhir, PDO::PARAM_STR);
$stmt->execute();
$res = $stmt;
$semua_kategori = [];
while ($row = $res->fetch()) {
    $semua_kategori[] = $row;
}
$stmt->closeCursor();

// 5 kategori teratas; sisanya digabung jadi satu baris "Lainnya"
$rincian = array_slice($semua_kategori, 0, 5);
$sisa    = array_slice($semua_kategori, 5);
if ($sisa) {
    $rincian[] = [
        'nama'  => 'Lainnya (' . count($sisa) . ' kategori)',
        'ikon'  => 'fa-ellipsis',
        'warna' => '#9aa4b2',
        'total' => array_sum(array_map(static fn($r) => (float) $r['total'], $sisa)),
    ];
}

$flash = get_flash();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Laporan — FinTrack</title>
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
                <li><a href="index.php"><i class="fas fa-home"></i> <span>Beranda</span></a></li>
                <li><a href="transaksi.php"><i class="fas fa-receipt"></i> <span>Transaksi</span></a></li>
                <li class="active"><a href="laporan.php"><i class="fas fa-chart-line"></i> <span>Laporan</span></a></li>
                <li><a href="pengaturan.php"><i class="fas fa-cog"></i> <span>Pengaturan</span></a></li>
            </ul>
        </nav>

        <main class="content">
            <header class="content-header">
                <?= topbar_user($USER) ?>
                <h1>Laporan</h1>
            </header>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['tipe']) ?> app-flash">
                    <i class="fas fa-<?= $flash['tipe'] === 'success' ? 'circle-check' : 'circle-exclamation' ?>"></i>
                    <?= e($flash['pesan']) ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <h2>Periode</h2>
                    <a class="lihat-semua" href="<?= e("transaksi.php?tanggal_mulai=$tanggal_mulai&tanggal_akhir=$tanggal_akhir") ?>">Lihat transaksinya <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                </div>
                <div class="card-body">
                    <form action="laporan.php" method="get" class="filter-form">
                        <div class="form-group">
                            <label for="tanggal_mulai" class="form-label">Dari tanggal</label>
                            <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai" value="<?= e($tanggal_mulai) ?>">
                        </div>
                        <div class="form-group">
                            <label for="tanggal_akhir" class="form-label">Sampai tanggal</label>
                            <input type="date" class="form-control" id="tanggal_akhir" name="tanggal_akhir" value="<?= e($tanggal_akhir) ?>">
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">Terapkan</button>
                            <button type="button" id="exportPDF" class="btn btn-outline-primary"><i class="fas fa-file-pdf" aria-hidden="true"></i> Ekspor PDF</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="laporan-grid">
                <section class="card" aria-labelledby="ringkasJudul">
                    <div class="card-header">
                        <h2 id="ringkasJudul">Ringkasan</h2>
                        <span class="card-sub"><?= e(label_hari($tanggal_mulai)) ?> – <?= e(label_hari($tanggal_akhir)) ?></span>
                    </div>
                    <div class="card-body">
                        <dl class="ringkas-list">
                            <div><dt>Saldo awal</dt><dd><?= rupiah($saldo_awal) ?></dd></div>
                            <div><dt>Pemasukan</dt><dd class="income-text">+ <?= rupiah($total_pemasukan) ?></dd></div>
                            <div><dt>Pengeluaran</dt><dd>− <?= rupiah($total_pengeluaran) ?></dd></div>
                            <div><dt>Arus kas bersih</dt><dd><?= $arus_kas >= 0 ? '+' : '−' ?> <?= rupiah(abs($arus_kas)) ?></dd></div>
                        </dl>
                        <div class="saldo-akhir">
                            <span class="form-label" id="saldoAkhirLabel">Saldo akhir</span>
                            <div class="rp-box" role="group" aria-labelledby="saldoAkhirLabel">
                                <span aria-hidden="true">Rp</span>
                                <output><?= number_format($saldo_akhir, 0, ',', '.') ?></output>
                            </div>
                            <p class="terbilang"><span class="terbilang-label">Terbilang</span><span class="terbilang-teks" data-terbilang="<?= (int) round($saldo_akhir) ?>"></span></p>
                        </div>
                    </div>
                </section>

                <section class="card" aria-labelledby="bandingJudul">
                    <div class="card-header">
                        <h2 id="bandingJudul">Masuk dan keluar</h2>
                    </div>
                    <div class="card-body banding">
                        <?php $terbesar = max($total_pemasukan, $total_pengeluaran, 1); ?>
                        <div class="banding-item masuk">
                            <div class="banding-head"><span>Pemasukan</span><b class="income-text"><?= rupiah($total_pemasukan) ?></b></div>
                            <div class="banding-bar"><span style="width: <?= round($total_pemasukan / $terbesar * 100, 1) ?>%"></span></div>
                        </div>
                        <div class="banding-item">
                            <div class="banding-head"><span>Pengeluaran</span><b><?= rupiah($total_pengeluaran) ?></b></div>
                            <div class="banding-bar"><span style="width: <?= round($total_pengeluaran / $terbesar * 100, 1) ?>%"></span></div>
                        </div>
                        <p class="banding-catatan">
                            <?php if ($total_pemasukan > 0): ?>
                                Pengeluaran <?= number_format($total_pengeluaran / $total_pemasukan * 100, 0) ?>% dari pemasukan.
                            <?php else: ?>
                                Belum ada pemasukan pada periode ini.
                            <?php endif; ?>
                        </p>
                    </div>
                </section>
            </div>

            <section class="card" aria-labelledby="katJudul">
                <div class="card-header">
                    <h2 id="katJudul">Pengeluaran per kategori</h2>
                    <span class="card-sub"><?= rupiah($total_pengeluaran) ?></span>
                </div>
                <div class="card-body">
                    <?php if ($rincian): ?>
                        <div class="kat-list">
                            <?php foreach ($rincian as $r):
                                $persen = $total_pengeluaran > 0 ? $r['total'] / $total_pengeluaran * 100 : 0;
                                $pct_txt = $persen >= 0.5 ? number_format($persen, 0) . '%' : ($persen > 0 ? '<1%' : '0%');
                            ?>
                                <div class="kat-item">
                                    <div class="kat-item-head">
                                        <span class="kategori-chip" style="--kat:<?= e($r['warna']) ?>"><i class="fas <?= e($r['ikon']) ?>" aria-hidden="true"></i> <?= e($r['nama']) ?></span>
                                        <span class="kat-item-amt"><?= rupiah((float) $r['total']) ?></span>
                                    </div>
                                    <div class="kat-item-track">
                                        <div class="kat-item-bar"><span style="width: <?= max(2, round($persen, 1)) ?>%; background: <?= e($r['warna']) ?>;"></span></div>
                                        <span class="kat-item-pct"><?= $pct_txt ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="empty-state">Belum ada pengeluaran pada periode ini.</p>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>

    <!-- Form untuk ekspor PDF (tersembunyi) -->
    <form id="pdfForm" action="generate_pdf_html.php" method="post" target="_blank" style="display: none;">
        <?= csrf_field() ?>
        <input type="hidden" name="tanggal_mulai" value="<?= e($tanggal_mulai) ?>">
        <input type="hidden" name="tanggal_akhir" value="<?= e($tanggal_akhir) ?>">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Ekspor PDF
        document.getElementById('exportPDF').addEventListener('click', function () {
            document.getElementById('pdfForm').submit();
        });
    </script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
