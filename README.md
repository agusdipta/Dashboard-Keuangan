# FinTrack — Aplikasi Pengelolaan Keuangan Pribadi

Aplikasi web untuk mencatat pemasukan & pengeluaran harian, memantau saldo,
melihat laporan per kategori, dan mencetak laporan keuangan ke PDF.
Dibangun dengan **PHP + PostgreSQL (Neon)** tanpa framework maupun proses build —
cukup taruh di web server dan jalankan.

Mendukung **banyak pengguna** (multi-user): tiap akun punya transaksi, kategori,
dan saldo sendiri yang terpisah.

---

## ✨ Fitur

**Autentikasi & multi-user**
- Masuk / Buat Akun / Keluar dengan sesi, kata sandi di-*hash* (`password_hash`).
- Akun **pertama** yang mendaftar otomatis menjadi **admin & aktif**.
  Akun berikutnya berstatus **menunggu persetujuan** admin sebelum bisa dipakai.
- "Ingat saya" (tetap masuk ±30 hari lewat *cookie* token yang di-*hash*).
- Batas percobaan: 5× kata sandi salah → akun dikunci 15 menit.
- Tombol lihat/sembunyikan kata sandi + indikator kekuatan saat mendaftar.
- Isolasi data penuh per pengguna (`user_id` pada transaksi, kategori, saldo).
- Panel **Kelola User** untuk admin (setujui / nonaktifkan / aktifkan akun).

**Dashboard**
- **Saldo** (bisa disembunyikan) dan porsi pengeluaran terhadap pemasukan bulan ini.
- **Catat cepat** langsung di Beranda, dengan pintasan **Sering kamu catat**.
- Di layar lebar: grafik pengeluaran bulan ini vs bulan lalu, daftar kategori yang
  menyaring riwayat, pencarian, dan area **Tarik foto struk ke sini**.
- Transaksi terbaru + tautan **"Lihat semua"** ke halaman Transaksi.

**Transaksi** (`transaksi.php`)
- Pindah bulan, atau pilih periode (Bulan ini / Bulan lalu / 3 bulan terakhir / Tahun ini / tanggal sendiri).
- **Cari** keterangan atau kategori, saring Keluar / Masuk / Tanpa kategori, dan **urutkan** kolom (layar lebar).
- Ketuk baris untuk mengubahnya di panel samping (layar lebar) atau lembar bawah (HP).
- **Pilih banyak → Hapus**, lalu **Urungkan** bila keliru. **Pagination** 25/halaman.

**Tambah / Edit transaksi**
- Pilihan kategori otomatis tersaring sesuai tipe (pemasukan/pengeluaran).
- Kolom **Jumlah** otomatis menambah pemisah ribuan saat diketik (`600000` → `600.000`).
- Di HP, mengetik lewat **Catat cepat** di Beranda. Di halaman lain lewat **Ketik manual** di lembar
  tombol kamera. Tombol **000** mempercepat pengisian ribuan.
- Setelah disimpan, baris barunya menyala sebentar dan saldo berjalan ke angka baru.

**Scan struk**

- Tombol **kamera** di tengah bilah bawah HP langsung membuka kamera. Bila dibatalkan, lembarnya menawarkan
  foto baru, gambar dari galeri, atau **Ketik manual**. Form menonjolkan jumlah, diikuti keterangan, jenis
  transaksi, tanggal, dan kategori opsional. Draf tetap ada saat berganti mode.
- Foto JPG, PNG, atau WebP hingga 10 MB dibaca **di perangkat** dengan PaddleOCR (PP-OCRv6 tiny).
  Foto tidak dikirim atau disimpan ke server.
- Scan pertama mengunduh mesin baca sekitar 4 MB: dua model dari folder `ocr/` dan ONNX Runtime Web
  dari jsDelivr. Setelah itu berkasnya diambil dari simpanan peramban. Perlu peramban yang
  mendukung WebAssembly SIMD (iPhone: iOS 16.4 ke atas).
- Foto yang miring, rebah, atau terbalik diluruskan sendiri.
- Di HP, baris total ditandai pada foto dan baru mengisi draf setelah **Pakai total ini** ditekan.
  Di layar lebar total langsung mengisi draf pengeluaran. Hasil yang ragu diberi label **Saran total** beserta
  alasannya, misalnya "CASH Rp 300.000 - Change Rp 51.675 = Rp 248.325", dan nominal lain bisa dipilih.
