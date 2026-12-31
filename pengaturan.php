<?php
require __DIR__ . '/auth.php';
$AKTIF = 'pengaturan';

$is_admin = $USER['peran'] === 'admin';
$daftar_bagian = ['kategori' => 'Kategori', 'saldo' => 'Saldo awal', 'tampilan' => 'Tampilan']
    + ($is_admin ? ['anggota' => 'Anggota', 'backup' => 'Backup data'] : []);

/** Selesai memproses form: simpan pesan, lalu buka lagi bagian asalnya. */
$selesai = function (string $pesan, string $tipe, array $param = []): never {
    set_flash($pesan, $tipe);
    header('Location: pengaturan.php' . ($param ? '?' . http_build_query($param) : ''));
    exit;
};
$kirim = fn(string $nama): string => is_string($_POST[$nama] ?? null) ? trim($_POST[$nama]) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
}

/* ---- Saldo awal (per user) ---- */
const SALDO_MAKS = 9999999999999; // batas kolom NUMERIC(15,2)
if (isset($_POST['update_saldo'])) {
    $nilai = $kirim('saldo_awal');
    if (!is_numeric($nilai) || abs((float) $nilai) > SALDO_MAKS) {
        $selesai('Saldo awal harus berupa angka, paling besar ' . rupiah(SALDO_MAKS) . '.', 'danger', ['bagian' => 'saldo']);
    }
    $saldo_baru = isset($_POST['minus']) ? -abs((float) $nilai) : (float) $nilai;
    $stmt = $koneksi->prepare(
        "INSERT INTO saldo (user_id, saldo_awal) VALUES (?, ?)
         ON CONFLICT (user_id) DO UPDATE SET saldo_awal = EXCLUDED.saldo_awal"
    );
    $stmt->execute([$UID, number_format($saldo_baru, 2, '.', '')]);
    $selesai('Saldo awal disimpan.', 'success', ['bagian' => 'saldo']);
}

/* ---- Tambah kategori (milik user ini) ---- */
if (isset($_POST['tambah_kategori'])) {
    $isian = ['nama' => $kirim('nama'), 'ikon' => $kirim('ikon'), 'warna' => $kirim('warna')];
    $tipe  = $kirim('tipe');
    if (!preg_match('/^fa-[a-z0-9-]{1,37}$/', $isian['ikon'])) {
        $isian['ikon'] = 'fa-tag';
    }
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $isian['warna'])) {
        $isian['warna'] = '#6c757d';
    }
    $tipe_sah = in_array($tipe, ['pemasukan', 'pengeluaran'], true);
    $ke = ['bagian' => 'kategori'] + ($tipe === 'pemasukan' ? ['jenis' => 'pemasukan'] : []);

    if ($isian['nama'] === '' || mb_strlen($isian['nama'], 'UTF-8') > 60 || !$tipe_sah) {
        $_SESSION['isian_kategori'] = $isian;
        $selesai('Isi nama kategori, paling panjang 60 huruf, dan pilih jenisnya.', 'danger', $ke + ['baru' => 1]);
    }
    $stmt = $koneksi->prepare(
        "INSERT INTO kategori (user_id, nama, tipe, ikon, warna) VALUES (?, ?, ?, ?, ?)
         ON CONFLICT (user_id, nama, tipe) DO NOTHING RETURNING id"
    );
    $stmt->execute([$UID, $isian['nama'], $tipe, $isian['ikon'], $isian['warna']]);
    if ($stmt->fetchColumn() === false) {
        $_SESSION['isian_kategori'] = $isian;
        $selesai("Kategori $tipe \"{$isian['nama']}\" sudah ada. Coba nama lain.", 'warning', $ke + ['baru' => 1]);
    }
    $selesai("Kategori \"{$isian['nama']}\" ditambahkan.", 'success', $ke);
}

/* ---- Hapus kategori: transaksinya menjadi tanpa kategori, dan bisa diurungkan ----
   Satu permintaan = satu transaksi database (dibuka session.php), jadi langkahnya batal semua bila ada yang gagal. */
