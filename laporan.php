<?php
require __DIR__ . '/auth.php';
$AKTIF = 'laporan';

/* ---- Periode ini dan pembandingnya ---- */
[$tanggal_mulai, $tanggal_akhir] = baca_periode();
$hari_ini = date('Y-m-d');
$geser = fn(string $tgl, int $hari): string => date('Y-m-d', strtotime(sprintf('%s %+d days', $tgl, $hari)));
$jarak = fn(string $dari, string $ke): int => (int) round((strtotime($ke) - strtotime($dari)) / 86400);

// Bulan penuh dibandingkan dengan bulan sebelumnya; rentang lain dengan rentang sama panjang sebelumnya
$bulan      = bulan_penuh($tanggal_mulai, $tanggal_akhir);
$lalu_akhir = $geser($tanggal_mulai, -1);
$lalu_mulai = $bulan
    ? date('Y-m-d', strtotime("$tanggal_mulai -$bulan months"))
    : $geser($tanggal_mulai, -$jarak($tanggal_mulai, $tanggal_akhir) - 1);

// Pengeluaran per tanggal di kedua periode: ['Y-m-d' => jumlah]
$stmt = $koneksi->prepare(
    "SELECT to_char(tanggal, 'YYYY-MM-DD'), SUM(jumlah) FROM transaksi
     WHERE user_id = ? AND tipe = 'pengeluaran' AND tanggal BETWEEN ? AND ?
     GROUP BY tanggal ORDER BY tanggal"
);
$stmt->execute([$UID, $lalu_mulai, $tanggal_akhir]);
$per_tanggal = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$stmt->closeCursor();

// Periode yang masih berjalan dibandingkan sampai tanggal yang sama saja (atau catatan bertanggal
// maju yang terakhir), supaya awal bulan tidak selalu terlihat hemat
$batas = $tanggal_akhir;
if ($hari_ini >= $tanggal_mulai && $hari_ini < $tanggal_akhir) {
    $batas = max($hari_ini, (string) array_key_last($per_tanggal));
}
$sebagian = $batas < $tanggal_akhir;
$lalu_batas = $lalu_akhir;
if ($sebagian && $bulan) {
    $ts = strtotime(date('Y-m-01', strtotime($batas)) . " -$bulan months");
    $lalu_batas = date('Y-m-', $ts) . sprintf('%02d', min((int) date('j', strtotime($batas)), (int) date('t', $ts)));
} elseif ($sebagian) {
    $lalu_batas = $geser($lalu_mulai, $jarak($tanggal_mulai, $batas));
}

$nama_ini  = nama_periode($tanggal_mulai, $tanggal_akhir);
$nama_lalu = nama_periode($lalu_mulai, $lalu_batas);
$nama_lalu_penuh = nama_periode($lalu_mulai, $lalu_akhir);

/* ---- Angka ---- */
$stmt = $koneksi->prepare(
    "SELECT COALESCE(SUM(jumlah) FILTER (WHERE tipe = 'pemasukan'), 0)   AS masuk,
            COALESCE(SUM(jumlah) FILTER (WHERE tipe = 'pengeluaran'), 0) AS keluar
     FROM transaksi WHERE user_id = ? AND tanggal BETWEEN ? AND ?"
);
$stmt->execute([$UID, $tanggal_mulai, $tanggal_akhir]);
$tot = $stmt->fetch();
$stmt->closeCursor();
$masuk  = (float) $tot['masuk'];
$keluar = (float) $tot['keluar'];

// Saldo awal periode = saldo awal (Atur) + semua transaksi sebelum tanggal mulai
$saldo_awal  = saldo_sebelum($koneksi, $UID, $tanggal_mulai);
$saldo_akhir = $saldo_awal + $masuk - $keluar;

