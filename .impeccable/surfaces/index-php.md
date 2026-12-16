---
version: 1
slug: "index-php"
primary_target: "index.php"
related_targets: ["transaksi.php","laporan.php","edit.php","pengaturan.php","login.php","register.php","styles.css"]
---

# FinTrack app shell (Beranda, Transaksi, Laporan, Edit, Pengaturan, Masuk)

Mode: Operate. Visitor: the owner and family members on a phone, right after paying; desktop is secondary. Job: record a transaction in seconds, then read the month's money at a glance. Constraints: PHP pages + Bootstrap 5.3 + Font Awesome 6.4, light/dark theme, category icons and colours are user data.

Chosen direction: B · Kuitansi (picked by the user from the canvas https://claude.ai/artifact/Jc9B2k1FjnywT6apjdqR1i). Memorable moment: the amount read back in words, and the "Tercatat" stamp after saving.

## Direction contract

THESIS: Every entry is a small receipt: the amount is written in a boxed Rp field and read back as terbilang, so one extra zero is caught before saving. Refuses the category default of a dashboard of cards with a floating + as the only way in.

OWN-WORLD: Tinta-teal #14525C shell (sidebar, phone header band), kertas #F3F6F4 ground with white forms, garis #9EC1C3/#D3E3E3 rules, ink #151816, muted #4C5A58, income #1E7A4C, expenses in ink. Magenta meterai #B4245A only for Simpan, the + button and the Tercatat stamp. Barlow Semi Condensed for headings and the Rp cell, Barlow for text and figures. 4px corners on fields and buttons, pill chips for categories, round category icons. The Rp box: solid teal "Rp" cell beside a finely hatched white field.

STORY: The visitor sees their balance, writes the amount, hears it back in words, saves, and sees the stamp confirm where it landed.

FIRST VIEWPORT: Phone: teal header band with date, "Halo, <nama>", balance at 36px, Masuk/Keluar on the right; directly below, the open "Catat cepat" form (type toggle, Rp box with terbilang, keterangan, category chips, Hari ini + magenta Simpan) with "Scan struk" at its top right. Desktop: teal sidebar; Catat cepat on the left, balance, notes and history on the right.

FORM: Kuitansi form language, my top-ranked candidate (#1). seed:2586cc21d141614d

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
