<?php
/**
 * Grafik garis pengeluaran kumulatif: bulan ini dibanding bulan lalu.
 * Digambar di server supaya tetap tampil tanpa JS; beranda.js menambah penunjuk per tanggal.
 *
 * Butuh: $grafik = [
 *   'ini'   => [1 => total s.d. tanggal 1, ...],  'nama_ini'  => 'Desember',
 *   'lalu'  => [1 => ..., 30 => ...],             'nama_lalu' => 'November',
 *   'panjang' => jumlah hari di sumbu X,
 * ]
 */
$g_maks = max(end($grafik['ini']), end($grafik['lalu']));

// Garis bantu di angka bulat (1, 2, 2,5, atau 5 x 10^n), paling banyak empat
$g_pangkat = 10 ** floor(log10($g_maks));
foreach ([0.25, 0.5, 1, 2, 2.5] as $g_kali) {
    $g_langkah = $g_kali * $g_pangkat;
    if ($g_maks / $g_langkah <= 4) {
        break;
    }
}
$g_atas = $g_maks * 1.08;
$g_teks = function (float $n): string {
    [$bagi, $satuan] = $n >= 1e9 ? [1e9, 'M'] : ($n >= 1e6 ? [1e6, 'jt'] : ($n >= 1e3 ? [1e3, 'rb'] : [1, '']));
    return rtrim(rtrim(number_format($n / $bagi, 2, ',', '.'), '0'), ',') . ($satuan ? "\u{00A0}$satuan" : '');
};
$g_x = fn(int $hari): string => number_format(($hari - 1) / ($grafik['panjang'] - 1) * 100, 2, '.', '');
$g_y = fn(float $n): string => number_format(100 - $n / $g_atas * 100, 2, '.', '');
$g_jalur = function (array $data) use ($g_x, $g_y): string {
    $d = 'M0 ' . $g_y($data[1]);
    foreach (array_slice($data, 1, null, true) as $hari => $n) {
        $d .= 'H' . $g_x($hari) . 'V' . $g_y($n);
    }
    return $d;
};
$g_akhir = array_key_last($grafik['ini']);
$g_ada_lalu = end($grafik['lalu']) > 0;
?>
<div class="grafik" data-grafik="<?= e(json_encode(['ini' => array_values($grafik['ini']), 'lalu' => $g_ada_lalu ? array_values($grafik['lalu']) : [], 'panjang' => $grafik['panjang'], 'atas' => $g_atas, 'namaIni' => $grafik['nama_ini'], 'namaLalu' => $grafik['nama_lalu']])) ?>">
    <div class="grafik-bidang">
        <?php for ($g_n = $g_langkah; $g_n <= $g_atas; $g_n += $g_langkah): ?>
            <span class="grafik-garis" style="top: <?= $g_y($g_n) ?>%"><span><?= $g_teks($g_n) ?></span></span>
        <?php endfor; ?>
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Pengeluaran kumulatif <?= e($grafik['nama_ini']) ?>, sekarang <?= e(rupiah(end($grafik['ini']))) ?><?= $g_ada_lalu ? '. ' . e($grafik['nama_lalu']) . ' total ' . e(rupiah(end($grafik['lalu']))) : '' ?>">
            <path class="grafik-luas" d="<?= $g_jalur($grafik['ini']) ?>V100H0Z"/>
            <?php if ($g_ada_lalu): ?><path class="grafik-lalu" d="<?= $g_jalur($grafik['lalu']) ?>"/><?php endif; ?>
            <path class="grafik-ini" d="<?= $g_jalur($grafik['ini']) ?>"/>
        </svg>
        <span class="grafik-tegak" data-grafik-tegak hidden></span>
        <span class="grafik-titik lalu" data-grafik-lalu hidden></span>
        <span class="grafik-titik" data-grafik-ini style="left: <?= $g_x($g_akhir) ?>%; top: <?= $g_y($grafik['ini'][$g_akhir]) ?>%"></span>
        <input type="range" min="1" max="<?= $grafik['panjang'] ?>" value="<?= $g_akhir ?>" aria-label="Pilih tanggal di grafik" data-grafik-pilih hidden>
        <div class="grafik-tip" data-grafik-tip hidden></div>
    </div>
    <div class="grafik-sumbu" aria-hidden="true">
        <?php foreach ([1, 5, 10, 15, 20, 25, $grafik['panjang']] as $g_h): ?><span style="left: <?= $g_x($g_h) ?>%"><?= $g_h ?></span><?php endforeach; ?>
    </div>
</div>
