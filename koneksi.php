<?php
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session.php';

/* ================================================================== *
 *  Konstanta
 * ================================================================== */

const KATEGORI_DEFAULT = [
    ['Gaji', 'pemasukan', 'fa-money-check-dollar', '#2e7d32'],
    ['Bonus', 'pemasukan', 'fa-gift', '#43a047'],
    ['Penjualan', 'pemasukan', 'fa-store', '#66bb6a'],
    ['Transfer Masuk', 'pemasukan', 'fa-arrow-down', '#1b5e20'],
    ['Lainnya (Masuk)', 'pemasukan', 'fa-circle-plus', '#81c784'],
    ['Makanan & Minuman', 'pengeluaran', 'fa-utensils', '#ef5350'],
    ['Transportasi', 'pengeluaran', 'fa-car', '#ff7043'],
    ['Belanja', 'pengeluaran', 'fa-bag-shopping', '#ec407a'],
    ['Tagihan & Utilitas', 'pengeluaran', 'fa-file-invoice-dollar', '#ab47bc'],
    ['Kesehatan', 'pengeluaran', 'fa-heart-pulse', '#26a69a'],
    ['Hiburan', 'pengeluaran', 'fa-clapperboard', '#5c6bc0'],
    ['Pendidikan', 'pengeluaran', 'fa-book', '#42a5f5'],
    ['Lainnya (Keluar)', 'pengeluaran', 'fa-circle-minus', '#9e9e9e'],
];

/* ================================================================== *
 *  Helper umum
 * ================================================================== */

