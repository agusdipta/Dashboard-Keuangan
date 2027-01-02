<?php
/**
 * Isian transaksi, dipakai Catat cepat (Beranda), lembar tombol kamera di HP, dan panel ubah (Transaksi).
 *
 * Butuh   : $transaction_prefix ('' | 's_' | 'u_'), $transaction_categories
 * Opsional: $transaction_scan = true  -> tombol "Struk" di kotak Rp
 *           $transaction_sering = []  -> pintasan "Sering kamu catat"
 */
$transaction_category_id = $transaction_prefix === '' ? 'kategori_id' : $transaction_prefix . 'kategori';
$transaction_scan   = $transaction_scan ?? false;
$transaction_sering = $transaction_sering ?? [];
?>
<fieldset class="transaction-fields" data-transaction-fields data-tipe="pengeluaran">
    <legend data-transaction-title>Input Manual</legend>
    <p class="transaction-review-note" data-transaction-summary hidden role="status" aria-live="polite"></p>
    <?php /* <select>/<input> asli tetap sumber nilai (dipakai scan-struk.js); tombol & chip hanya lapisan JS. */ ?>
    <div class="form-group js-native">
        <label for="<?= $transaction_prefix ?>tipe">Jenis transaksi</label>
        <select id="<?= $transaction_prefix ?>tipe" name="tipe" class="form-control" required>
            <option value="pengeluaran">Pengeluaran</option>
            <option value="pemasukan">Pemasukan</option>
        </select>
    </div>
    <div class="tipe-toggle" data-tipe-toggle role="group" aria-label="Jenis transaksi" hidden>
        <button type="button" data-value="pengeluaran" aria-pressed="true"><span class="label-panjang">Pengeluaran</span><span class="label-pendek">Keluar</span></button>
        <button type="button" data-value="pemasukan" aria-pressed="false"><span class="label-panjang">Pemasukan</span><span class="label-pendek">Masuk</span></button>
    </div>
    <div class="transaction-amount form-group">
        <label for="<?= $transaction_prefix ?>jumlah">Jumlah</label>
        <div class="transaction-amount-input">
            <span aria-hidden="true">Rp</span>
            <input type="text" inputmode="numeric" id="<?= $transaction_prefix ?>jumlah" name="jumlah" class="form-control js-rupiah" placeholder="0" aria-label="Jumlah dalam rupiah" aria-describedby="<?= $transaction_prefix ?>terbilang" autocomplete="off" required>
            <button type="button" class="tambah-nol" data-tambah-nol aria-label="Tambah tiga nol" hidden>000</button>
            <?php if ($transaction_scan): ?>
                <button type="button" class="buka-struk" data-transaction-photo aria-label="Scan struk" hidden><i class="fas fa-camera" aria-hidden="true"></i> Struk</button>
            <?php endif; ?>
        </div>
        <p class="terbilang-teks" id="<?= $transaction_prefix ?>terbilang" data-terbilang-for="<?= $transaction_prefix ?>jumlah"></p>
    </div>
    <?php if ($transaction_sering): ?>
        <div class="sering" data-sering hidden>
            <p class="sering-judul" id="<?= $transaction_prefix ?>sering-label">Sering kamu catat</p>
            <div class="sering-baris" role="group" aria-labelledby="<?= $transaction_prefix ?>sering-label">
                <?php foreach ($transaction_sering as $s): $s_jumlah = number_format((float) $s['jumlah'], 0, ',', '.'); ?>
                    <button type="button" data-tipe="<?= e($s['tipe']) ?>" data-jumlah="<?= $s_jumlah ?>" data-keterangan="<?= e($s['keterangan']) ?>" data-kategori="<?= (int) $s['kategori_id'] ?: '' ?>" style="--kat: <?= e($s['warna'] ?: 'var(--text-muted)') ?>">
                        <i class="fas <?= e($s['ikon'] ?: 'fa-tag') ?>" aria-hidden="true"></i> <b><?= e($s['keterangan']) ?></b> <span><?= $s_jumlah ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php /* Di Beranda HP bagian ini baru muncul setelah jumlah diisi, supaya riwayat tetap terlihat. */ ?>
    <div class="isian-lanjut">
        <div class="form-group">
            <label for="<?= $transaction_prefix ?>keterangan">Keterangan</label>
            <input type="text" id="<?= $transaction_prefix ?>keterangan" name="keterangan" class="form-control" placeholder="Contoh: makan siang" maxlength="255" required>
        </div>
        <div class="form-group">
            <label for="<?= $transaction_category_id ?>" id="<?= $transaction_prefix ?>kategori-label">Kategori <span class="transaction-optional">opsional</span></label>
            <select id="<?= $transaction_category_id ?>" name="kategori_id" class="form-control js-native">
                <option value="">Tanpa kategori</option>
                <?php foreach ($transaction_categories as $k): ?>
                    <option value="<?= (int) $k['id'] ?>" data-tipe="<?= e($k['tipe']) ?>"><?= e($k['nama']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="chip-group" data-kategori-chips role="group" aria-labelledby="<?= $transaction_prefix ?>kategori-label" hidden>
                <?php foreach ($transaction_categories as $k): ?>
                    <button type="button" class="chip" data-value="<?= (int) $k['id'] ?>" data-tipe="<?= e($k['tipe']) ?>" aria-pressed="false" style="--kat: <?= e(($k['warna'] ?? '') ?: '#6c757d') ?>">
                        <span class="chip-ic"><i class="fas <?= e(($k['ikon'] ?? '') ?: 'fa-tag') ?>" aria-hidden="true"></i></span> <span class="chip-nama"><?= e($k['nama']) ?></span>
                    </button>
                <?php endforeach; ?>
                <span class="chip-empty" data-kategori-empty hidden>Belum ada kategori untuk jenis ini. Atur di Pengaturan.</span>
            </div>
        </div>
        <?php /* Tanggal sebaris dengan Simpan: input date asli dilapis tombol "Hari ini" setelah JS aktif. */ ?>
        <div class="simpan-row">
            <label class="tgl-pilih" for="<?= $transaction_prefix ?>tanggal">
                <span class="tgl-pilih-label">Tanggal</span>
                <span class="tgl-pilih-teks" data-tanggal-teks hidden><i class="fas fa-calendar-day" aria-hidden="true"></i> <span>Hari ini</span></span>
                <input type="date" id="<?= $transaction_prefix ?>tanggal" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </label>
            <button type="submit" class="btn transaction-save">Simpan</button>
        </div>
    </div>
</fieldset>
<?php unset($transaction_scan, $transaction_sering); ?>
