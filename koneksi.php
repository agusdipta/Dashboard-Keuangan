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
function set_flash(string $pesan, string $tipe = 'success', ?int $id = null): void
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan, 'id' => $id];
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

/** Huruf pertama nama, untuk avatar. */
function inisial(string $nama): string
{
    $nama = trim($nama);
    return mb_strtoupper(mb_substr($nama !== '' ? $nama : '?', 0, 1, 'UTF-8'), 'UTF-8');
}

/** Tombol tema + Keluar di kepala halaman (hanya tampil di HP; layar lebar memakai sidebar). */
function tombol_akun(): string
{
    return '<div class="header-bar">'
        . '<button type="button" class="theme-toggle" id="themeToggle" title="Ganti tema terang / gelap" aria-label="Mode gelap">'
        .   '<i class="fas fa-moon"></i>'
        . '</button>'
        . '<a href="logout.php" class="logout-btn" title="Keluar" aria-label="Keluar">'
        .   '<i class="fas fa-right-from-bracket"></i>'
        . '</a>'
        . '</div>';
}

/** Pesan flash: cap "Tercatat", bilah "Urungkan" setelah hapus, atau notifikasi biasa. */
function tampilkan_flash(?array $flash, string $kembali, string $urungkan = 'hapus.php'): string
{
    if (!$flash) {
        return '';
    }
    $pesan = e($flash['pesan']);
    if ($flash['tipe'] === 'tercatat') {
        return '<div class="app-flash tercatat" role="status"><span class="tercatat-cap">Tercatat</span><p>' . $pesan . '</p></div>';
    }
    if ($flash['tipe'] === 'urung') {
        return '<form action="' . $urungkan . '" method="post" class="app-flash urung" role="status">' . csrf_field()
            . '<input type="hidden" name="aksi" value="urungkan">'
            . '<input type="hidden" name="kembali" value="' . e($kembali) . '">'
            . '<span>' . $pesan . '</span><button type="submit">Urungkan</button></form>';
    }
    return '<div class="alert alert-' . e($flash['tipe']) . ' app-flash" role="status"><i class="fas fa-'
        . ($flash['tipe'] === 'success' ? 'circle-check' : 'circle-exclamation') . '" aria-hidden="true"></i> ' . $pesan . '</div>';
}

/**
 * Halaman tujuan setelah ubah / hapus. Hanya halaman sendiri yang diterima, dan
 * hanya filter daftar yang dikenal yang ikut dibawa (mencegah redirect ke situs lain).
 */