if (isset($_POST['hapus_kategori'])) {
    $stmt = $koneksi->prepare("SELECT id, nama, tipe, ikon, warna FROM kategori WHERE id = ? AND user_id = ? FOR UPDATE");
    $stmt->execute([(int) $kirim('kategori_id'), $UID]);
    $kat = $stmt->fetch();
    $stmt->closeCursor();
    $lepas = [];
    if ($kat) {
        $stmt = $koneksi->prepare("UPDATE transaksi SET kategori_id = NULL WHERE kategori_id = ? AND user_id = ? RETURNING id");
        $stmt->execute([$kat['id'], $UID]);
        $lepas = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt = $koneksi->prepare("DELETE FROM kategori WHERE id = ? AND user_id = ?");
        $stmt->execute([$kat['id'], $UID]);
    }
    if (!$kat) {
        $selesai('Kategori itu sudah tidak ada.', 'warning', ['bagian' => 'kategori']);
    }
    $_SESSION['urung_kategori'] = ['user_id' => $UID, 'kategori' => $kat, 'transaksi' => $lepas];
    $selesai(
        $kat['nama'] . ' dihapus' . ($lepas ? ', ' . count($lepas) . ' transaksi jadi tanpa kategori' : ''),
        'urung',
        ['bagian' => 'kategori'] + ($kat['tipe'] === 'pemasukan' ? ['jenis' => 'pemasukan'] : [])
    );
}

/* ---- Urungkan hapus kategori terakhir di sesi ini ---- */
if ($kirim('aksi') === 'urungkan') {
    $urung = $_SESSION['urung_kategori'] ?? null;
    unset($_SESSION['urung_kategori']);
    if (!is_array($urung) || $urung['user_id'] !== $UID) {
        $selesai('Tidak ada yang bisa dikembalikan.', 'warning', ['bagian' => 'kategori']);
    }
    $kat = $urung['kategori'];
    // Bila kategori bernama sama sudah dibuat lagi, transaksinya disambungkan ke yang baru itu
    $stmt = $koneksi->prepare("INSERT INTO kategori (id, user_id, nama, tipe, ikon, warna) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING");
    $stmt->execute([$kat['id'], $UID, $kat['nama'], $kat['tipe'], $kat['ikon'], $kat['warna']]);
    // Hanya yang masih tanpa kategori: pilihan yang dibuat setelah penghapusan tidak ditimpa
    $stmt = $koneksi->prepare(
        "UPDATE transaksi SET kategori_id = (SELECT id FROM kategori WHERE user_id = ? AND nama = ? AND tipe = ?)
         WHERE user_id = ? AND tipe = ? AND kategori_id IS NULL AND id = ANY(CAST(? AS int[]))"
    );
    $stmt->execute([$UID, $kat['nama'], $kat['tipe'], $UID, $kat['tipe'], '{' . implode(',', array_map('intval', $urung['transaksi'])) . '}']);
    $selesai($kat['nama'] . ' dikembalikan.', 'success', ['bagian' => 'kategori'] + ($kat['tipe'] === 'pemasukan' ? ['jenis' => 'pemasukan'] : []));
}

/* ---- Admin: kelola anggota ---- */
if ($is_admin && isset($_POST['user_aksi'])) {
    $target = (int) $kirim('user_id');
    $aksi   = $kirim('user_aksi');
    $map    = ['setujui' => ['aktif', 'disetujui'], 'nonaktifkan' => ['nonaktif', 'dinonaktifkan'], 'aktifkan' => ['aktif', 'diaktifkan lagi']];
    // Disetujui dari menu di HP: kembali ke menu, bukan ke daftar anggota
    $ke = $kirim('dari') === 'menu' ? [] : ['bagian' => 'anggota'];

    if ($target === $UID) {
        $selesai('Kamu tidak bisa mengubah statusmu sendiri.', 'warning', $ke);
    }
    $nama = false;
    if ($target > 0 && isset($map[$aksi])) {
        $stmt = $koneksi->prepare("UPDATE users SET status = ? WHERE id = ? RETURNING nama_lengkap");
        $stmt->execute([$map[$aksi][0], $target]);
        $nama = $stmt->fetchColumn();
        $stmt->closeCursor();
    }
    if ($nama === false) {
        $selesai('Anggota itu tidak ditemukan.', 'warning', $ke);
    }
    if ($map[$aksi][0] === 'aktif') {
        $stmt = $koneksi->prepare("INSERT INTO saldo (user_id, saldo_awal) VALUES (?, 0) ON CONFLICT (user_id) DO NOTHING");
        $stmt->execute([$target]);
        if (!ambil_kategori($koneksi, $target)) {
            seed_kategori_untuk_user($koneksi, $target);
        }
    }
    $selesai("$nama {$map[$aksi][1]}.", 'success', $ke);
}