/** Escape untuk output HTML (cegah XSS). */
function e($str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

/** Token CSRF untuk sesi ini. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Input hidden CSRF untuk ditaruh di dalam <form>. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/** Validasi token CSRF pada request POST; hentikan eksekusi bila salah. */
function csrf_check(): void
{
    $token = $_POST['csrf'] ?? '';
    $sesi  = $_SESSION['csrf'] ?? '';
    if ($sesi === '' || !is_string($token) || $token === '' || !hash_equals($sesi, $token)) {
        http_response_code(419);
        die('Sesi tidak valid / token CSRF salah. Silakan kembali dan coba lagi.');
    }
}

/** Simpan pesan singkat untuk ditampilkan sekali di halaman berikutnya. */
function set_flash(string $pesan, string $tipe = 'success'): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

/** Ambil & hapus pesan flash (hanya tampil sekali). */
function get_flash(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/* ================================================================== *
 *  Autentikasi
 * ================================================================== */

/** Buat cookie "ingat saya" (berlaku 30 hari). */
function set_cookie_ingat(PDO $koneksi, int $user_id): void
{
    $selector  = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $hash      = hash('sha256', $validator);
    $exp       = date('Y-m-d H:i:s', time() + 30 * 24 * 3600);

    $stmt = $koneksi->prepare(
        "INSERT INTO auth_token (user_id, selector, validator_hash, kadaluarsa) VALUES (?, ?, ?, ?)"
    );
    $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    $stmt->bindValue(2, $selector, PDO::PARAM_STR);
    $stmt->bindValue(3, $hash, PDO::PARAM_STR);
    $stmt->bindValue(4, $exp, PDO::PARAM_STR);
    $stmt->execute();
    $stmt->closeCursor();

    setcookie('ingat', $selector . ':' . $validator, [
        'expires'  => time() + 30 * 24 * 3600,
        'path'     => '/',
        'secure'   => session_get_cookie_params()['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Periksa cookie "ingat saya"; kembalikan user_id atau null. */
function cek_cookie_ingat(PDO $koneksi): ?int
{
    $raw = $_COOKIE['ingat'] ?? '';
    if (!is_string($raw) || !str_contains($raw, ':')) {
        return null;
    }
    [$selector, $validator] = explode(':', $raw, 2);

    $stmt = $koneksi->prepare(
        "SELECT user_id, validator_hash, kadaluarsa FROM auth_token WHERE selector = ?"
    );
    $stmt->bindValue(1, $selector, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch();
    $stmt->closeCursor();

    if (!$row || strtotime($row['kadaluarsa']) < time()) {
        return null;
    }
    if (!hash_equals($row['validator_hash'], hash('sha256', $validator))) {
        return null;
    }
    return (int) $row['user_id'];
}

/** Hapus cookie & token "ingat saya". */
function hapus_cookie_ingat(PDO $koneksi): void
{
    $raw = $_COOKIE['ingat'] ?? '';
    if (is_string($raw) && str_contains($raw, ':')) {
        [$selector] = explode(':', $raw, 2);
        $stmt = $koneksi->prepare("DELETE FROM auth_token WHERE selector = ?");
        $stmt->bindValue(1, $selector, PDO::PARAM_STR);
        $stmt->execute();
        $stmt->closeCursor();
    }
    setcookie('ingat', '', ['expires' => time() - 3600, 'path' => '/']);
}

/** User yang sedang login (atau null). Ikut memeriksa cookie "ingat saya". */
function user_saat_ini(PDO $koneksi): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }

    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) {
        $uid = cek_cookie_ingat($koneksi);
        if ($uid) {
            $_SESSION['uid'] = $uid;
        }
    }
    if (!$uid) {
        return $cache = null;
    }

    $stmt = $koneksi->prepare(
        "SELECT id, username, nama_lengkap, peran, status FROM users WHERE id = ?"
    );
    $stmt->bindValue(1, $uid, PDO::PARAM_INT);
    $stmt->execute();
    $u = $stmt->fetch();
    $stmt->closeCursor();

    if (!$u || $u['status'] !== 'aktif') {
        unset($_SESSION['uid']);
        return $cache = null;
    }
    return $cache = $u;
}

/** Wajib login; kalau belum, alihkan ke halaman login. */
function wajib_login(PDO $koneksi): array
{
    $u = user_saat_ini($koneksi);
    if (!$u) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

/** Wajib admin. */
function wajib_admin(PDO $koneksi): array
{
    $u = wajib_login($koneksi);
    if ($u['peran'] !== 'admin') {
        http_response_code(403);
        die('Halaman ini khusus admin. <a href="index.php">Kembali ke Dashboard</a>');
    }
    return $u;
}

/** Salin kategori bawaan untuk seorang user. */
function seed_kategori_untuk_user(PDO $koneksi, int $user_id): void
{
    $stmt = $koneksi->prepare(
        "INSERT INTO kategori (user_id, nama, tipe, ikon, warna) VALUES (?, ?, ?, ?, ?) ON CONFLICT (user_id, nama, tipe) DO NOTHING"
    );
    foreach (KATEGORI_DEFAULT as [$nama, $tipe, $ikon, $warna]) {
        $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
        $stmt->bindValue(2, $nama, PDO::PARAM_STR);
        $stmt->bindValue(3, $tipe, PDO::PARAM_STR);
        $stmt->bindValue(4, $ikon, PDO::PARAM_STR);
        $stmt->bindValue(5, $warna, PDO::PARAM_STR);
        $stmt->execute();
    }
    $stmt->closeCursor();
}

/**
 * Baris atas header: chip [inisial · nama · peran] di kiri, tombol tema +
 * Keluar (ikon) di kanan. Ditaruh di atas <h1> pada .content-header.
 */
function topbar_user(array $user): string
{
    $nama     = trim($user['nama_lengkap']);
    $inisial  = mb_strtoupper(mb_substr($nama !== '' ? $nama : '?', 0, 1, 'UTF-8'), 'UTF-8');
    $peran    = $user['peran'] === 'admin'
        ? "<span class='user-chip-role'>admin</span>"
        : '';

    return '<div class="header-bar">'
        . '<span class="user-chip">'
        .   '<span class="user-chip-av">' . e($inisial) . '</span>'
        .   '<span class="user-chip-name">' . e($nama) . '</span>'
        .   $peran
        . '</span>'
        . '<span class="header-bar-right">'
        .   '<button type="button" class="theme-toggle" id="themeToggle" title="Ganti tema terang / gelap" aria-label="Mode gelap">'
        .     '<i class="fas fa-moon"></i>'
        .   '</button>'
        .   '<a href="logout.php" class="logout-btn" title="Keluar" aria-label="Keluar">'
        .     '<i class="fas fa-right-from-bracket"></i>'
        .   '</a>'
        . '</span>'
        . '</div>';
}

/* ================================================================== *
 *  Helper data
 * ================================================================== */

/** Daftar kategori milik satu user (opsional difilter per tipe). */
function ambil_kategori(PDO $koneksi, int $user_id, ?string $tipe = null): array
{
    if ($tipe !== null) {
        $stmt = $koneksi->prepare(
            "SELECT * FROM kategori WHERE user_id = ? AND tipe = ? ORDER BY nama"
        );
        $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
        $stmt->bindValue(2, $tipe, PDO::PARAM_STR);
    } else {
        $stmt = $koneksi->prepare(
            "SELECT * FROM kategori WHERE user_id = ? ORDER BY tipe, nama"
        );
        $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    }
    $stmt->execute();
    $res = $stmt;
    $data = [];
    while ($row = $res->fetch()) {
        $data[] = $row;
    }
    $stmt->closeCursor();
    return $data;
}

/** Saldo awal milik satu user. */
function saldo_awal_user(PDO $koneksi, int $user_id): float
{
    $stmt = $koneksi->prepare("SELECT saldo_awal FROM saldo WHERE user_id = ?");
    $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch();
    $stmt->closeCursor();
    return $row ? (float) $row['saldo_awal'] : 0.0;
}

/**
 * Saldo pada awal sebuah tanggal: saldo awal (Pengaturan) + semua pemasukan
 * − semua pengeluaran SEBELUM $tanggal. Dipakai Beranda, Laporan, dan PDF
 * agar sisa uang bulan lalu ikut terbawa.
 */
function saldo_sebelum(PDO $koneksi, int $user_id, string $tanggal): float
{
    $stmt = $koneksi->prepare(
        "SELECT COALESCE(SUM(CASE WHEN tipe = 'pemasukan' THEN jumlah ELSE -jumlah END), 0) AS net
         FROM transaksi WHERE user_id = ? AND tanggal < ?"
    );
    $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    $stmt->bindValue(2, $tanggal, PDO::PARAM_STR);
    $stmt->execute();
    $net = (float) $stmt->fetch()['net'];
    $stmt->closeCursor();
    return saldo_awal_user($koneksi, $user_id) + $net;
}

/** Badge tipe transaksi (pemasukan / pengeluaran). */
function badge_tipe(string $tipe): string
{
    $bg = $tipe === 'pemasukan' ? 'bg-success' : 'bg-danger';
    return "<span class='badge $bg'>" . ucfirst($tipe) . "</span>";
}

/** Chip kategori berwarna; tampilkan "-" bila transaksi tanpa kategori. */
function chip_kategori(?string $nama, ?string $ikon, ?string $warna): string
{
    if (!$nama) {
        return "<span class='text-muted'>-</span>";
    }
    return "<span class='kategori-chip' style='--kat:" . e($warna ?: '#6c757d') . "'>"
        . "<i class='fas " . e($ikon ?: 'fa-tag') . "'></i> " . e($nama) . "</span>";
}

/* ================================================================== *
 *  Tanggal & rupiah
 * ================================================================== */

const NAMA_BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const NAMA_HARI  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function rupiah(float $n): string
{
    return "Rp\u{00A0}" . number_format($n, 0, ',', '.'); // spasi tak-putus: "Rp" tidak terpisah dari angkanya
}

/** "Hari ini", "Kemarin", "3 Desember", atau "3 Desember 2025" bila beda tahun. */
function label_hari(string $tgl): string
{
    $ts = strtotime($tgl);
    if (date('Y-m-d', $ts) === date('Y-m-d')) {
        return 'Hari ini';
    }
    if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'))) {
        return 'Kemarin';
    }
    $teks = date('j', $ts) . ' ' . NAMA_BULAN[(int) date('n', $ts)];
    return date('Y', $ts) === date('Y') ? $teks : $teks . ' ' . date('Y', $ts);
}

/** Kelompokkan baris transaksi per tanggal: [Y-m-d => ['rows' => [...], 'total' => bersih]]. */
function kelompok_per_hari(array $rows): array
{
    $hari = [];
    foreach ($rows as $r) {
        $tgl = date('Y-m-d', strtotime($r['tanggal']));
        $hari[$tgl]['rows'][] = $r;
        $hari[$tgl]['total'] = ($hari[$tgl]['total'] ?? 0)
            + ($r['tipe'] === 'pemasukan' ? 1 : -1) * (float) $r['jumlah'];
    }
    return $hari;
}

/** Judul satu hari di daftar riwayat. */
function judul_hari(string $tgl, float $total): string
{
    return '<h3 class="tx-day"><span>' . e(label_hari($tgl)) . '</span><span>'
        . ($total >= 0 ? '+' : '−') . ' ' . rupiah(abs($total)) . '</span></h3>';
}

/** Satu baris transaksi: ikon kategori, keterangan, nominal; menuju halaman edit. */
function tx_item(array $r, string $kembali): string
{
    $masuk = $r['tipe'] === 'pemasukan';
    $warna = $r['kategori_warna'] ?: ($masuk ? 'var(--income)' : 'var(--text-muted)');
    $ikon  = $r['kategori_ikon'] ?: ($masuk ? 'fa-arrow-down' : 'fa-tag');
    return '<a class="tx-item" href="edit.php?id=' . (int) $r['id'] . '&amp;kembali=' . urlencode($kembali) . '">'
        . '<span class="tx-ic" style="--kat: ' . e($warna) . '"><i class="fas ' . e($ikon) . '" aria-hidden="true"></i></span>'
        . '<span class="tx-main"><span class="tx-title">' . e($r['keterangan']) . '</span>'
        . '<span class="tx-sub">' . e($r['kategori_nama'] ?: 'Tanpa kategori') . '</span></span>'
        . '<span class="tx-amt' . ($masuk ? ' in' : '') . '">' . ($masuk ? '+' : '−') . ' ' . rupiah((float) $r['jumlah']) . '</span>'
        . '</a>';
}

/**
 * Daftar transaksi per hari dengan kotak centang untuk hapus massal.
 *
 * @param array  $rows    Baris transaksi (hasil JOIN dengan kategori).
 * @param string $kembali Halaman tujuan redirect setelah edit / hapus.
 */
function render_daftar_transaksi(array $rows, string $kembali): void
{
    if (!$rows) {
        echo '<p class="empty-state"><i class="fas fa-receipt"></i> Tidak ada transaksi untuk periode ini.</p>';
        return;
    }
    echo '<form action="hapus.php" method="post" class="form-hapus-massal">' . csrf_field()
        . '<input type="hidden" name="kembali" value="' . e($kembali) . '">'
        . '<div class="tx-pilih-bar">'
        . '<label class="check-row"><input type="checkbox" class="cb-all"> Pilih semua</label>'
        . '<button type="submit" class="btn btn-sm btn-outline-danger" disabled><i class="fas fa-trash" aria-hidden="true"></i> <span>Hapus (<span class="cb-count">0</span>)</span></button>'
        . '</div>';
    foreach (kelompok_per_hari($rows) as $tgl => $hari) {
        echo judul_hari($tgl, $hari['total']);
        foreach ($hari['rows'] as $r) {
            echo '<div class="tx-row"><input type="checkbox" class="cb-item" name="ids[]" value="' . (int) $r['id'] . '"'
                . ' aria-label="Pilih ' . e($r['keterangan']) . '">' . tx_item($r, $kembali) . '</div>';
        }
    }
    echo '</form>';
}