// Pengeluaran per kategori di kedua periode, terbesar dulu
$stmt = $koneksi->prepare(
    "SELECT t.kategori_id AS id, COALESCE(k.nama, 'Tanpa kategori') AS nama, COALESCE(k.ikon, 'fa-tag') AS ikon,
            COALESCE(k.warna, 'var(--text-muted)') AS warna,
            COALESCE(SUM(t.jumlah) FILTER (WHERE t.tanggal >= ?), 0) AS ini,
            COALESCE(SUM(t.jumlah) FILTER (WHERE t.tanggal < ?), 0)  AS lalu
     FROM transaksi t LEFT JOIN kategori k ON k.id = t.kategori_id
     WHERE t.user_id = ? AND t.tipe = 'pengeluaran' AND (t.tanggal BETWEEN ? AND ? OR t.tanggal BETWEEN ? AND ?)
     GROUP BY t.kategori_id, k.nama, k.ikon, k.warna
     ORDER BY ini DESC, lalu DESC, nama"
);
$stmt->execute([$tanggal_mulai, $tanggal_mulai, $UID, $tanggal_mulai, $tanggal_akhir, $lalu_mulai, $lalu_batas]);
$kategori = [];
foreach ($stmt->fetchAll() as $k) {
    $kategori[$k['id'] === null ? 'tanpa' : (string) $k['id']] = ['ini' => (float) $k['ini'], 'lalu' => (float) $k['lalu']] + $k;
}
$stmt->closeCursor();
$keluar_lalu = array_sum(array_column($kategori, 'lalu'));
$terbesar    = $kategori ? max(max(array_column($kategori, 'ini')), max(array_column($kategori, 'lalu'))) : 0;
$ada_lalu    = $keluar_lalu > 0;

$judul_angka = !$sebagian ? 'Total pengeluaran'
    : 'Pengeluaran sampai ' . ($batas === $hari_ini ? 'hari ini' : nama_periode($batas, $batas));
$banding = $ada_lalu
    ? teks_banding($keluar - $keluar_lalu, $nama_lalu)
    : "Belum ada pengeluaran $nama_lalu untuk dibandingkan";

/* ---- Grafik: total berjalan per hari ---- */
$kumulatif = function (string $mulai, int $hari) use ($per_tanggal): array {
    $hasil = [];
    $jumlah = 0.0;
    $tgl = new DateTimeImmutable($mulai);
    for ($i = 1; $i <= $hari; $i++) {
        $hasil[$i] = $jumlah += (float) ($per_tanggal[$tgl->format('Y-m-d')] ?? 0);
        $tgl = $tgl->modify('+1 day');
    }
    return $hasil;
};
$panjang_ini  = $jarak($tanggal_mulai, $tanggal_akhir) + 1;
$panjang_lalu = $jarak($lalu_mulai, $lalu_akhir) + 1;
const GRAFIK_HARI_MAKS = 3660; // sepuluh tahun
$ada_grafik = $per_tanggal && $panjang_ini > 1 && $panjang_ini <= GRAFIK_HARI_MAKS;
if ($ada_grafik) {
    $grafik = [
        'ini'       => $kumulatif($tanggal_mulai, $jarak($tanggal_mulai, $batas) + 1),
        'lalu'      => $kumulatif($lalu_mulai, $panjang_lalu),
        'nama_ini'  => $nama_ini,
        'nama_lalu' => $nama_lalu_penuh,
        'panjang'   => max($panjang_ini, $panjang_lalu),
        'mulai'     => $tanggal_mulai,
        'hari'      => $panjang_ini,
    ];
}

