<?php
require __DIR__ . '/auth.php';
$AKTIF = 'dashboard';

// Periode bulan ini & bulan lalu
$hari_ini   = (int) date('j');
$bulan_ini  = (int) date('n');
$awal_lalu  = strtotime('first day of -1 month');
$bulan_lalu = (int) date('n', $awal_lalu);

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

/** Total pengeluaran kumulatif per tanggal: [1 => ..., $sampai => ...]. */
function kumulatif_harian(array $rows, int $sampai): array
{
    $hari = array_fill(1, $sampai, 0.0);
    foreach ($rows as $r) {
        $tgl = (int) date('j', strtotime($r['tanggal']));
        if ($r['tipe'] === 'pengeluaran' && $tgl <= $sampai) {
            $hari[$tgl] += (float) $r['jumlah'];
        }
    }
    $jumlah = 0.0;
    foreach ($hari as $tgl => $n) {
        $hari[$tgl] = $jumlah += $n;
    }
    return $hari;
}

/** Catatan yang berulang dalam 90 hari terakhir, dengan jumlah & kategori terbarunya. */
function sering_dicatat(PDO $koneksi, int $user_id): array
{
    $stmt = $koneksi->prepare(
        "SELECT s.keterangan, s.jumlah, s.tipe, k.id AS kategori_id, k.ikon, k.warna
         FROM (SELECT keterangan, jumlah, tipe, kategori_id,
                      COUNT(*) OVER (PARTITION BY LOWER(keterangan), tipe) AS kali,
                      ROW_NUMBER() OVER (PARTITION BY LOWER(keterangan), tipe ORDER BY tanggal DESC, id DESC) AS urutan
               FROM transaksi
               WHERE user_id = ? AND tanggal > ? AND keterangan <> 'Belanja dari struk') s
         LEFT JOIN kategori k ON k.id = s.kategori_id
         WHERE s.urutan = 1 AND s.kali > 1
         ORDER BY s.kali DESC, LOWER(s.keterangan)
         LIMIT 4"
    );
    $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    $stmt->bindValue(2, date('Y-m-d', strtotime('-90 days')), PDO::PARAM_STR);
    $stmt->execute();
    $data = $stmt->fetchAll();
    $stmt->closeCursor();
    return $data;
}

$tx_ini  = transaksi_bulan($koneksi, $UID, $bulan_ini, (int) date('Y'));
$tx_lalu = transaksi_bulan($koneksi, $UID, $bulan_lalu, (int) date('Y', $awal_lalu));

[$masuk_ini, $keluar_ini] = ringkas_transaksi($tx_ini);
$persen = $masuk_ini > 0 ? (int) round($keluar_ini / $masuk_ini * 100) : null;

// Saldo kumulatif: semua transaksi sampai hari ini
$saldo = saldo_sebelum($koneksi, $UID, date('Y-m-d', strtotime('+1 day')));

// Grafik: garis bulan ini berhenti di hari ini (atau di catatan bertanggal maju yang terakhir)
$panjang_lalu = (int) date('t', $awal_lalu);
$grafik = [
    'ini'       => kumulatif_harian($tx_ini, max($hari_ini, $tx_ini ? (int) date('j', strtotime($tx_ini[0]['tanggal'])) : 1)),
    'lalu'      => kumulatif_harian($tx_lalu, $panjang_lalu),
    'nama_ini'  => NAMA_BULAN[$bulan_ini],
    'nama_lalu' => NAMA_BULAN[$bulan_lalu],
    'panjang'   => max((int) date('t'), $panjang_lalu),
    'mulai'     => date('Y-m-01'),
    'hari'      => (int) date('t'),
];
$ada_grafik = $keluar_ini > 0 || end($grafik['lalu']) > 0;

