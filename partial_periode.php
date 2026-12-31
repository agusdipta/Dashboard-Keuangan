<?php
/**
 * Pemilih periode di kepala Transaksi dan Laporan: panah bulan, pilihan cepat, dan tanggal sendiri.
 * Semuanya tautan & form biasa; data-tukar membuat transaksi.js / laporan.js menukar isi tanpa memuat ulang.
 *
 * Butuh: $tanggal_mulai, $tanggal_akhir
 *        $url = fn(array $ganti): string   URL halaman ini dengan sebagian filter diganti
 *        $periode_bawa = ['q' => '...']    filter lain yang ikut terkirim dari form tanggal
 */
$p_awal = strtotime($tanggal_mulai);
$p_sebulan = bulan_penuh($tanggal_mulai, $tanggal_akhir) === 1;
$p_bulan = fn(int $ts): array => ['tanggal_mulai' => date('Y-m-01', $ts), 'tanggal_akhir' => date('Y-m-t', $ts)];
$p_lalu = strtotime('first day of -1 month');
$p_tiga = ['tanggal_mulai' => date('Y-m-01', strtotime('first day of -2 month')), 'tanggal_akhir' => date('Y-m-t')];
$p_tahun = ['tanggal_mulai' => date('Y-01-01'), 'tanggal_akhir' => date('Y-12-31')];
$p_pilihan = ['Bulan ini' => $p_bulan(time()), 'Bulan lalu' => $p_bulan($p_lalu), '3 bulan terakhir' => $p_tiga, 'Tahun ini' => $p_tahun];
?>
<div class="periode-bar">
    <?php if ($p_sebulan): ?>
        <a class="tombol-ikon" href="<?= e($url($p_bulan(strtotime('first day of -1 month', $p_awal)))) ?>" aria-label="Bulan sebelumnya" data-tukar><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
    <?php endif; ?>
    <details class="periode-pilih">
        <summary><span><?= e(nama_periode($tanggal_mulai, $tanggal_akhir, true)) ?></span> <i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
        <div class="periode-isi">
            <h2 class="judul-bagian">Pilih periode</h2>
            <ul>
                <?php foreach ($p_pilihan as $p_nama => $p): $p_ini = $p === ['tanggal_mulai' => $tanggal_mulai, 'tanggal_akhir' => $tanggal_akhir]; ?>
                    <li><a href="<?= e($url($p)) ?>" data-tukar<?= $p_ini ? ' aria-current="true"' : '' ?>><span><?= $p_nama ?></span><small><?= e(nama_periode($p['tanggal_mulai'], $p['tanggal_akhir'], true)) ?></small><i class="fas fa-check" aria-hidden="true"></i></a></li>
                <?php endforeach; ?>
            </ul>
            <form method="get" class="periode-form">
                <?php foreach ($periode_bawa as $p_nama => $p_nilai): if ($p_nilai !== ''): ?><input type="hidden" name="<?= $p_nama ?>" value="<?= e($p_nilai) ?>"><?php endif; endforeach; ?>
                <label for="tm">Dari <input type="date" class="form-control" id="tm" name="tanggal_mulai" value="<?= e($tanggal_mulai) ?>" required></label>
                <label for="ta">Sampai <input type="date" class="form-control" id="ta" name="tanggal_akhir" value="<?= e($tanggal_akhir) ?>" required></label>
                <button type="submit" class="btn btn-primary">Terapkan</button>
            </form>
        </div>
    </details>
    <?php if ($p_sebulan && $tanggal_akhir < date('Y-m-t')): ?>
        <a class="tombol-ikon" href="<?= e($url($p_bulan(strtotime('first day of +1 month', $p_awal)))) ?>" aria-label="Bulan berikutnya" data-tukar><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
    <?php elseif ($p_sebulan): ?>
        <span class="tombol-ikon mati" aria-hidden="true"><i class="fas fa-chevron-right"></i></span>
    <?php endif; ?>
</div>
<form id="pdfForm" action="generate_pdf_html.php" method="post" target="_blank" hidden>
    <?= csrf_field() ?>
    <input type="hidden" name="tanggal_mulai" value="<?= e($tanggal_mulai) ?>">
    <input type="hidden" name="tanggal_akhir" value="<?= e($tanggal_akhir) ?>">
</form>
