<?php
require __DIR__ . '/auth.php';
$AKTIF = 'transaksi';

/* ---- Filter: periode, jenis, kata cari, urutan ---- */
$ambil = fn(string $nama): string => is_string($_GET[$nama] ?? null) ? trim($_GET[$nama]) : '';
$tanggal = function (string $nama, string $bawaan) use ($ambil): string {
    $d = DateTime::createFromFormat('!Y-m-d', $ambil($nama));
    return $d && $d->format('Y-m-d') === $ambil($nama) ? $ambil($nama) : $bawaan;
};
$tanggal_mulai = $tanggal('tanggal_mulai', date('Y-m-01'));
$tanggal_akhir = $tanggal('tanggal_akhir', date('Y-m-t'));
if ($tanggal_mulai > $tanggal_akhir) {
    [$tanggal_mulai, $tanggal_akhir] = [$tanggal_akhir, $tanggal_mulai];
}

$q = mb_substr($ambil('q'), 0, 100, 'UTF-8');
$jenis = in_array($ambil('jenis'), ['keluar', 'masuk', 'tanpa'], true) ? $ambil('jenis') : '';

// Kolom yang bisa diurutkan: [judul, ekspresi SQL, arah saat pertama diklik]
$kolom = [
    'keterangan' => ['Keterangan', 'LOWER(t.keterangan)', 'naik'],
    'kategori'   => ['Kategori', 'LOWER(k.nama)', 'naik'],
    'tanggal'    => ['Tanggal', 't.tanggal', 'turun'],
    'jumlah'     => ['Jumlah', "CASE WHEN t.tipe = 'pemasukan' THEN t.jumlah ELSE -t.jumlah END", 'naik'],
];
$urut = isset($kolom[$ambil('urut')]) ? $ambil('urut') : 'tanggal';
$arah = in_array($ambil('arah'), ['naik', 'turun'], true) ? $ambil('arah') : $kolom[$urut][2];

$filter = [
    'tanggal_mulai' => $tanggal_mulai,
    'tanggal_akhir' => $tanggal_akhir,
    'q'             => $q,
    'jenis'         => $jenis,
    'urut'          => $urut === 'tanggal' && $arah === 'turun' ? '' : $urut,
    'arah'          => $arah === $kolom[$urut][2] ? '' : $arah,
];
/** URL daftar ini dengan sebagian filter diganti; nilai kosong tidak ditulis. */
$url = fn(array $ganti = []): string => 'transaksi.php?' . http_build_query(array_filter(array_merge($filter, $ganti), fn($v) => (string) $v !== ''));

/* ---- Syarat SQL: periode saja, lalu periode + jenis + kata cari ---- */
$syarat = 't.user_id = ? AND t.tanggal BETWEEN ? AND ?';
$nilai  = [$UID, $tanggal_mulai, $tanggal_akhir];
$dari_tabel = 'FROM transaksi t LEFT JOIN kategori k ON k.id = t.kategori_id';

$stmt = $koneksi->prepare("SELECT COUNT(*) AS semua, COUNT(*) FILTER (WHERE t.kategori_id IS NULL) AS tanpa $dari_tabel WHERE $syarat");
$stmt->execute($nilai);
$periode_hitung = $stmt->fetch();
$stmt->closeCursor();

$syarat .= ['' => '', 'keluar' => " AND t.tipe = 'pengeluaran'", 'masuk' => " AND t.tipe = 'pemasukan'", 'tanpa' => ' AND t.kategori_id IS NULL'][$jenis];
if ($q !== '') {
    $syarat .= " AND (t.keterangan ILIKE ? ESCAPE '!' OR k.nama ILIKE ? ESCAPE '!')";
    $pola = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    array_push($nilai, $pola, $pola);
}

/* ---- Ringkasan + halaman ---- */
$stmt = $koneksi->prepare(
    "SELECT COUNT(*) AS n,
            COALESCE(SUM(CASE WHEN t.tipe = 'pemasukan'   THEN t.jumlah END), 0) AS masuk,
            COALESCE(SUM(CASE WHEN t.tipe = 'pengeluaran' THEN t.jumlah END), 0) AS keluar
     $dari_tabel WHERE $syarat"
);
$stmt->execute($nilai);
$agg = $stmt->fetch();
$stmt->closeCursor();

$per       = 25;
$total     = (int) $agg['n'];
$total_hal = max(1, (int) ceil($total / $per));
$hal       = min(max(1, (int) $ambil('hal')), $total_hal);
$offset    = ($hal - 1) * $per;