// Dibandingkan sampai tanggal yang sama, supaya awal bulan tidak selalu terlihat hemat
if (end($grafik['lalu']) > 0) {
    $beda = $grafik['ini'][$hari_ini] - $grafik['lalu'][min($hari_ini, $panjang_lalu)];
    $banding = teks_banding($beda, 'tanggal yang sama di ' . $grafik['nama_lalu']) . '.';
} else {
    $banding = 'Belum ada pengeluaran ' . $grafik['nama_lalu'] . ' untuk dibandingkan.';
}

// Pengeluaran per kategori, terbesar dulu
$per_kategori = [];
$tanpa_kategori = 0;
foreach ($tx_ini as $r) {
    if (!$r['kategori_id']) {
        $tanpa_kategori++;
    }
    if ($r['tipe'] === 'pengeluaran') {
        $kunci = (int) $r['kategori_id'];
        $per_kategori[$kunci] ??= [
            'nama'  => $r['kategori_nama'] ?: 'Tanpa kategori',
            'ikon'  => $r['kategori_ikon'] ?: 'fa-tag',
            'warna' => $r['kategori_warna'] ?: 'var(--text-muted)',
            'total' => 0.0,
        ];
        $per_kategori[$kunci]['total'] += (float) $r['jumlah'];
    }
}
uasort($per_kategori, fn($a, $b) => $b['total'] <=> $a['total']);
const KATEGORI_MAKS = 6;
$kategori_lain = max(0, count($per_kategori) - KATEGORI_MAKS);

// Riwayat di Beranda hanya pratinjau. Baris sisanya ikut dikirim tersembunyi supaya bisa
// disaring langsung lewat grafik, kategori, dan kolom cari (beranda.js).
const RIWAYAT_MAKS = 6;
const RIWAYAT_SARING_MAKS = 300;
$rentang_ini  = 'tanggal_mulai=' . date('Y-m-01') . '&tanggal_akhir=' . date('Y-m-t');
$riwayat_hari = kelompok_per_hari(array_slice($tx_ini, 0, RIWAYAT_SARING_MAKS));

$nama_depan = strtok(trim($USER['nama_lengkap']), ' ') ?: 'kamu';
$flash = get_flash();