- Total yang salah baca satu angka hanya dibetulkan bila struk itu sendiri membuktikannya, misalnya
  lewat tunai dikurangi kembalian atau subtotal ditambah pajak dan biaya.
- Label seperti GRAND TOTAL, TOTAL BAYAR, dan AMOUNT DUE diatur dalam `LABELS` di `receipt-parser.js`.
- Scan berhenti sendiri bila tidak ada kemajuan selama satu menit, dan bisa dibatalkan kapan saja.
  Semua isian bisa diubah; transaksi hanya tersimpan setelah **Simpan** ditekan.
- Saldo di Beranda = saldo awal + semua pemasukan - semua pengeluaran sampai hari ini.

**Laporan**
- Panah bulan dan pemilih periode (bulan ini, bulan lalu, 3 bulan, setahun, atau tanggal sendiri).
- Grafik total pengeluaran berjalan dibanding periode sebelumnya. Sorot atau geser untuk
  melihat angka sampai tanggal tertentu. Periode yang masih berjalan dibandingkan sampai
  tanggal yang sama saja.
- **Uangnya ke mana**: pengeluaran per kategori. Di layar lebar ada kolom periode sebelumnya
  dan selisihnya. Klik kategori atau tanggal untuk melihat transaksinya.
- **Kuitansi**: saldo awal, masuk, keluar, dan saldo akhir beserta terbilangnya.

**Ekspor PDF / Cetak** (`generate_pdf_html.php`)
- Memakai **"Simpan sebagai PDF" bawaan browser** (teks tajam, bisa dicari, ukuran kecil,
  nomor halaman otomatis, header tabel berulang tiap halaman).
- Opsi: **Orientasi** (Lanskap/Potret), **Isi** (Lengkap/Ringkas), **Kolom tanda tangan**.
- Isi: kop resmi, ringkasan, rincian per kategori, dan daftar transaksi lengkap
  dengan kolom **Saldo Berjalan**.

**Atur**
- **Kategori**: tambah dengan memilih ikon & warna, hapus (bisa di-**Urungkan**, termasuk
  sambungan transaksinya).
- **Saldo awal** (per pengguna), boleh minus.
- **Tampilan**: Terang / Gelap / Ikut perangkat.
- **Anggota** (khusus admin): setujui, tolak, nonaktifkan, aktifkan.
- **Backup data** (khusus admin): unduh file `.sql`.

**Tampilan**
- Responsif; di ponsel tampil bilah navigasi bawah: **Beranda · Transaksi · Kamera · Laporan · Atur**.
- Mode gelap menyeluruh, disimpan di perangkat, tanpa kedip saat halaman dimuat.

**Keamanan**
- Semua kueri memakai *prepared statement*.
- Token **CSRF** pada setiap form POST; keluaran di-*escape* untuk cegah XSS.
- Notifikasi memakai *flash* sesi (tidak menempel di URL).

---

## 🧰 Teknologi

| Bagian | Dipakai |
|---|---|
| Bahasa | PHP 8.2+ (`pdo_pgsql`, `mbstring`) |
| Basis data | PostgreSQL 16+ / Neon |
| Antarmuka | Bootstrap 5.3, Font Awesome 6.4 *(via CDN)* + CSS/JS sendiri |
| Build tool | — (tidak ada; tidak butuh Composer/Node) |

> Aset Bootstrap/Font Awesome dimuat dari CDN, jadi butuh koneksi internet
> saat pertama kali membuka aplikasi.

---

## 📁 Struktur berkas