/* ---- Backup data PostgreSQL: unduh langsung, tanpa menulis ke disk server. ---- */
if ($is_admin && isset($_POST['backup_db'])) {
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="backup_' . date('Y-m-d_H-i-s') . '.sql"');
    echo "-- Pulihkan pada database kosong yang sudah memakai database/schema.sql.\nBEGIN;\n";
    foreach (['users', 'saldo', 'kategori', 'transaksi'] as $table) {
        $rows = $koneksi->query('SELECT * FROM ' . $table . ' ORDER BY id');
        while ($row = $rows->fetch()) {
            $columns = implode(', ', array_keys($row));
            $values = array_map(fn($v) => $v === null ? 'NULL' : $koneksi->quote((string) $v), array_values($row));
            echo 'INSERT INTO ' . $table . ' (' . $columns . ') VALUES (' . implode(', ', $values) . ");\n";
        }
        echo "SELECT setval(pg_get_serial_sequence('$table', 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM $table;\n";
    }
    echo "COMMIT;\n";
    exit;
}

/* ================================================================== *
 *  Tampilan
 * ================================================================== */

// Tanpa ?bagian=: di HP menunya saja, di layar lebar menu + Kategori. CSS yang memilih.
$diminta = is_string($_GET['bagian'] ?? null) && isset($daftar_bagian[$_GET['bagian']]);
$bagian  = $diminta ? $_GET['bagian'] : 'kategori';

$saldo_awal = saldo_awal_user($koneksi, $UID);
$saldo_teks = ($saldo_awal < 0 ? '− ' : '') . rupiah(abs($saldo_awal));

$stmt = $koneksi->prepare(
    "SELECT k.id, k.nama, k.tipe, k.ikon, k.warna, COUNT(t.id) AS dipakai
     FROM kategori k LEFT JOIN transaksi t ON t.kategori_id = k.id
     WHERE k.user_id = ? GROUP BY k.id ORDER BY dipakai DESC, LOWER(k.nama)"
);
$stmt->execute([$UID]);
$kategori = ['pengeluaran' => [], 'pemasukan' => []];
foreach ($stmt->fetchAll() as $k) {
    $kategori[$k['tipe']][] = $k;
}
$jenis = ($_GET['jenis'] ?? '') === 'pemasukan' ? 'pemasukan' : 'pengeluaran';
$baru  = $bagian === 'kategori' && isset($_GET['baru']);
$isian = ($_SESSION['isian_kategori'] ?? []) + ['nama' => '', 'ikon' => 'fa-tag', 'warna' => '#6c757d'];
unset($_SESSION['isian_kategori']);

$anggota = $is_admin ? $koneksi->query(
    "SELECT id, username, nama_lengkap, peran, status FROM users
     ORDER BY CASE status WHEN 'pending' THEN 1 WHEN 'aktif' THEN 2 ELSE 3 END, id"
)->fetchAll() : [];
$menunggu = array_filter($anggota, fn($u) => $u['status'] === 'pending');
$jml_aktif = count(array_filter($anggota, fn($u) => $u['status'] === 'aktif'));

const PILIHAN_IKON = [
    'fa-mug-hot' => 'Minuman', 'fa-cart-shopping' => 'Belanja', 'fa-gas-pump' => 'Bensin', 'fa-house' => 'Rumah', 'fa-bolt' => 'Listrik', 'fa-wifi' => 'Internet',
    'fa-baby' => 'Bayi', 'fa-paw' => 'Hewan', 'fa-dumbbell' => 'Olahraga', 'fa-plane' => 'Perjalanan', 'fa-phone' => 'Telepon', 'fa-shirt' => 'Pakaian',
    'fa-gamepad' => 'Permainan', 'fa-graduation-cap' => 'Sekolah', 'fa-gift' => 'Hadiah', 'fa-heart-pulse' => 'Kesehatan', 'fa-book' => 'Buku', 'fa-tag' => 'Label',
];
// Baris tambahan yang hanya muncul untuk kategori pemasukan
const PILIHAN_IKON_MASUK = [
    'fa-money-bill-wave' => 'Uang', 'fa-briefcase' => 'Pekerjaan', 'fa-coins' => 'Koin', 'fa-piggy-bank' => 'Tabungan', 'fa-store' => 'Toko', 'fa-hand-holding-dollar' => 'Pemberian',
];
const PILIHAN_WARNA = [
    '#ef5350' => 'Merah', '#ff7043' => 'Oranye', '#ec407a' => 'Merah muda', '#ab47bc' => 'Ungu', '#5c6bc0' => 'Nila',
    '#42a5f5' => 'Biru', '#26a69a' => 'Toska', '#43a047' => 'Hijau', '#8d6e63' => 'Cokelat', '#6c757d' => 'Abu-abu',
];