/* ---- Rincian: transaksi satu kategori (?kategori=) atau satu hari (?hari=) ---- */
/** URL laporan ini; ganti periode menutup rinciannya. */
$url = fn(array $ganti = []): string => 'laporan.php?' . http_build_query($ganti + ['tanggal_mulai' => $tanggal_mulai, 'tanggal_akhir' => $tanggal_akhir]);
const RINCIAN_MAKS = 100;
$minta_kategori = is_string($_GET['kategori'] ?? null) ? $_GET['kategori'] : '';
$minta_hari     = tanggal_sah($_GET['hari'] ?? null) ? $_GET['hari'] : '';
$rinci = null;
if ($minta_hari >= $tanggal_mulai && $minta_hari <= $tanggal_akhir) {
    $rinci = ['kunci' => "hari=$minta_hari", 'judul' => nama_periode($minta_hari, $minta_hari), 'total' => (float) ($per_tanggal[$minta_hari] ?? 0)];
    $rinci_syarat = 't.tanggal = ?';
    $rinci_nilai  = [$minta_hari];
    $rinci_semua  = ['tanggal_mulai' => $minta_hari, 'tanggal_akhir' => $minta_hari, 'jenis' => 'keluar'];
}
$diminta = $rinci || isset($kategori[$minta_kategori]);
if (!$rinci && $kategori) {
    // Tanpa pilihan: kategori terbesar, hanya terlihat di layar lebar
    $kunci = (string) (isset($kategori[$minta_kategori]) ? $minta_kategori : array_key_first($kategori));
    $rinci = ['kunci' => "kategori=$kunci", 'judul' => $kategori[$kunci]['nama'], 'total' => $kategori[$kunci]['ini']];
    $rinci_syarat = $kunci === 'tanpa' ? 't.kategori_id IS NULL' : 't.kategori_id = ?';
    $rinci_nilai  = $kunci === 'tanpa' ? [] : [(int) $kunci];
    $rinci_semua  = ['tanggal_mulai' => $tanggal_mulai, 'tanggal_akhir' => $tanggal_akhir]
        + ($kunci === 'tanpa' ? ['jenis' => 'tanpa'] : ['jenis' => 'keluar', 'q' => $kategori[$kunci]['nama']]);
}
$rinci_baris = [];
$rinci_banyak = 0;
if ($rinci) {
    $stmt = $koneksi->prepare(
        "SELECT t.*, k.nama AS kategori_nama, k.ikon AS kategori_ikon, k.warna AS kategori_warna, COUNT(*) OVER () AS banyak
         FROM transaksi t LEFT JOIN kategori k ON k.id = t.kategori_id
         WHERE t.user_id = ? AND t.tipe = 'pengeluaran' AND t.tanggal BETWEEN ? AND ? AND $rinci_syarat
         ORDER BY t.tanggal DESC, t.id DESC LIMIT " . RINCIAN_MAKS
    );
    $stmt->execute(array_merge([$UID, $tanggal_mulai, $tanggal_akhir], $rinci_nilai));
    $rinci_baris = $stmt->fetchAll();
    $stmt->closeCursor();
    $rinci_banyak = (int) ($rinci_baris[0]['banyak'] ?? 0);
}

parse_str($rinci['kunci'] ?? '', $rinci_param);
$kembali = $url($diminta ? $rinci_param : []);
$flash = get_flash();
$angka = fn(float $n): string => number_format($n, 0, ',', '.');
$tanda = fn(float $n): string => round($n) == 0.0 ? '0' : ($n > 0 ? '+ ' : '− ') . $angka(abs($n));
$transaksi_url = 'transaksi.php?' . http_build_query(['tanggal_mulai' => $tanggal_mulai, 'tanggal_akhir' => $tanggal_akhir]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#14525c">
    <title>Laporan — FinTrack</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
    <script>(function(){try{var t=localStorage.getItem("appTheme");if(!t)t=window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);}catch(e){}})();</script>