| Berkas | Fungsi |
|---|---|
| `koneksi.php` | Bootstrap koneksi/sesi + kumpulan fungsi bantu (CSRF, auth, kategori, tabel transaksi, dll) |
| `auth.php` | Penjaga halaman: di-`require` oleh halaman terkunci; menyediakan `$USER`, `$UID` |
| `login.php` · `register.php` · `logout.php` | Halaman publik autentikasi |
| `index.php` | Dashboard |
| `transaksi.php` | Daftar transaksi lengkap (filter, pilih-banyak, pagination) |
| `laporan.php` · `laporan.js` | Laporan per periode, pembanding, dan rincian kategori/hari |
| `pengaturan.php` · `pengaturan.js` | Atur: kategori, saldo awal, tampilan, anggota, backup |
| `edit.php` | Ubah satu transaksi |
| `tambah.php` · `hapus.php` | Pemroses aksi (POST) tambah / hapus transaksi |
| `generate_pdf_html.php` | Halaman laporan untuk dicetak / disimpan PDF |
| `partial_mobilenav.php` | Komponen bilah navigasi bawah + *bottom sheet* "Catat transaksi" |
| `partial_sidebar.php` | Navigasi samping untuk layar lebar |
| `partial_grafik.php` · `grafik.js` | Grafik pengeluaran dan penunjuk tanggalnya (Beranda & Laporan) |
| `partial_periode.php` | Pemilih periode (Transaksi & Laporan) |
| `beranda.js` | Interaksi Beranda |
| `transaksi.js` | Filter tanpa muat ulang, panel ubah, dan mode pilih di Transaksi |
| `partial_scan_struk.php` | Kontrol foto/pilih gambar dan hasil scan di form tambah |
| `scan-struk.js` · `scan-worker.js` | Alur scan di form · mesin baca struk (Web Worker) |
| `receipt-parser.js` | Mencari total dari baris hasil baca |
| `ocr/` | Model pembaca struk beserta asal dan lisensinya |
| partial_transaction_fields.php | Form manual dan hasil scan bersama untuk desktop/HP |
| `styles.css` · `script.js` | Gaya & skrip antarmuka |
| `db_keuangan.sql` | Dump skema + sedikit data contoh (untuk impor manual) |
| `migrasi_kategori.sql` · `migrasi_multiuser.sql` | Skrip migrasi manual (opsional) |

---

## ✅ Kebutuhan dan deployment

Branch `deployvercel` memakai **PHP 8.2+**, ekstensi `pdo_pgsql` dan `mbstring`,
serta **PostgreSQL**. Lihat [panduan Vercel + Neon](DEPLOY_VERCEL.md).

Untuk lokal, jalankan `database/schema.sql` pada database PostgreSQL kosong,
set environment `DATABASE_URL`, lalu:

```bash
php -S localhost:8000 api/index.php
```

File `.env` tidak dimuat otomatis. Gunakan environment shell atau pengaturan
Vercel. Akun pertama yang didaftarkan menjadi admin aktif; akun berikutnya
menunggu persetujuan admin.

---

## 👥 Menambah pengguna lain

1. Pengguna baru membuka `register.php` dan mendaftar → statusnya **menunggu persetujuan**.
2. **Admin** masuk → **Atur → Anggota** → klik **Setujui** (di HP langsung dari menu Atur).
3. Pengguna itu kini bisa masuk dan mulai mencatat keuangannya sendiri.

---

## 🗃️ Skema database (ringkas)

| Tabel | Isi |
|---|---|
| `users` | Akun: `username`, `password` (hash), `nama_lengkap`, `peran` (admin/user), `status` (aktif/pending/nonaktif), `gagal_login`, `kunci_sampai` |
| `app_session` | Sesi login bersama antar-instance Vercel |
| `auth_token` | Token *cookie* "Ingat saya" |
| `saldo` | Saldo awal per pengguna (`user_id`, `saldo_awal`) |
| `kategori` | Kategori per pengguna (`nama`, `tipe`, `ikon`, `warna`, `user_id`) |
| `transaksi` | `tanggal`, `keterangan`, `jumlah`, `tipe`, `kategori_id`, `user_id` |

> `db_keuangan.sql` dan file migrasi/backup lama menggunakan MySQL; jangan
> jalankan pada Neon. Skema PostgreSQL berada di `database/schema.sql`.

---

## ⚙️ Catatan

- **Backup data** (Atur → khusus admin) mengunduh data semua user sebagai
  SQL PostgreSQL. Pulihkan ke database kosong yang telah diberi skema; sesi dan
  token login tidak disertakan.
- **Tema** disimpan di `localStorage` peramban (per perangkat), bukan di server.
- Aset CDN (Bootstrap/Font Awesome) butuh internet pada pemuatan pertama.
- Uji aturan total dan mesin baca struk: `node --test tests/receipt-parser.test.js tests/scan-worker.test.js`
  (Node hanya diperlukan untuk pengujian, bukan untuk menjalankan aplikasi). Contoh struk baru cukup
  ditambahkan ke `tests/fixtures/struk-indonesia.txt`.
- Uji alur scan di browser: `node tests/scan-struk.browser.cjs`; tambahkan `--ocr`
  untuk membaca gambar struk sintetis dengan mesin baca asli (butuh internet). Memerlukan Node 22+,
  PHP, dan Chrome/Edge (atur `BROWSER_PATH` bila tidak terdeteksi). Pengujian
  memakai server lokal dan form sementara, tanpa membaca/menulis database aplikasi.
- Kredensial database dibaca dari environment `DATABASE_URL`. Jangan commit `.env`.
