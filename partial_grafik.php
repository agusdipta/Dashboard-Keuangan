<?php
/**
 * Grafik garis pengeluaran kumulatif sebuah periode, dibanding periode sebelumnya.
 * Digambar di server supaya tetap tampil tanpa JS; grafik.js menambah penunjuk per tanggal.
 *
 * Butuh: $grafik = [
 *   'ini'   => [1 => total s.d. hari ke-1, ...],  'nama_ini'  => 'Desember',
 *   'lalu'  => [1 => ..., 30 => ...],             'nama_lalu' => 'November',
 *   'panjang' => jumlah hari di sumbu X (minimal 2),
 *   'mulai'   => 'Y-m-d' tanggal hari ke-1,
 *   'hari'    => jumlah hari di periode ini (bisa lebih pendek dari 'panjang'),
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
    $sebelum = $data[1];
    foreach (array_slice($data, 1, null, true) as $hari => $n) {
        if ($n !== $sebelum) { // hanya tanggal yang ada belanjanya yang menambah anak tangga
            $d .= 'H' . $g_x($hari) . 'V' . $g_y($n);
            $sebelum = $n;
        }
    }
    return $d . 'H' . $g_x(array_key_last($data));
};

// Sumbu X: tanggal untuk satu bulan, lima tanggal untuk rentang pendek, nama bulan untuk rentang panjang
$g_n = $grafik['panjang'];
$g_awal = strtotime($grafik['mulai']);
$g_sumbu = [];
if ($g_n <= 31 && date('j', $g_awal) === '1') {
    foreach ([1, 5, 10, 15, 20, 25, $g_n] as $g_h) {
        $g_sumbu[$g_h] = (string) $g_h;
    }
} elseif ($g_n <= 62) {
    for ($g_i = 0; $g_i <= 4; $g_i++) {
        $g_h = 1 + (int) round($g_i * ($g_n - 1) / 4);
        $g_ts = strtotime('+' . ($g_h - 1) . ' days', $g_awal);
        $g_sumbu[$g_h] = date('j', $g_ts) . ' ' . bulan_pendek($g_ts);
    }
} else {
    $g_akhir_ts = strtotime('+' . ($g_n - 1) . ' days', $g_awal);
    $g_bulan = [];
    for ($g_ts = strtotime(date('Y-m-01', $g_awal)); $g_ts <= $g_akhir_ts; $g_ts = strtotime('+1 month', $g_ts)) {
        if ($g_ts >= $g_awal) {
            $g_bulan[1 + (int) round(($g_ts - $g_awal) / 86400)] = bulan_pendek($g_ts);
        }
    }
    $g_tiap = (int) ceil(count($g_bulan) / 6);
    $g_sumbu = array_filter($g_bulan, fn($i) => array_search($i, array_keys($g_bulan), true) % $g_tiap === 0, ARRAY_FILTER_USE_KEY);
}
$g_akhir = array_key_last($grafik['ini']);
$g_ada_lalu = end($grafik['lalu']) > 0;
?>
<div class="grafik" data-grafik="<?= e(json_encode(['ini' => array_values($grafik['ini']), 'lalu' => $g_ada_lalu ? array_values($grafik['lalu']) : [], 'panjang' => $g_n, 'atas' => $g_atas, 'mulai' => $grafik['mulai'], 'hari' => $grafik['hari'], 'namaLalu' => $grafik['nama_lalu']])) ?>">
    <div class="grafik-bidang">
        <?php for ($g_n = $g_langkah; $g_n <= $g_atas; $g_n += $g_langkah): ?>
            <span class="grafik-garis" style="top: <?= $g_y($g_n) ?>%"><span><?= $g_teks($g_n) ?></span></span>
        <?php endfor; ?>
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Pengeluaran kumulatif <?= e($grafik['nama_ini']) ?>, total <?= e(rupiah(end($grafik['ini']))) ?><?= $g_ada_lalu ? '. ' . e($grafik['nama_lalu']) . ' total ' . e(rupiah(end($grafik['lalu']))) : '' ?>">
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
        <?php foreach ($g_sumbu as $g_h => $g_label): ?><span<?= $g_h === 1 ? ' class="awal"' : ($g_h === $grafik['panjang'] ? ' class="akhir"' : '') ?> style="left: <?= $g_x($g_h) ?>%"><?= $g_label ?></span><?php endforeach; ?>
    </div>
</div>
