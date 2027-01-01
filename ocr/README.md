# Model pembaca struk

Dipakai oleh `scan-worker.js` untuk membaca struk langsung di HP. Kedua model berasal dari
[PaddleOCR](https://github.com/PaddlePaddle/PaddleOCR) PP-OCRv6 tiny, berlisensi Apache 2.0 (lihat `LICENSE`).

| Berkas | Tugas | Ukuran | SHA-256 |
|---|---|---|---|
| `PP-OCRv6_tiny_det.onnx` | Mencari letak tulisan | 934.394 byte | `a1fbf640649dadfc696f8df3b9ee95bb6cb242078f973932ddb28ba8c81f685e` |
| `PP-OCRv6_tiny_rec_ascii.onnx` | Membaca tulisan | 1.135.934 byte | `1c0059808498b711d86fa21dcdec60e224140d33d5b9954df5aafe1a1f9ec637` |

Mesin yang menjalankannya, ONNX Runtime Web 1.24.3 (lisensi MIT), diunduh peramban dari jsDelivr.

## Yang diubah dari aslinya

- Pembaca tulisan hanya menyimpan huruf, angka, dan tanda baca ASCII. Aslinya mengenal 6.904 huruf, kebanyakan Tionghoa.
- Bobot kedua model disimpan dengan presisi setengah (float16), sehingga unduhannya separuh.

## Membuat ulang atau mengganti model

1. Unduh arsip resminya dari `https://paddle-model-ecology.bj.bcebos.com/paddlex/official_inference_model/paddle3.0.0/`:
   - `PP-OCRv6_tiny_det_onnx_infer.tar`, SHA-256 `ff6ab415b0a6e0c488550f2fb5d5046f1719848df220b2dc21b56402a65bc05d`
   - `PP-OCRv6_tiny_rec_onnx_infer.tar`, SHA-256 `1e13b22717b1edd89d4cde4fda272b6c17d5b505c97c2baea99da1a3a2d54b29`
2. Jalankan `prepare-models.py`; perintah lengkapnya ada di awal berkas itu. Arsip yang sama menghasilkan berkas yang sama persis.
3. Bila isinya berubah, **ganti juga nama berkasnya**, karena peramban menyimpan model selamanya. Sesuaikan nama dan
   ukurannya pada `FILES` di `scan-worker.js`, `$models` di `api/index.php`, dan tabel di atas.
4. Jalankan `node --test tests/scan-worker.test.js` dan `node tests/scan-struk.browser.cjs --ocr`.
