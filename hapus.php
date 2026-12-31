<?php
require __DIR__ . '/auth.php';
csrf_check();

$kembali = url_kembali($_POST['kembali'] ?? '');

// "Urungkan": pulihkan transaksi dari penghapusan terakhir di sesi ini
if (($_POST['aksi'] ?? '') === 'urungkan') {
    $urung = $_SESSION['urung'] ?? null;
    unset($_SESSION['urung']);
    $pulih = 0;
    if (is_array($urung) && $urung['user_id'] === $UID) {
        // Kategori bisa saja sudah dihapus sejak itu: subquery mengembalikan NULL bila tidak ada lagi
        $stmt = $koneksi->prepare(
            "INSERT INTO transaksi (id, tanggal, keterangan, jumlah, tipe, kategori_id, user_id)
             VALUES (?, ?, ?, ?, ?, (SELECT id FROM kategori WHERE id = ? AND user_id = ?), ?)
             ON CONFLICT (id) DO NOTHING"
        );
        foreach ($urung['baris'] as $r) {
            $stmt->bindValue(1, (int) $r['id'], PDO::PARAM_INT);
            $stmt->bindValue(2, $r['tanggal'], PDO::PARAM_STR);
            $stmt->bindValue(3, $r['keterangan'], PDO::PARAM_STR);
            $stmt->bindValue(4, $r['jumlah'], PDO::PARAM_STR);
            $stmt->bindValue(5, $r['tipe'], PDO::PARAM_STR);
            $stmt->bindValue(6, $r['kategori_id'], $r['kategori_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(7, $UID, PDO::PARAM_INT);
            $stmt->bindValue(8, $UID, PDO::PARAM_INT);
            $stmt->execute();
            $pulih += $stmt->rowCount();
            $stmt->closeCursor();
        }
    }
    if ($pulih > 0) {
        set_flash("$pulih transaksi dikembalikan.");
    } else {
        set_flash('Tidak ada yang bisa dikembalikan.', 'warning');
    }
    header('Location: ' . $kembali);
    exit;
}

// Kumpulkan ID: bisa satu (id) atau banyak (ids[])
$ids = [];
if (isset($_POST['ids']) && is_array($_POST['ids'])) {
    foreach ($_POST['ids'] as $v) {
        $v = (int) $v;
        if ($v > 0) {
            $ids[] = $v;
        }
    }
}
if (isset($_POST['id']) && (int) $_POST['id'] > 0) {
    $ids[] = (int) $_POST['id'];
}
$ids = array_values(array_unique($ids));

$dihapus = [];
if ($ids) {
    $placeholder = implode(',', array_fill(0, count($ids), '?'));
    $param = $ids;
    $param[] = $UID;
    $stmt = $koneksi->prepare(
        "DELETE FROM transaksi WHERE id IN ($placeholder) AND user_id = ?
         RETURNING id, tanggal, keterangan, jumlah, tipe, kategori_id"
    );
    $stmt->execute($param);
    $dihapus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
}

if ($dihapus) {
    $_SESSION['urung'] = ['user_id' => $UID, 'baris' => $dihapus];
    $banyak = count($dihapus);
    set_flash(($banyak === 1 ? $dihapus[0]['keterangan'] : "$banyak transaksi") . ' dihapus.', 'urung');
} else {
    set_flash('Tidak ada transaksi yang dihapus.', 'warning');
}

header('Location: ' . $kembali);
exit;