</head>
<body>
    <div class="app-container">
        <?php require __DIR__ . '/partial_sidebar.php'; ?>

        <main class="content laporan" data-panel="<?= $diminta ? 'rinci' : 'kosong' ?>">
            <?php /* data-muat: bagian yang ditukar laporan.js saat periode atau rincian berganti */ ?>
            <header class="content-header kepala kepala-periode">
                <h1>Laporan</h1>
                <div class="periode" data-muat="periode">
                    <?php $periode_bawa = []; require __DIR__ . '/partial_periode.php'; ?>
                </div>
                <button type="submit" form="pdfForm" class="btn btn-lembut ekspor"><i class="fas fa-file-pdf" aria-hidden="true"></i> <span>Ekspor PDF</span></button>
            </header>

            <div class="laporan-grid">
                <div data-muat="utama">
                    <?= tampilkan_flash($flash, $kembali) ?>
                    <section class="laporan-atas" aria-labelledby="angkaJudul">
                        <div class="laporan-angka" data-angka data-setara="<?= e(($bulan === 1 ? 'tanggal' : 'hari') . " yang sama di $nama_lalu_penuh") ?>">
                            <h2 id="angkaJudul" data-angka-judul><?= e($judul_angka) ?></h2>
                            <p class="angka-besar" data-angka-nilai><?= rupiah($keluar) ?></p>
                            <p class="teks-redup" data-angka-banding><?= e($banding) ?></p>
                        </div>
                        <?php if ($ada_grafik): ?>
                            <p class="grafik-legenda"><span class="ini"><?= e($nama_ini) ?></span><?php if (end($grafik['lalu']) > 0): ?><span class="lalu"><?= e($nama_lalu_penuh) ?></span><?php endif; ?></p>
                            <?php require __DIR__ . '/partial_grafik.php'; ?>
                        <?php endif; ?>
                    </section>

                    <section class="laporan-kategori" aria-labelledby="kategoriJudul">
                        <h2 id="kategoriJudul" class="judul-bagian">Uangnya ke mana<?php if ($ada_lalu && $kategori): ?><span class="hanya-lebar">, dibanding <?= e($nama_lalu) ?></span><?php endif; ?></h2>
                        <?php if (!$kategori): ?>
                            <p class="empty-state">Belum ada pengeluaran di periode ini.</p>
                        <?php else: ?>
                            <div class="kat-tabel<?= $ada_lalu ? '' : ' tanpa-lalu' ?>">
                                <div class="kat-tabel-kepala" aria-hidden="true">
                                    <span>Kategori</span><span><?= e($nama_ini) ?></span><?php if ($ada_lalu): ?><span><?= e($nama_lalu) ?></span><span>Selisih</span><?php else: ?><span>Bagian</span><?php endif; ?>
                                </div>
                                <ul>
                                    <?php foreach ($kategori as $kunci => $k): $p = $keluar > 0 ? $k['ini'] / $keluar * 100 : 0; $pilihan = "kategori=$kunci"; ?>
                                        <li<?= $k['ini'] == 0.0 || $kunci === 'tanpa' ? ' class="hanya-lebar"' : '' ?>>
                                            <a class="kat-tabel-baris" href="<?= e($url(['kategori' => $kunci])) ?>" data-rinci="<?= e($pilihan) ?>"<?= $pilihan === $rinci['kunci'] ? ' aria-current="true"' : '' ?>
                                                style="--kat: <?= e($k['warna']) ?>; --bagian: <?= round($p, 1) ?>%; --ini: <?= round($k['ini'] / $terbesar * 100, 1) ?>%; --lalu: <?= round($k['lalu'] / $terbesar * 100, 1) ?>%">
                                                <span class="tx-ic"><i class="fas <?= e($k['ikon']) ?>" aria-hidden="true"></i></span>
                                                <span class="kat-nama"><?= e($k['nama']) ?></span>
                                                <span class="kat-batang" aria-hidden="true"><?php if ($k['ini'] > 0): ?><span></span><?php endif; ?><?php if ($k['lalu'] > 0): ?><span class="lalu"></span><?php endif; ?></span>
                                                <b class="kat-ini"><span class="visually-hidden"><?= e($nama_ini) ?></span> <span class="hanya-hp">Rp&nbsp;</span><?= $angka($k['ini']) ?></b>
                                                <small class="kat-persen"><?= $p > 0 && $p < 1 ? '&lt;1' : round($p) ?>%</small>
                                                <?php if ($ada_lalu): ?>
                                                    <span class="kat-lalu"><span class="visually-hidden"><?= e($nama_lalu) ?></span> <?= $angka($k['lalu']) ?></span>
                                                    <span class="kat-selisih"><span class="visually-hidden">Selisih</span> <?= $tanda($k['ini'] - $k['lalu']) ?></span>
                                                <?php endif; ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <div class="kat-tabel-total">
                                    <b>Total</b><b class="kat-ini"><?= $angka($keluar) ?></b><?php if ($ada_lalu): ?><span class="kat-lalu"><?= $angka($keluar_lalu) ?></span><b class="kat-selisih"><?= $tanda($keluar - $keluar_lalu) ?></b><?php else: ?><small class="kat-persen">100%</small><?php endif; ?>
                                </div>
                            </div>
                            <?php if (($kategori['tanpa']['ini'] ?? 0) > 0): ?>
                                <a class="rapikan-baris" href="<?= e($transaksi_url . '&jenis=tanpa') ?>"><span>Tanpa kategori, <?= rupiah($kategori['tanpa']['ini']) ?></span> <b>Rapikan</b></a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="laporan-samping">
                    <section class="kuitansi" aria-labelledby="kuitansiJudul" data-muat="kuitansi">
                        <h2 id="kuitansiJudul" class="judul-bagian">Kuitansi <?= e($nama_ini) ?></h2>
                        <dl>
                            <div><dt>Saldo awal</dt><dd><?= rupiah($saldo_awal) ?></dd></div>
                            <div><dt>Masuk</dt><dd class="income-text">+ <?= rupiah($masuk) ?></dd></div>
                            <div><dt>Keluar<?php if ($masuk > 0 && $keluar > 0): ?> <small><?= $angka(max(1, $keluar / $masuk * 100)) ?>% dari masuk</small><?php endif; ?></dt><dd>− <?= rupiah($keluar) ?></dd></div>
                        </dl>
                        <p class="form-label" id="saldoAkhirLabel">Saldo akhir</p>
                        <div class="rp-box" role="group" aria-labelledby="saldoAkhirLabel">
                            <span aria-hidden="true">Rp</span>
                            <output><?= $saldo_akhir < 0 ? '−' : '' ?><?= $angka(abs($saldo_akhir)) ?></output>
                        </div>
                        <p class="terbilang-teks" data-terbilang="<?= number_format($saldo_akhir, 0, '', '') ?>"></p>
                        <a class="tautan" href="<?= e($transaksi_url) ?>">Lihat semua transaksinya <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                    </section>

                    <?php /* Kolom di layar lebar, laci di laptop kecil, lembar bawah di HP. Tanpa JS, tautannya memuat ulang halaman. */ ?>
                    <div class="laporan-rinci" data-muat="rincian">
                        <?php if ($rinci): ?>
                            <a class="panel-tirai" href="<?= e($url()) ?>" data-rinci-tutup tabindex="-1" aria-hidden="true"></a>
                            <aside class="panel" aria-labelledby="rinciJudul" data-kunci="<?= e($rinci['kunci']) ?>">
                                <div class="panel-kepala">
                                    <h2 class="judul-bagian" id="rinciJudul" tabindex="-1"><?= e($rinci['judul']) ?></h2>
                                    <a class="tombol-ikon" href="<?= e($url()) ?>" data-rinci-tutup aria-label="Tutup"><i class="fas fa-xmark" aria-hidden="true"></i></a>
                                </div>
                                <?php if (!$rinci_baris): ?>
                                    <p class="empty-state">Tidak ada pengeluaran di <?= e(isset($rinci_param['hari']) ? 'tanggal ini' : $nama_ini) ?>.</p>
                                <?php else: ?>
                                    <p class="teks-redup"><?= $rinci_banyak ?> transaksi, <?= rupiah($rinci['total']) ?></p>
                                    <?php foreach ($rinci_baris as $r) { echo tx_item($r, $kembali); } ?>
                                    <?php if ($rinci_banyak > RINCIAN_MAKS || $rinci['kunci'] === 'kategori=tanpa'): ?>
                                        <a class="tautan" href="<?= e('transaksi.php?' . http_build_query($rinci_semua)) ?>"><?= $rinci['kunci'] === 'kategori=tanpa' ? 'Rapikan' : 'Lihat semuanya' ?> di Transaksi <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </aside>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <script src="grafik.js?v=<?= filemtime(__DIR__ . '/grafik.js') ?>" defer></script>
    <script src="laporan.js?v=<?= filemtime(__DIR__ . '/laporan.js') ?>" defer></script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