function url_kembali(mixed $raw): string
{
    $bagian = is_string($raw) ? parse_url($raw) : false;
    $halaman = $bagian['path'] ?? '';
    if (!$bagian || isset($bagian['scheme']) || isset($bagian['host'])
        || !in_array($halaman, ['index.php', 'laporan.php', 'transaksi.php'], true)) {
        return 'index.php';
    }
    parse_str($bagian['query'] ?? '', $param);
    $param = array_filter(
        array_intersect_key($param, array_flip(['tanggal_mulai', 'tanggal_akhir', 'q', 'jenis', 'urut', 'arah', 'hal', 'kategori', 'hari'])),
        fn($v) => is_string($v) && $v !== ''
    );
    return $halaman . ($param ? '?' . http_build_query($param) : '');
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

/* ================================================================== *
 *  Tanggal & rupiah
 * ================================================================== */

const NAMA_BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const NAMA_HARI  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function rupiah(float $n): string
{
    return "Rp\u{00A0}" . number_format($n, 0, ',', '.'); // spasi tak-putus: "Rp" tidak terpisah dari angkanya
}

/** "Rp 698.000 lebih banyak dari November"; laporan.js menulis kalimat yang sama saat grafik disorot. */
function teks_banding(float $beda, string $acuan): string
{
    return round($beda) == 0.0
        ? "Sama dengan $acuan"
        : rupiah(abs($beda)) . ($beda > 0 ? ' lebih banyak' : ' lebih sedikit') . " dari $acuan";
}

/** "Des" dari sebuah timestamp. */
function bulan_pendek(int $ts): string
{
    return mb_substr(NAMA_BULAN[(int) date('n', $ts)], 0, 3);
}

/** Tanggal Y-m-d yang benar-benar ada; tahunnya dibatasi supaya salah ketik tidak menjadi rentang ribuan tahun. */
function tanggal_sah(mixed $isi): bool
{
    $d = is_string($isi) ? DateTime::createFromFormat('!Y-m-d', $isi) : false;
    return $d && $d->format('Y-m-d') === $isi && $isi >= '1990-01-01' && $isi <= '2100-12-31';
}

/** Periode dari ?tanggal_mulai=&tanggal_akhir= sebagai [mulai, akhir]; bawaannya bulan ini. */
function baca_periode(): array
{
    $baca = fn(string $nama, string $bawaan): string => tanggal_sah($_GET[$nama] ?? null) ? $_GET[$nama] : $bawaan;
    $periode = [$baca('tanggal_mulai', date('Y-m-01')), $baca('tanggal_akhir', date('Y-m-t'))];
    sort($periode);
    return $periode;
}

/** Jumlah bulan kalender penuh dalam periode (1 = tepat satu bulan); 0 bila tidak pas awal/akhir bulan. */
function bulan_penuh(string $mulai, string $akhir): int
{
    [$a, $b] = [strtotime($mulai), strtotime($akhir)];
    if (date('j', $a) !== '1' || date('j', $b) !== date('t', $b)) {
        return 0;
    }
    return ((int) date('Y', $b) - (int) date('Y', $a)) * 12 + (int) date('n', $b) - (int) date('n', $a) + 1;
}

/** "Desember", "1–15 November", "Okt – Des", "2025"; tahun ditulis bila bukan tahun ini atau diminta. */
function nama_periode(string $mulai, string $akhir, bool $dengan_tahun = false): string
{
    [$a, $b] = [strtotime($mulai), strtotime($akhir)];
    [$tahun_a, $tahun_b] = [date('Y', $a), date('Y', $b)];
    $tahun = $dengan_tahun || $tahun_a !== $tahun_b || $tahun_b !== date('Y') ? " $tahun_b" : '';
    $bulan = bulan_penuh($mulai, $akhir);
    $nama_b = NAMA_BULAN[(int) date('n', $b)];

    if ($bulan === 1) {
        return $nama_b . $tahun;
    }
    if ($bulan === 12 && $tahun_a === $tahun_b) {
        return $tahun_b;
    }
    if (date('Y-m', $a) === date('Y-m', $b)) {
        return ($mulai === $akhir ? '' : date('j', $a) . '–') . date('j', $b) . ' ' . $nama_b . $tahun;
    }
    $sisi = fn(int $ts): string => ($bulan ? '' : date('j', $ts) . ' ') . bulan_pendek($ts);
    return $sisi($a) . ($tahun_a !== $tahun_b ? " $tahun_a" : '') . ' – ' . $sisi($b) . $tahun;
}

/** Nominal yang ikut disamarkan saat tombol mata di Beranda ditekan. */
function rahasia(string $teks): string
{
    return '<span class="rahasia">' . e($teks) . '</span><span class="rahasia-tutup"><span aria-hidden="true">Rp •••••••</span><span class="visually-hidden">disembunyikan</span></span>';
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

/** Judul satu hari di daftar riwayat; jumlahnya hanya ditulis bila isinya lebih dari satu. */
function judul_hari(string $tgl, float $total, int $banyak = 2): string
{
    $label = label_hari($tgl);
    if (!in_array($label, ['Hari ini', 'Kemarin'], true)) {
        $label = NAMA_HARI[(int) date('w', strtotime($tgl))] . ', ' . $label;
    }
    return '<h3 class="tx-day"><span>' . e($label) . '</span>'
        . ($banyak > 1 ? '<span>' . ($total >= 0 ? '+' : '−') . ' ' . rupiah(abs($total)) . '</span>' : '') . '</h3>';
}

/**
 * Satu baris transaksi: ikon kategori, keterangan, nominal; menuju halaman edit.
 * data-* dipakai beranda.js (saring riwayat) dan transaksi.js (panel ubah, total pilihan).
 *
 * @param bool $kolom Sertakan kolom kategori & tanggal untuk tabel Transaksi di layar lebar.
 */
function tx_item(array $r, string $kembali, bool $kolom = false): string
{
    $masuk    = $r['tipe'] === 'pemasukan';
    $warna    = $r['kategori_warna'] ?: ($masuk ? 'var(--income)' : 'var(--text-muted)');
    $ikon     = $r['kategori_ikon'] ?: ($masuk ? 'fa-arrow-down' : 'fa-tag');
    $kategori = e($r['kategori_nama'] ?: 'Tanpa kategori');
    $tanggal  = date('Y-m-d', strtotime($r['tanggal']));
    $hari     = e(label_hari($tanggal));

    return '<a class="tx-item" href="edit.php?id=' . (int) $r['id'] . '&amp;kembali=' . e(urlencode($kembali)) . '"'
        . ' data-id="' . (int) $r['id'] . '" data-tipe="' . e($r['tipe']) . '"'
        . ' data-jumlah="' . number_format((float) $r['jumlah'], 0, '', '') . '"'
        . ' data-kategori="' . ((int) $r['kategori_id'] ?: '') . '" data-tanggal="' . $tanggal . '">'
        . '<span class="tx-ic" style="--kat: ' . e($warna) . '"><i class="fas ' . e($ikon) . '" aria-hidden="true"></i></span>'
        . '<span class="tx-main"><span class="tx-title">' . e($r['keterangan']) . '</span>'
        . '<span class="tx-sub"><span class="tx-tgl">' . $hari . ', </span>' . $kategori . '</span></span>'
        . ($kolom ? '<span class="tx-kolom-isi">' . $kategori . '</span><span class="tx-kolom-isi">' . $hari . '</span>' : '')
        . '<span class="tx-amt' . ($masuk ? ' in' : '') . '">' . ($masuk ? '+' : '−') . ' ' . rupiah((float) $r['jumlah']) . '</span>'
        . '</a>';
}