// Catatan yang baru disimpan: barisnya menyala dan saldo berjalan dari angka sebelumnya
$id_baru    = (int) ($flash['id'] ?? 0);
$saldo_dari = null;
foreach ([...$tx_ini, ...$tx_lalu] as $r) {
    if ($id_baru && (int) $r['id'] === $id_baru && date('Y-m-d', strtotime($r['tanggal'])) <= date('Y-m-d')) {
        $saldo_dari = $saldo - ($r['tipe'] === 'pemasukan' ? 1 : -1) * (float) $r['jumlah'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#14525c">
    <title>Beranda — FinTrack</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
    <script>(function(){try{var t=localStorage.getItem("appTheme");if(!t)t=window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);}catch(e){}})();</script>
    <script>try{if(localStorage.getItem("saldoSamar")==="1")document.documentElement.classList.add("saldo-samar")}catch(e){}</script>
</head>
<body>
    <div class="app-container">
        <?php require __DIR__ . '/partial_sidebar.php'; ?>

        <main class="content beranda">
            <header class="content-header kepala">
                <div class="kepala-judul">
                    <p class="sapa-tgl"><?= e(NAMA_HARI[(int) date('w')] . ", $hari_ini " . NAMA_BULAN[$bulan_ini]) ?></p>
                    <h1>Halo, <?= e($nama_depan) ?></h1>
                </div>
                <a class="avatar kepala-avatar" href="pengaturan.php" aria-label="Akun dan pengaturan"><?= e(inisial($USER['nama_lengkap'])) ?></a>
                <div class="kepala-aksi">
                    <form action="transaksi.php" method="get" role="search" class="kotak-cari" id="cariRiwayat">
                        <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" name="q" aria-label="Cari di riwayat bulan ini" placeholder="Cari di riwayat" autocomplete="off">
                    </form>
                    <button type="submit" form="pdfFormCurrentMonth" class="btn btn-lembut"><i class="fas fa-file-pdf" aria-hidden="true"></i> Ekspor PDF</button>
                </div>
            </header>

            <div class="beranda-grid">
                <section class="saldo" aria-labelledby="saldoJudul">
                    <div class="saldo-utama">
                        <div class="saldo-label">
                            <h2 id="saldoJudul">Saldo kamu</h2>
                            <button type="button" class="tombol-ikon" id="saldoMata" aria-label="Sembunyikan saldo" hidden><i class="fas fa-eye" aria-hidden="true"></i></button>
                        </div>
                        <p class="saldo-amount"><?= rahasia(rupiah($saldo)) ?></p>
                        <?php if ($saldo_dari !== null): ?>
                            <?php /* Di sini, bukan di beranda.js: angka lama harus terpasang sebelum halaman digambar. */ ?>
                            <script>
                                (function (dari, ke) {
                                    var el = document.querySelector(".saldo-amount .rahasia"), akhir = el.textContent, mulai
                                    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return
                                    function maju(t) {
                                        mulai = mulai || t
                                        var x = Math.min(1, (t - mulai) / 700)
                                        el.textContent = x < 1 ? "Rp\u00a0" + Math.round(ke - (ke - dari) * Math.pow(1 - x, 4)).toLocaleString("id-ID") : akhir
                                        if (x < 1) requestAnimationFrame(maju)
                                    }
                                    requestAnimationFrame(maju)
                                })(<?= json_encode($saldo_dari) ?>, <?= json_encode($saldo) ?>)
                            </script>
                        <?php endif; ?>
                    </div>
                    <div class="saldo-bulan">
                        <?php if ($persen !== null): ?>
                            <div class="saldo-bar" role="img" aria-label="<?= $persen ?>% pemasukan <?= e(NAMA_BULAN[$bulan_ini]) ?> sudah terpakai"><span style="width: <?= min(100, $persen) ?>%"></span></div>
                        <?php endif; ?>
                        <p class="saldo-split">
                            <span>Keluar <b><?= rahasia(rupiah($keluar_ini)) ?></b><?= $persen !== null ? " ($persen%)" : '' ?></span>
                            <span>Masuk <b class="income-text"><?= rahasia(rupiah($masuk_ini)) ?></b></span>
                        </p>
                    </div>
                </section>

                <section class="catat-cepat" id="catat" aria-labelledby="catatJudul">
                    <?= tampilkan_flash($flash, 'index.php') ?>
                    <h2 id="catatJudul" class="judul-bagian">Catat cepat</h2>
                    <form action="tambah.php" method="post" class="transaction-form">
                        <?= csrf_field() ?>
                        <?php require __DIR__ . '/partial_scan_struk.php'; ?>
                        <?php
                        $transaction_prefix = '';
                        $transaction_categories = ambil_kategori($koneksi, $UID);
                        $transaction_scan = true;
                        $transaction_sering = sering_dicatat($koneksi, $UID);
                        require __DIR__ . '/partial_transaction_fields.php';
                        ?>
                        <button type="button" class="struk-jatuh" id="strukJatuh" hidden>
                            <i class="fas fa-image" aria-hidden="true"></i>
                            <span><b>Tarik foto struk ke sini</b> atau klik untuk memilih gambar</span>
                        </button>
                    </form>
                </section>

                <div class="beranda-isi">
                    <section class="bagian-lebar" aria-labelledby="grafikJudul">
                        <div class="judul-baris">
                            <h2 id="grafikJudul" class="judul-bagian">Pengeluaran bulan ini</h2>
                            <?php if ($ada_grafik): ?>
                                <p class="grafik-legenda"><span class="ini"><?= e($grafik['nama_ini']) ?></span><?php if (end($grafik['lalu']) > 0): ?><span class="lalu"><?= e($grafik['nama_lalu']) ?></span><?php endif; ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($ada_grafik): ?>
                            <p class="teks-redup"><?= e($banding) ?></p>
                            <?php require __DIR__ . '/partial_grafik.php'; ?>
                        <?php else: ?>
                            <p class="empty-state">Belum ada pengeluaran bulan ini.</p>
                        <?php endif; ?>
                    </section>

                    <div class="beranda-dua">
                        <section class="bagian-lebar" aria-labelledby="kategoriJudul">
                            <div class="judul-baris"><h2 id="kategoriJudul" class="judul-bagian">Uangnya ke mana</h2></div>
                            <?php if (!$per_kategori): ?><p class="empty-state">Kategori muncul setelah ada pengeluaran.</p><?php endif; ?>
                            <?php foreach (array_slice($per_kategori, 0, KATEGORI_MAKS, true) as $kunci => $k): $p = $k['total'] / $keluar_ini * 100; ?>
                                <button type="button" class="kat-baris" data-saring-kategori="<?= $kunci ?: '' ?>" data-nama="<?= e($k['nama']) ?>" aria-pressed="false" style="--kat: <?= e($k['warna']) ?>">
                                    <span class="tx-ic"><i class="fas <?= e($k['ikon']) ?>" aria-hidden="true"></i></span>
                                    <span class="kat-baris-isi">
                                        <span class="kat-baris-nama"><span><?= e($k['nama']) ?></span><b><?= rupiah($k['total']) ?></b></span>
                                        <span class="kat-baris-bar"><span><span style="width: <?= round($p, 1) ?>%"></span></span><small><?= $p < 1 ? '&lt;1' : round($p) ?>%</small></span>
                                    </span>
                                </button>
                            <?php endforeach; ?>
                            <?php if ($kategori_lain): ?><a class="tautan" href="laporan.php"><?= $kategori_lain ?> kategori lain di Laporan</a><?php endif; ?>
                        </section>

                        <section aria-labelledby="riwayatJudul" id="riwayat">
                            <div class="judul-baris">
                                <h2 id="riwayatJudul" class="judul-bagian">Riwayat</h2>
                                <button type="button" class="saring-aktif" id="saringHapus" hidden><span></span> <i class="fas fa-xmark" aria-hidden="true"></i></button>
                                <?php if ($tx_ini): ?>
                                    <a class="tautan" id="lihatSemua" href="<?= e('transaksi.php?' . $rentang_ini) ?>">Lihat semua <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                                <?php endif; ?>
                            </div>
                            <?php if ($tanpa_kategori): ?>
                                <p class="teks-redup rapikan"><?= $tanpa_kategori ?> transaksi belum berkategori. <a href="<?= e('transaksi.php?' . $rentang_ini . '&jenis=tanpa') ?>">Rapikan</a></p>
                            <?php endif; ?>
                            <?php if (!$riwayat_hari): ?>
                                <p class="empty-state">Belum ada transaksi bulan ini. Mulai dari jumlahnya di Catat cepat.</p>
                            <?php endif; ?>
                            <?php $n = 0; foreach ($riwayat_hari as $tgl => $hari): ?>
                                <div class="tx-hari"<?= $n >= RIWAYAT_MAKS ? ' hidden' : '' ?>>
                                    <?= judul_hari($tgl, $hari['total'], count($hari['rows'])) ?>
                                    <?php foreach ($hari['rows'] as $r): ?>
                                        <div class="tx-row<?= (int) $r['id'] === $id_baru ? ' baru' : '' ?>"<?= $n++ >= RIWAYAT_MAKS ? ' hidden data-lebih' : '' ?>><?= tx_item($r, 'index.php') ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                            <p class="empty-state" id="riwayatKosong" role="status" hidden>Tidak ada catatan yang cocok bulan ini.</p>
                        </section>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <form id="pdfFormCurrentMonth" action="generate_pdf_html.php" method="post" target="_blank" hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="tanggal_mulai" value="<?= date('Y-m-01') ?>">
        <input type="hidden" name="tanggal_akhir" value="<?= date('Y-m-t') ?>">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <script src="grafik.js?v=<?= filemtime(__DIR__ . '/grafik.js') ?>" defer></script>
    <script src="beranda.js?v=<?= filemtime(__DIR__ . '/beranda.js') ?>" defer></script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