$sql_arah = $arah === 'naik' ? 'ASC' : 'DESC';
$stmt = $koneksi->prepare(
    "SELECT t.*, k.nama AS kategori_nama, k.ikon AS kategori_ikon, k.warna AS kategori_warna
     $dari_tabel WHERE $syarat
     ORDER BY {$kolom[$urut][1]} $sql_arah NULLS LAST, t.tanggal DESC, t.id DESC
     LIMIT $per OFFSET $offset"
);
$stmt->execute($nilai);
$rows = $stmt->fetchAll();
$stmt->closeCursor();

$kembali = $url(['hal' => $hal > 1 ? $hal : '']);
$flash   = get_flash();

/* ---- Teks periode + bulan sebelum / sesudah ---- */
$awal  = strtotime($tanggal_mulai);
$akhir = strtotime($tanggal_akhir);
$sebulan = $tanggal_mulai === date('Y-m-01', $awal) && $tanggal_akhir === date('Y-m-t', $awal);
$nama_bulan = fn(int $ts): string => NAMA_BULAN[(int) date('n', $ts)] . ' ' . date('Y', $ts);
$bulan_pendek = fn(int $ts): string => mb_substr(NAMA_BULAN[(int) date('n', $ts)], 0, 3);
$tgl_pendek = fn(int $ts, bool $tahun): string => date('j', $ts) . ' ' . $bulan_pendek($ts) . ($tahun ? date(' Y', $ts) : '');
$teks_periode = $sebulan
    ? $nama_bulan($awal)
    : $tgl_pendek($awal, date('Y', $awal) !== date('Y', $akhir)) . ' – ' . $tgl_pendek($akhir, true);
$geser = function (string $ke) use ($awal, $url): string {
    $ts = strtotime("first day of $ke month", $awal);
    return $url(['tanggal_mulai' => date('Y-m-01', $ts), 'tanggal_akhir' => date('Y-m-t', $ts)]);
};
$bisa_maju = $sebulan && $tanggal_akhir < date('Y-m-t');

$bulan_lalu = strtotime('first day of -1 month');
$dua_lalu = strtotime('first day of -2 month');
$preset = [
    ['Bulan ini', $nama_bulan(time()), date('Y-m-01'), date('Y-m-t')],
    ['Bulan lalu', $nama_bulan($bulan_lalu), date('Y-m-01', $bulan_lalu), date('Y-m-t', $bulan_lalu)],
    ['3 bulan terakhir', $bulan_pendek($dua_lalu) . ' – ' . $bulan_pendek(time()) . date(' Y'), date('Y-m-01', $dua_lalu), date('Y-m-t')],
    ['Tahun ini', date('Y'), date('Y-01-01'), date('Y-12-31')],
];
$saringan = ['' => 'Semua', 'keluar' => 'Keluar', 'masuk' => 'Masuk'];
if ($periode_hitung['tanpa'] || $jenis === 'tanpa') {
    $saringan['tanpa'] = 'Tanpa kategori ' . $periode_hitung['tanpa'];
}
/** Input tersembunyi supaya form GET membawa filter lain. */
$bawa = function (array $nama) use ($filter): void {
    foreach ($nama as $n) {
        if ($filter[$n] !== '') {
            echo '<input type="hidden" name="' . $n . '" value="' . e($filter[$n]) . '">';
        }
    }
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#14525c">
    <title>Transaksi — FinTrack</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
    <script>(function(){try{var t=localStorage.getItem("appTheme");if(!t)t=window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);}catch(e){}})();</script>
