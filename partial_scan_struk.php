<?php
/* Panel foto struk. Di HP: lembar bawah yang dibuka tombol kamera di tengah bilah bawah, dan totalnya
   diperiksa di sini dulu sebelum masuk ke kotak Rp. Di layar lebar: panel sebaris yang menggantikan isian. */
?>
<div class="scan-struk" data-scan-struk hidden>
    <div class="scan-struk-heading">
        <span><i class="fas fa-receipt" aria-hidden="true"></i> <span data-scan-judul>Catat dari struk</span></span>
        <button type="button" class="sheet-close" data-scan-tutup aria-label="Tutup"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <p class="scan-struk-intro">Ambil foto, periksa total, lalu simpan.</p>
    <div class="scan-struk-actions">
        <div class="scan-struk-entry-actions">
            <button type="button" class="btn btn-primary scan-struk-entry-button" data-scan-camera>
                <i class="fas fa-camera" aria-hidden="true"></i> Foto Struk
            </button>
            <button type="button" class="btn btn-lembut scan-struk-entry-button" data-transaction-manual hidden>
                <i class="fas fa-pen" aria-hidden="true"></i> Ketik manual
            </button>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm" data-scan-upload>
            <i class="fas fa-image" aria-hidden="true"></i> Pilih Gambar
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-scan-cancel hidden>Batal Scan</button>
    </div>
    <input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" data-scan-camera-input hidden>
    <input type="file" accept="image/jpeg,image/png,image/webp" data-scan-upload-input hidden>
    <details class="scan-struk-help">
        <summary>Tips foto struk</summary>
        <small>Sertakan tulisan total dan angkanya. JPG, PNG, atau WebP, maksimal 10 MB. Foto dibaca di perangkat ini dan tidak diunggah. Scan pertama mengunduh mesin baca sekitar 4 MB.</small>
    </details>
    <div class="scan-struk-foto">
        <div class="scan-struk-kertas">
            <img class="scan-struk-preview" data-scan-preview alt="Pratinjau struk yang dipilih" hidden>
            <span class="scan-struk-stabilo" data-scan-stabilo hidden></span>
        </div>
    </div>
    <p class="scan-struk-status" data-scan-status role="status" aria-live="polite" aria-atomic="true"></p>
    <progress data-scan-progress max="100" aria-label="Progres membaca struk" hidden></progress>
    <div class="scan-struk-hasil" data-scan-hasil hidden>
        <p class="scan-struk-saran" data-scan-saran></p>
        <p class="scan-struk-total">Rp&nbsp;<span data-scan-total></span></p>
        <p class="scan-struk-privasi">Foto dibaca di HP kamu dan tidak diunggah.</p>
        <div class="scan-struk-putuskan">
            <button type="button" class="btn btn-lembut" data-scan-manual>Ketik manual</button>
            <button type="button" class="btn btn-primary" data-scan-pakai>Pakai total ini</button>
        </div>
    </div>
    <label class="scan-struk-choice" data-scan-choice hidden>
        Pilih total yang sesuai dengan struk
        <select class="form-control" data-scan-candidates></select>
    </label>
    <div class="scan-struk-checks" data-scan-checks hidden>
        <strong>Pemeriksaan jumlah</strong>
        <ul data-scan-check-list></ul>
    </div>
    <details data-scan-details hidden>
        <summary>Lihat teks hasil scan</summary>
        <pre data-scan-text></pre>
    </details>
    <noscript>Aktifkan JavaScript untuk scan struk. Transaksi tetap bisa diisi manual.</noscript>
</div>
