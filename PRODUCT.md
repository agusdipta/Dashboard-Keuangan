# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- The owner (first account, admin) and their family or partner, each with their own account. Later accounts need admin approval before they can sign in.
- Used mostly on a phone. Desktop is secondary.

## Product Purpose

FinTrack is a personal money log for each member of a household: record daily income (pemasukan) and expenses (pengeluaran), see the current balance and how much of this month's income is already spent, review spending by category, and print or save a period report as PDF.

Success: recording a transaction right after paying takes seconds, and the month's money is readable at a glance.

## Positioning

A receipt photo becomes a saved entry without leaving the phone: OCR (PaddleOCR PP-OCRv6 tiny) runs on the device, reads the total, and pre-fills the form. The photo is never uploaded. One app serves the whole family while each person's data stays separate.

## Operating Context

- The main moment is right after spending, at or just outside the shop, receipt in hand: open the app, scan the receipt or type the amount, save.
- Secondary moments: checking the balance and what is left this month; reviewing categories and reports at the end of a month.
- Indonesian UI, informal "kamu" voice. Time zone Asia/Makassar (WITA). Rupiah with dot thousand separators (Rp 248.325).
- Monthly rhythm: the dashboard compares this month with last month; reports cover any date range.
- Light, dark, or system theme, stored per device.

## Capabilities and Constraints

- Auth: sign in, create account, "Ingat saya" (about 30 days), lock for 15 minutes after 5 wrong passwords, show/hide password, strength hint on sign-up.
- Multi-user: the first account becomes an active admin; later accounts wait for approval. Admins manage members under Atur → Anggota (approve, reject, deactivate, reactivate).
- Dashboard (Beranda): balance (saldo awal + all income − all expenses up to today, so last month's remainder carries over) that can be hidden, this month's expenses as a share of income, the inline "Catat cepat" form with "Sering kamu catat" shortcuts, the latest transactions, and a nudge for uncategorised ones. Desktop adds a chart of cumulative spending against last month, categories that filter the history, search, a drop zone for receipt photos, and "Ekspor PDF". After saving, a "Tercatat" stamp repeats the entry.
- Transaksi: month navigation and a period picker (Bulan ini, Bulan lalu, 3 bulan terakhir, Tahun ini, or custom dates), period totals, search by description or category, filters (Keluar, Masuk, Tanpa kategori), 25 per page. Desktop is a sortable table that edits in a side panel; phone groups rows by day and edits in a bottom sheet. Several rows can be selected and deleted. Deleting is immediate and can be undone with "Urungkan" (the last deletion of the session).
- Add / edit transaction: amount first, with live thousand separators and a terbilang readout (the amount in words), then type (Pengeluaran / Pemasukan), description (keterangan), date, and an optional category filtered by type. The phone's own number keyboard is used, plus a "000" button. On Beranda the form is Catat cepat, and Catat in the desktop sidebar leads there. The camera button in the phone's tab bar is for receipts; on other pages its sheet also holds the form, behind "Ketik manual".
- Scan struk: new photo, gallery image, or manual input. On phone the camera button opens the camera at once; the total is marked on the photo and fills the form only after "Pakai total ini". JPG/PNG/WebP up to 10 MB; tilted, sideways, and upside-down photos are handled. Uncertain results are labelled "Saran total" with the reason, and alternatives are offered. Nothing is saved until "Simpan" is pressed. The first scan downloads about 4 MB (models from `ocr/`, runtime from a CDN); the browser keeps them afterwards. Needs WebAssembly SIMD (iOS 16.4+).
- Laporan: the same period picker as Transaksi. Total spending with a cumulative chart against the previous period; whole months compare with the months before, other ranges with the preceding range of equal length, and a period still running compares only up to the same day. Expenses per category, ranked: amount, bar and percent on phone; both periods and the difference on desktop. Choosing a category (or, on desktop, a day in the chart) lists its transactions. "Kuitansi": Saldo awal (balance at the start of the period), Masuk, Keluar, and Saldo akhir in the Rp box with terbilang.
- PDF export through the browser's print dialog: landscape or portrait, full or summary, optional signature block; includes a running-balance column.
- Atur (`pengaturan.php`): categories (name, type, icon and colour picked from a set; deleting keeps the transactions and can be undone with "Urungkan"), opening balance (may be negative), theme, members (admin), data backup (admin). Desktop shows a menu beside the open section; on phone the menu is a page of its own and each section opens from it.
- Bottom tab bar on screens up to 768px: Beranda · Transaksi · Camera (Foto struk) · Laporan · Atur.
- Stack is fixed by the codebase: PHP 8.2+ without a framework or build step, Bootstrap 5.3 and Font Awesome 6.4 from CDNs, PostgreSQL (Neon), deployed on Vercel.
- Category icons and colours are user data and must be shown faithfully.

## Brand Commitments

- Name: FinTrack. No logo asset beyond the Font Awesome wallet glyph.
- Indonesian copy in an informal, friendly "kamu" voice ("Halo, Agus", "Saldo kamu").

## Evidence on Hand

- Real transactions live only in the production database. Mockups and previews must use synthetic data, labelled as such.
- No testimonials, user counts, or marketing claims exist; do not invent them.

## Product Principles

1. Recording comes first. Capturing a transaction from the phone in a few seconds outranks every other screen.
2. The number is the interface. Balances and amounts are readable at a glance, formatted the Indonesian way.
3. A household's own book, not an institution. It should feel personal and warm, never like a bank or an office dashboard.
4. Private by default. Receipts are read on the device, and each family member's money stays their own.
5. Honest numbers. Guesses are labelled, and nothing is saved until the person confirms it.
