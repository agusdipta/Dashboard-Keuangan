<?php
require __DIR__ . '/auth.php';

$kembali = $_REQUEST['kembali'] ?? 'index.php';
if (!in_array($kembali, ['index.php', 'laporan.php', 'transaksi.php'], true)) {
    $kembali = 'index.php';
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $id          = (int) ($_POST['id'] ?? 0);
    $tanggal     = $_POST['tanggal'] ?? '';
    $keterangan  = trim($_POST['keterangan'] ?? '');
    $jumlah_raw  = preg_replace('/\D/', '', (string) ($_POST['jumlah'] ?? '')); // buang pemisah ribuan
    $tipe        = $_POST['tipe'] ?? '';
    $kategori_id = $_POST['kategori_id'] ?? '';

    if ($id <= 0) {
        $errors[] = 'ID transaksi tidak valid.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $errors[] = 'Tanggal tidak valid.';
    }
    if ($keterangan === '') {
        $errors[] = 'Keterangan wajib diisi.';
    }
    if ($jumlah_raw === '' || (int) $jumlah_raw <= 0) {
        $errors[] = 'Jumlah harus berupa angka lebih dari 0.';
    }
    if (!in_array($tipe, ['pemasukan', 'pengeluaran'], true)) {
        $errors[] = 'Tipe transaksi tidak valid.';
    }

    $kategori_id = ($kategori_id !== '') ? (int) $kategori_id : null;
    if ($kategori_id !== null) {
        $stmt = $koneksi->prepare("SELECT tipe FROM kategori WHERE id = ? AND user_id = ?");
        $stmt->bindValue(1, $kategori_id, $kategori_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(2, $UID, PDO::PARAM_INT);
        $stmt->execute();
        $kat = $stmt->fetch();
        $stmt->closeCursor();
        if (!$kat) {
            $kategori_id = null;
        } elseif ($kat['tipe'] !== $tipe) {
            $errors[] = 'Kategori tidak sesuai dengan tipe transaksi.';
        }
    }

    // Pastikan transaksi memang milik user ini
    if (!$errors && $id > 0) {
        $cek = $koneksi->prepare("SELECT id FROM transaksi WHERE id = ? AND user_id = ?");
        $cek->bindValue(1, $id, PDO::PARAM_INT);
        $cek->bindValue(2, $UID, PDO::PARAM_INT);
        $cek->execute();
        if (!$cek->fetch()) {
            $cek->closeCursor();
            http_response_code(404);
            die('Transaksi tidak ditemukan. <a href="index.php">&larr; Kembali</a>');
        }
        $cek->closeCursor();
    }

    if (!$errors) {
        $jumlah = (int) $jumlah_raw;
        $stmt = $koneksi->prepare(
            "UPDATE transaksi SET tanggal = ?, keterangan = ?, jumlah = ?, tipe = ?, kategori_id = ? WHERE id = ? AND user_id = ?"
        );
        $stmt->bindValue(1, $tanggal, PDO::PARAM_STR);
        $stmt->bindValue(2, $keterangan, PDO::PARAM_STR);
        $stmt->bindValue(3, $jumlah, PDO::PARAM_INT);
        $stmt->bindValue(4, $tipe, PDO::PARAM_STR);
        $stmt->bindValue(5, $kategori_id, $kategori_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(6, $id, PDO::PARAM_INT);
        $stmt->bindValue(7, $UID, PDO::PARAM_INT);
        $stmt->execute();
        $stmt->closeCursor();

        set_flash('Transaksi berhasil diperbarui.');
        header('Location: ' . $kembali);
        exit;
    }

    // Ada error: pertahankan nilai yang sudah diisi user
    $data = [
        'id'          => $id,
        'tanggal'     => $tanggal,
        'keterangan'  => $keterangan,
        'jumlah'      => $jumlah_raw,
        'tipe'        => $tipe,
        'kategori_id' => $kategori_id,
    ];
} else {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $koneksi->prepare("SELECT * FROM transaksi WHERE id = ? AND user_id = ?");
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->bindValue(2, $UID, PDO::PARAM_INT);
    $stmt->execute();
    $data = $stmt->fetch();
    $stmt->closeCursor();

    if (!$data) {
        http_response_code(404);
        die('Transaksi tidak ditemukan. <a href="index.php">&larr; Kembali</a>');
    }
}

$daftar_kategori = ambil_kategori($koneksi, $UID);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Ubah transaksi — FinTrack</title>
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
                <li><a href="laporan.php"><i class="fas fa-chart-line"></i> <span>Laporan</span></a></li>
                <li><a href="pengaturan.php"><i class="fas fa-cog"></i> <span>Pengaturan</span></a></li>
            </ul>
        </nav>

        <main class="content">
            <header class="content-header">
                <?= topbar_user($USER) ?>
                <h1>Ubah transaksi</h1>
            </header>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <?= implode('<br>', array_map('e', $errors)) ?>
                </div>
            <?php endif; ?>

            <div class="card edit-card">
                <div class="card-body">
                    <form action="edit.php" method="post" class="transaction-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $data['id'] ?>">
                        <input type="hidden" name="kembali" value="<?= e($kembali) ?>">

                        <div class="form-group">
                            <label for="jumlah">Jumlah</label>
                            <div class="rp-box">
                                <span aria-hidden="true">Rp</span>
                                <input type="text" inputmode="numeric" id="jumlah" name="jumlah" class="js-rupiah"
                                       value="<?= (int) $data['jumlah'] ?>" aria-describedby="terbilang" autocomplete="off" required>
                            </div>
                            <p class="terbilang"><span class="terbilang-label">Terbilang</span><span class="terbilang-teks" id="terbilang" data-terbilang-for="jumlah"></span></p>
                        </div>
                        <div class="form-group">
                            <label for="tipe">Jenis transaksi</label>
                            <select id="tipe" name="tipe" class="form-select" required>
                                <option value="pengeluaran" <?= $data['tipe'] === 'pengeluaran' ? 'selected' : '' ?>>Pengeluaran</option>
                                <option value="pemasukan" <?= $data['tipe'] === 'pemasukan' ? 'selected' : '' ?>>Pemasukan</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="keterangan">Keterangan</label>
                            <input type="text" id="keterangan" name="keterangan" class="form-control"
                                   value="<?= e($data['keterangan']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="kategori_id">Kategori</label>
                            <select id="kategori_id" name="kategori_id" class="form-select">
                                <option value="">— Tanpa kategori —</option>
                                <?php foreach ($daftar_kategori as $k): ?>
                                    <option value="<?= (int) $k['id'] ?>" data-tipe="<?= e($k['tipe']) ?>"
                                        <?= (int) ($data['kategori_id'] ?? 0) === (int) $k['id'] ? 'selected' : '' ?>>
                                        <?= e($k['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tanggal">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal" class="form-control"
                                   value="<?= e($data['tanggal']) ?>" required>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-simpan">Simpan perubahan</button>
                            <a href="<?= e($kembali) ?>" class="btn btn-outline-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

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
            const terpilihAwal = kategori.value;
            function sync() {
                const t = tipe.value;
                const sebelumnya = kategori.value;
                kategori.innerHTML = '<option value="">— Tanpa kategori —</option>';
                semua.filter(o => o.tipe === t).forEach(o => {
                    const opt = document.createElement('option');
                    opt.value = o.value;
                    opt.textContent = o.text;
                    if (o.value === sebelumnya || o.value === terpilihAwal) opt.selected = true;
                    kategori.appendChild(opt);
                });
            }
            tipe.addEventListener('change', sync);
            sync();
        })();
    </script>
    <?php require __DIR__ . '/partial_mobilenav.php'; ?>
</body>
</html>