</head>
<body>
    <div class="app-container">
        <?php require __DIR__ . '/partial_sidebar.php'; ?>

        <main class="content transaksi" data-panel="kosong">
            <?php /* data-muat: bagian yang ditukar transaksi.js saat filter berubah, tanpa memuat ulang halaman */ ?>
            <header class="content-header kepala">
                <h1>Transaksi</h1>
                <button type="button" class="tombol-kepala" id="pilihMulai" hidden>Pilih</button>
                <div class="periode" data-muat="periode">
                    <div class="periode-bar">
                        <?php if ($sebulan): ?>
                            <a class="tombol-ikon" href="<?= e($geser('-1')) ?>" aria-label="Bulan sebelumnya" data-tukar><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <details class="periode-pilih">
                            <summary><span><?= e($teks_periode) ?></span> <i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
                            <div class="periode-isi">
                                <h2 class="judul-bagian">Pilih periode</h2>
                                <ul>
                                    <?php foreach ($preset as [$nama, $ket, $a, $b]): $ini = $a === $tanggal_mulai && $b === $tanggal_akhir; ?>
                                        <li><a href="<?= e($url(['tanggal_mulai' => $a, 'tanggal_akhir' => $b])) ?>" data-tukar<?= $ini ? ' aria-current="true"' : '' ?>><span><?= $nama ?></span><small><?= e($ket) ?></small><i class="fas fa-check" aria-hidden="true"></i></a></li>
                                    <?php endforeach; ?>
                                </ul>
                                <form action="transaksi.php" method="get" class="periode-form">
                                    <?php $bawa(['q', 'jenis', 'urut', 'arah']); ?>
                                    <label for="tm">Dari <input type="date" class="form-control" id="tm" name="tanggal_mulai" value="<?= e($tanggal_mulai) ?>" required></label>
                                    <label for="ta">Sampai <input type="date" class="form-control" id="ta" name="tanggal_akhir" value="<?= e($tanggal_akhir) ?>" required></label>
                                    <button type="submit" class="btn btn-primary">Terapkan</button>
                                </form>
                            </div>
                        </details>
                        <?php if ($bisa_maju): ?>
                            <a class="tombol-ikon" href="<?= e($geser('+1')) ?>" aria-label="Bulan berikutnya" data-tukar><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                        <?php elseif ($sebulan): ?>
                            <span class="tombol-ikon mati" aria-hidden="true"><i class="fas fa-chevron-right"></i></span>
                        <?php endif; ?>
                    </div>
                    <p class="saldo-split"><span>Keluar <b><?= rupiah((float) $agg['keluar']) ?></b></span> <span>Masuk <b><?= rupiah((float) $agg['masuk']) ?></b></span></p>
                    <form id="pdfForm" action="generate_pdf_html.php" method="post" target="_blank" hidden>
                        <?= csrf_field() ?>
                        <input type="hidden" name="tanggal_mulai" value="<?= e($tanggal_mulai) ?>">
                        <input type="hidden" name="tanggal_akhir" value="<?= e($tanggal_akhir) ?>">
                    </form>
                </div>
                <button type="submit" form="pdfForm" class="btn btn-lembut ekspor"><i class="fas fa-file-pdf" aria-hidden="true"></i> <span>Ekspor PDF</span></button>
                <div class="kepala-pilih" role="group" aria-label="Mode pilih" hidden>
                    <p class="kepala-pilih-jumlah" aria-live="polite"><span data-pilih-jumlah>0</span> dipilih</p>
                    <button type="button" class="tombol-kepala" id="pilihSemua">Semua</button>
                    <button type="button" class="tombol-kepala" data-pilih-batal>Batal</button>
                </div>
            </header>

            <div class="transaksi-grid">
                <div class="transaksi-utama">
                    <?= tampilkan_flash($flash, $kembali) ?>
                    <div class="tx-alat">
                        <form action="transaksi.php" method="get" role="search" class="kotak-cari" id="cariTransaksi">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                            <input type="search" name="q" value="<?= e($q) ?>" aria-label="Cari transaksi di periode ini" placeholder="Cari keterangan atau kategori" maxlength="100" autocomplete="off">
                            <?php $bawa(['tanggal_mulai', 'tanggal_akhir', 'jenis', 'urut', 'arah']); ?>
                        </form>
                        <nav class="saring-baris" aria-label="Saring jenis" data-muat="saring">
                            <?php foreach ($saringan as $kunci => $nama): ?>
                                <a class="chip-filter" href="<?= e($url(['jenis' => $kunci])) ?>" data-tukar<?= $jenis === $kunci ? ' aria-current="true"' : '' ?>><?= e($nama) ?></a>
                            <?php endforeach; ?>
                        </nav>
                    </div>

                    <div data-muat="hasil">
                        <p class="tx-ringkas" role="status"><?= $total ?> transaksi. Keluar <b><?= rupiah((float) $agg['keluar']) ?></b>, masuk <b class="income-text"><?= rupiah((float) $agg['masuk']) ?></b></p>
                        <?php if (!$rows): ?>
                            <p class="empty-state"><?= $periode_hitung['semua'] ? 'Tidak ada transaksi yang cocok. Coba kata lain atau hapus saringannya.' : 'Belum ada transaksi di periode ini.' ?></p>
                        <?php else: ?>
                            <form action="hapus.php" method="post" id="formHapus">
                                <?= csrf_field() ?>
                                <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
                                <div class="tx-kepala">
                                    <label class="tx-cek"><input type="checkbox" class="cb-all" aria-label="Pilih semua di halaman ini"></label>
                                    <div class="tx-kepala-kolom">
                                        <?php foreach ($kolom as $kunci => [$nama, , $awal_arah]):
                                            $aktif = $urut === $kunci;
                                            $ke = $aktif ? ($arah === 'naik' ? 'turun' : 'naik') : $awal_arah;
                                        ?>
                                            <a href="<?= e($url(['urut' => $kunci, 'arah' => $ke])) ?>" data-tukar<?= $aktif ? ' aria-current="true"' : '' ?>><?= $nama ?><span class="visually-hidden">, urutkan <?= $ke ?></span><?php if ($aktif): ?> <i class="fas fa-arrow-<?= $arah === 'naik' ? 'up' : 'down' ?>" aria-hidden="true"></i><?php endif; ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php
                                // Judul hari hanya masuk akal selama daftarnya urut tanggal
                                $kelompok = $urut === 'tanggal' ? kelompok_per_hari($rows) : ['' => ['rows' => $rows, 'total' => 0]];
                                foreach ($kelompok as $tgl => $hari):
                                    echo $tgl !== '' ? judul_hari($tgl, $hari['total'], count($hari['rows'])) : '';
                                    foreach ($hari['rows'] as $r): ?>
                                        <div class="tx-row">
                                            <label class="tx-cek"><input type="checkbox" class="cb-item" name="ids[]" value="<?= (int) $r['id'] ?>" aria-label="Pilih <?= e($r['keterangan']) ?>"></label>
                                            <?= tx_item($r, $kembali, true) ?>
                                        </div>
                                    <?php endforeach;
                                endforeach; ?>
                            </form>
                            <?php if ($total_hal > 1): ?>
                                <nav class="pager" aria-label="Halaman">
                                    <?php if ($hal > 1): ?><a class="btn btn-lembut" href="<?= e($url(['hal' => $hal - 1])) ?>" data-tukar="atas"><i class="fas fa-chevron-left" aria-hidden="true"></i> Sebelumnya</a><?php else: ?><span></span><?php endif; ?>
                                    <span class="pager-info">Halaman <?= $hal ?> dari <?= $total_hal ?></span>
                                    <?php if ($hal < $total_hal): ?><a class="btn btn-lembut" href="<?= e($url(['hal' => $hal + 1])) ?>" data-tukar="atas">Berikutnya <i class="fas fa-chevron-right" aria-hidden="true"></i></a><?php else: ?><span></span><?php endif; ?>
                                </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php /* Panel kanan di layar lebar, laci di laptop kecil, lembar bawah di HP. Tanpa JS, baris membuka edit.php. */ ?>
                <div class="panel-tirai" id="panelTirai"></div>
                <aside class="panel" id="panel" aria-label="Rincian transaksi" hidden>
                    <div class="panel-kosong">
                        <h2 class="judul-bagian">Rincian</h2>
                        <p>Klik satu transaksi untuk mengubahnya, atau centang beberapa untuk menghapus sekaligus.</p>
                    </div>

                    <div class="panel-pilih">
                        <h2 class="judul-bagian"><span data-pilih-jumlah>0</span> transaksi dipilih</h2>
                        <p class="panel-selisih"><span>Kalau dihapus, saldo berubah</span> <b data-pilih-selisih></b></p>
                        <div class="panel-tombol">
                            <button type="button" class="btn btn-lembut" data-pilih-batal>Batal</button>
                            <button type="submit" form="formHapus" class="btn btn-hapus" id="hapusPilihan"><i class="fas fa-trash" aria-hidden="true"></i> Hapus</button>
                        </div>
                    </div>

                    <div class="panel-ubah">
                        <div class="panel-kepala">
                            <h2 class="judul-bagian" id="ubahJudul" tabindex="-1">Ubah transaksi</h2>
                            <button type="button" class="tombol-ikon" id="ubahTutup" aria-label="Tutup"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                        </div>
                        <form action="edit.php" method="post" id="formUbah">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id">
                            <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
                            <?php $transaction_prefix = 'u_'; $transaction_categories = ambil_kategori($koneksi, $UID); require __DIR__ . '/partial_transaction_fields.php'; ?>
                        </form>
                        <form action="hapus.php" method="post" id="formHapusSatu">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id">
                            <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
                            <button type="submit" class="btn btn-hapus-teks"><i class="fas fa-trash" aria-hidden="true"></i> Hapus transaksi</button>
                        </form>
                    </div>
                </aside>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <script src="transaksi.js?v=<?= filemtime(__DIR__ . '/transaksi.js') ?>" defer></script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