$url = fn(string $bagian, array $param = []): string => 'pengaturan.php?' . http_build_query(['bagian' => $bagian] + $param);
$pilih_tema = '<div class="segmen" role="group" aria-label="Tema">'
    . '<button type="button" data-tema="light">Terang</button><button type="button" data-tema="dark">Gelap</button>'
    . '<button type="button" data-tema="system">Ikut <span class="hanya-lebar">perangkat</span><span class="hanya-hp">HP</span></button></div>';

/** Tombol aksi untuk satu anggota. */
$aksi_anggota = function (array $u, string $aksi, string $nama, string $kelas, string $yakin = '', string $dari = ''): string {
    return '<form action="pengaturan.php" method="post"' . ($yakin !== '' ? ' data-yakin="' . e($yakin) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="user_id" value="' . (int) $u['id'] . '">'
        . ($dari !== '' ? '<input type="hidden" name="dari" value="' . e($dari) . '">' : '')
        . '<button name="user_aksi" value="' . $aksi . '" class="btn ' . $kelas . '">' . $nama . '<span class="visually-hidden"> ' . e($u['nama_lengkap']) . '</span></button></form>';
};
/** Pilihan ikon sebagai radio. */
$radio_ikon = function (array $pilihan) use ($isian): void {
    foreach ($pilihan as $ikon => $nama): ?>
        <label title="<?= $nama ?>"><input type="radio" name="ikon" value="<?= $ikon ?>"<?= $isian['ikon'] === $ikon ? ' checked' : '' ?>><i class="fas <?= $ikon ?>" aria-hidden="true"></i><span class="visually-hidden"><?= $nama ?></span></label>
    <?php endforeach;
};

$flash = get_flash();
$pesan = tampilkan_flash($flash, '', 'pengaturan.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#14525c">
    <title><?= $diminta ? e($daftar_bagian[$bagian]) . ' — ' : '' ?>Atur — FinTrack</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
    <script>(function(){try{var t=localStorage.getItem("appTheme");if(!t)t=window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);}catch(e){}})();</script>
</head>
<body>
    <div class="app-container">
        <?php require __DIR__ . '/partial_sidebar.php'; ?>

        <main class="content atur" data-lihat="<?= $diminta ? 'bagian' : 'menu' ?>" data-panel="<?= $baru ? 'baru' : 'kosong' ?>">
            <header class="content-header kepala">
                <?php if ($diminta): ?>
                    <a class="tombol-ikon atur-balik hanya-hp" href="pengaturan.php" aria-label="Kembali ke Atur"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
                    <h1><span class="hanya-lebar">Atur</span><span class="hanya-hp"><?= e($daftar_bagian[$bagian]) ?></span></h1>
                    <?php if ($bagian === 'kategori'): ?><a class="tombol-kepala" href="<?= e($url('kategori', ['jenis' => $jenis, 'baru' => 1])) ?>" data-baru-buka>Tambah</a><?php endif; ?>
                <?php else: ?>
                    <h1>Atur</h1>
                    <div class="atur-profil hanya-hp">
                        <span class="avatar" aria-hidden="true"><?= e(inisial($USER['nama_lengkap'])) ?></span>
                        <p><b><?= e($USER['nama_lengkap']) ?></b><small><?= e($USER['username']) ?><?= $is_admin ? ', admin' : '' ?></small></p>
                    </div>
                <?php endif; ?>
            </header>

            <?= !$diminta ? $pesan : '' ?>

            <div class="atur-grid" data-bagian="<?= $bagian ?>">
                <nav class="atur-menu" aria-label="Bagian pengaturan">
                    <h2>Catatan keuangan</h2>
                    <div class="atur-kartu">
                        <a class="atur-baris nilai" href="<?= e($url('kategori')) ?>"<?= $bagian === 'kategori' ? ' aria-current="true"' : '' ?>>
                            <span class="atur-ikon"><i class="fas fa-tags" aria-hidden="true"></i></span>
                            <span class="atur-nama"><b>Kategori</b><small><span class="hanya-lebar">Ikon dan warna</span><span class="hanya-hp"><?= count($kategori['pengeluaran']) + count($kategori['pemasukan']) ?></span></small></span>
                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </a>
                        <a class="atur-baris nilai" href="<?= e($url('saldo')) ?>"<?= $bagian === 'saldo' ? ' aria-current="true"' : '' ?>>
                            <span class="atur-ikon"><i class="fas fa-wallet" aria-hidden="true"></i></span>
                            <span class="atur-nama"><b>Saldo awal</b><small><?= $saldo_teks ?></small></span>
                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </a>
                    </div>

                    <?php if ($is_admin): ?>
                        <h2>Keluarga</h2>
                        <div class="atur-kartu">
                            <?php foreach ($menunggu as $u): ?>
                                <div class="atur-baris hanya-hp">
                                    <span class="atur-ikon"><i class="fas fa-user" aria-hidden="true"></i></span>
                                    <span class="atur-nama"><b><?= e($u['nama_lengkap']) ?></b><small>Menunggu persetujuan</small></span>
                                    <?= $aksi_anggota($u, 'setujui', 'Setujui', 'btn-primary', '', 'menu') ?>
                                </div>
                            <?php endforeach; ?>
                            <a class="atur-baris nilai" href="<?= e($url('anggota')) ?>"<?= $bagian === 'anggota' ? ' aria-current="true"' : '' ?>>
                                <span class="atur-ikon"><i class="fas fa-users" aria-hidden="true"></i></span>
                                <span class="atur-nama"><b><span class="hanya-lebar">Anggota</span><span class="hanya-hp">Semua anggota</span></b><small><span class="hanya-lebar"><?= $menunggu ? count($menunggu) . ' menunggu persetujuan' : $jml_aktif . ' anggota' ?></span><span class="hanya-hp"><?= $jml_aktif ?></span></small></span>
                                <i class="fas fa-chevron-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    <?php endif; ?>

                    <h2>Tampilan</h2>
                    <div class="atur-kartu">
                        <a class="atur-baris hanya-lebar" href="<?= e($url('tampilan')) ?>"<?= $bagian === 'tampilan' ? ' aria-current="true"' : '' ?>>
                            <span class="atur-nama"><b>Tampilan</b><small data-tema-teks>Terang atau gelap</small></span>
                        </a>
                        <div class="atur-tema hanya-hp"><?= $pilih_tema ?></div>
                    </div>

                    <h2>Data dan akun</h2>
                    <div class="atur-kartu">
                        <?php if ($is_admin): ?>
                            <a class="atur-baris" href="<?= e($url('backup')) ?>"<?= $bagian === 'backup' ? ' aria-current="true"' : '' ?>>
                                <span class="atur-ikon"><i class="fas fa-database" aria-hidden="true"></i></span>
                                <span class="atur-nama"><b><span class="hanya-lebar">Backup data</span><span class="hanya-hp">Unduh backup</span></b><small><span class="hanya-lebar">Khusus admin</span><span class="hanya-hp">Data semua anggota, format SQL</span></small></span>
                                <i class="fas fa-chevron-right" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                        <a class="atur-baris hanya-hp" href="logout.php">
                            <span class="atur-ikon"><i class="fas fa-right-from-bracket" aria-hidden="true"></i></span>
                            <span class="atur-nama"><b>Keluar dari akun</b></span>
                        </a>
                    </div>
                </nav>

                <section class="atur-isi" aria-labelledby="bagianJudul">
                    <div class="judul-baris">
                        <h2 id="bagianJudul" class="judul-bagian hanya-lebar"><?= $bagian === 'anggota' ? 'Anggota keluarga' : e($daftar_bagian[$bagian]) ?></h2>
                        <?php if ($bagian === 'kategori'): ?>
                            <a class="btn btn-lembut atur-tambah" href="<?= e($url('kategori', ['jenis' => $jenis, 'baru' => 1])) ?>" data-baru-buka><i class="fas fa-plus" aria-hidden="true"></i> Kategori baru</a>
                            <div class="segmen" role="group" aria-label="Jenis kategori">
                                <?php foreach (['pengeluaran' => 'Pengeluaran', 'pemasukan' => 'Pemasukan'] as $kunci => $nama): ?>
                                    <a href="<?= e($url('kategori', $kunci === 'pemasukan' ? ['jenis' => $kunci] : [])) ?>" data-jenis="<?= $kunci ?>"<?= $jenis === $kunci ? ' aria-current="true"' : '' ?>><?= $nama ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?= $diminta && !$baru ? $pesan : '' ?>

<?php if ($bagian === 'kategori'): ?>
                    <form action="pengaturan.php" method="post" id="formHapusKategori">
                        <?= csrf_field() ?>
                        <input type="hidden" name="hapus_kategori" value="1">
                        <?php foreach ($kategori as $kunci => $daftar): ?>
                            <ul class="atur-daftar" data-daftar="<?= $kunci ?>"<?= $jenis !== $kunci ? ' hidden' : '' ?>>
                                <?php foreach ($daftar as $k): ?>
                                    <li>
                                        <span class="tx-ic" style="--kat: <?= e($k['warna']) ?>"><i class="fas <?= e($k['ikon']) ?>" aria-hidden="true"></i></span>
                                        <span class="tx-main"><span class="tx-title"><?= e($k['nama']) ?></span><span class="tx-sub"><?= $k['dipakai'] ? "Dipakai {$k['dipakai']} kali" : 'Belum dipakai' ?></span></span>
                                        <button type="submit" class="tombol-ikon" name="kategori_id" value="<?= (int) $k['id'] ?>" aria-label="Hapus <?= e($k['nama']) ?>"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </li>
                                <?php endforeach; ?>
                                <?php if (!$daftar): ?><li class="empty-state">Belum ada kategori <?= $kunci ?>.</li><?php endif; ?>
                            </ul>
                        <?php endforeach; ?>
                    </form>

<?php elseif ($bagian === 'saldo'): ?>
                    <p class="atur-jelas">Uang yang kamu punya sebelum mulai mencatat di sini.</p>
                    <form action="pengaturan.php" method="post" class="atur-form">
                        <?= csrf_field() ?>
                        <div class="rp-box">
                            <span aria-hidden="true">Rp</span>
                            <input type="text" class="js-rupiah" id="saldo_awal" name="saldo_awal" aria-label="Saldo awal dalam rupiah" inputmode="numeric" autocomplete="off" maxlength="17" placeholder="0" value="<?= number_format(abs($saldo_awal), 0, '', '') ?>" required>
                        </div>
                        <p class="terbilang-teks" data-terbilang-for="saldo_awal" aria-live="polite"></p>
                        <label class="check-row"><input type="checkbox" name="minus" value="1"<?= $saldo_awal < 0 ? ' checked' : '' ?>> Saldonya minus, misalnya masih berutang</label>
                        <button type="submit" name="update_saldo" class="btn btn-primary btn-block">Simpan saldo awal</button>
                    </form>

<?php elseif ($bagian === 'anggota'): ?>
                    <ul class="atur-daftar atur-anggota">
                        <?php foreach ($anggota as $u):
                            $diri = (int) $u['id'] === $UID;
                            $ket = array_filter([$u['username'], $u['peran'] === 'admin' ? 'admin' : '', $diri ? 'akun kamu' : ['pending' => 'menunggu persetujuan', 'aktif' => 'aktif', 'nonaktif' => 'nonaktif'][$u['status']]]);
                        ?>
                            <li>
                                <span class="tx-main"><span class="tx-title"><?= e($u['nama_lengkap']) ?></span><span class="tx-sub"><?= e(implode(', ', $ket)) ?></span></span>
                                <?php if (!$diri && $u['status'] === 'pending'): ?>
                                    <?= $aksi_anggota($u, 'nonaktifkan', 'Tolak', 'btn-hapus-teks', "Tolak pendaftaran {$u['nama_lengkap']}?") ?>
                                    <?= $aksi_anggota($u, 'setujui', 'Setujui', 'btn-primary') ?>
                                <?php elseif (!$diri && $u['status'] === 'aktif'): ?>
                                    <?= $aksi_anggota($u, 'nonaktifkan', 'Nonaktifkan', 'btn-hapus-teks', "Nonaktifkan akun {$u['nama_lengkap']}? Datanya tetap tersimpan.") ?>
                                <?php elseif (!$diri): ?>
                                    <?= $aksi_anggota($u, 'aktifkan', 'Aktifkan', 'btn-lembut') ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>

<?php elseif ($bagian === 'tampilan'): ?>
                    <p class="atur-jelas">Tema disimpan di perangkat yang sedang kamu pakai.</p>
                    <?= $pilih_tema ?>

<?php else: ?>
                    <p class="atur-jelas">Unduh data semua anggota dalam format SQL PostgreSQL. Sesi login tidak disertakan. Simpan filenya di tempat aman.</p>
                    <form action="pengaturan.php" method="post">
                        <?= csrf_field() ?>
                        <button type="submit" name="backup_db" class="btn btn-primary"><i class="fas fa-download" aria-hidden="true"></i> Unduh backup</button>
                    </form>
<?php endif; ?>
                </section>

<?php if ($bagian === 'kategori'): $tutup = $url('kategori', $jenis === 'pemasukan' ? ['jenis' => $jenis] : []); ?>
                <?php /* Kolom ketiga di layar lebar, laci di laptop kecil, lembar bawah di HP */ ?>
                <a class="panel-tirai" href="<?= e($tutup) ?>" data-baru-tutup tabindex="-1" aria-hidden="true"></a>
                <aside class="panel atur-baru" aria-labelledby="baruJudul">
                    <div class="panel-kepala">
                        <h2 class="judul-bagian" id="baruJudul" tabindex="-1">Kategori baru</h2>
                        <a class="tombol-ikon" href="<?= e($tutup) ?>" data-baru-tutup aria-label="Tutup"><i class="fas fa-xmark" aria-hidden="true"></i></a>
                    </div>
                    <?= $baru ? $pesan : '' ?>
                    <form action="pengaturan.php" method="post" id="formKategori">
                        <?= csrf_field() ?>
                        <div class="baru-nama">
                            <span class="tx-ic" data-pratinjau style="--kat: <?= e($isian['warna']) ?>" aria-hidden="true"><i class="fas <?= e($isian['ikon']) ?>"></i></span>
                            <div>
                                <label for="nama" class="form-label">Nama</label>
                                <input type="text" class="form-control" id="nama" name="nama" value="<?= e($isian['nama']) ?>" placeholder="Contoh: jajan anak" maxlength="60" autocomplete="off" required>
                            </div>
                        </div>
                        <div class="segmen baru-jenis" role="radiogroup" aria-label="Jenis">
                            <label><input type="radio" name="tipe" value="pengeluaran"<?= $jenis === 'pengeluaran' ? ' checked' : '' ?>>Pengeluaran</label>
                            <label><input type="radio" name="tipe" value="pemasukan"<?= $jenis === 'pemasukan' ? ' checked' : '' ?>>Pemasukan</label>
                        </div>
                        <fieldset>
                            <legend class="form-label">Ikon</legend>
                            <div class="pilih-ikon"><?php $radio_ikon(PILIHAN_IKON); ?></div>
                            <div class="pilih-ikon ikon-masuk"><?php $radio_ikon(PILIHAN_IKON_MASUK); ?></div>
                        </fieldset>
                        <fieldset>
                            <legend class="form-label">Warna</legend>
                            <div class="pilih-warna">
                                <?php foreach (PILIHAN_WARNA as $warna => $nama): ?>
                                    <label title="<?= $nama ?>" style="--kat: <?= $warna ?>"><input type="radio" name="warna" value="<?= $warna ?>"<?= $isian['warna'] === $warna ? ' checked' : '' ?>><span class="visually-hidden"><?= $nama ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <button type="submit" name="tambah_kategori" class="btn btn-primary btn-block">Tambah kategori</button>
                    </form>
                </aside>
<?php endif; ?>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="script.js?v=<?= filemtime(__DIR__ . '/script.js') ?>"></script>
    <script src="pengaturan.js?v=<?= filemtime(__DIR__ . '/pengaturan.js') ?>" defer></script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
