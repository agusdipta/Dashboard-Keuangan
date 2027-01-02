---
name: FinTrack
description: A household money log where every entry is a small receipt, written in a boxed Rp field and read back in words.
colors:
  tinta-teal: "#14525c"
  tinta-teal-deep: "#0c3940"
  teal-wash: "#e3eeef"
  on-shell-muted: "#bfdadc"
  meterai: "#b4245a"
  meterai-deep: "#951a49"
  income-green: "#1e7a4c"
  danger-red: "#b3261e"
  panel: "#f1f5f5"
  surface: "#ffffff"
  surface-tint: "#edf3f3"
  garis: "#9ec1c3"
  garis-soft: "#d3e3e3"
  ink: "#151816"
  ink-muted: "#4c5a58"
  dark-shell: "#0f3d44"
  dark-brand: "#7cc3cb"
  dark-brand-soft: "#1c3a3f"
  dark-bg: "#0e1a1c"
  dark-surface: "#15262a"
  dark-surface-tint: "#1b3034"
  dark-garis: "#3a5d61"
  dark-garis-soft: "#263e42"
  dark-ink: "#e6eeee"
  dark-ink-muted: "#9db3b4"
  danger-wash: "#fbeceb"
  comparison: "#6b8f93"
  dark-meterai: "#c2306a"
  dark-meterai-deep: "#a11f52"
  dark-income: "#4cc38a"
  dark-danger: "#f07a6e"
typography:
  display:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "clamp(2.1rem, 3.1vw, 2.75rem)"
    fontWeight: 700
    lineHeight: 1.1
  headline:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "1.65rem"
    fontWeight: 700
    lineHeight: 1.2
  title:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: 1.3
  amount:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 600
    fontFeature: "tnum"
  body:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "15px"
    fontWeight: 400
    lineHeight: 1.45
    fontFeature: "tnum"
  label:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "0.85rem"
    fontWeight: 600
    lineHeight: 1.3
  meta:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "0.82rem"
    fontWeight: 400
    lineHeight: 1.35
  stamp:
    fontFamily: "Plus Jakarta Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "1.05rem"
    fontWeight: 700
    letterSpacing: "0.02em"
rounded:
  bar: "10px"
  field: "14px"
  save: "16px"
  rp-box: "20px"
  pill: "22px"
  panel: "28px"
  shell: "32px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  field: "14px"
  lg: "20px"
  column: "28px"
components:
  button-simpan:
    backgroundColor: "{colors.meterai}"
    textColor: "{colors.surface}"
    rounded: "{rounded.save}"
    height: "52px"
  button-simpan-hover:
    backgroundColor: "{colors.meterai-deep}"
    textColor: "{colors.surface}"
  button-primary:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    rounded: "{rounded.field}"
    padding: "10px 18px"
    height: "46px"
  button-primary-hover:
    backgroundColor: "{colors.tinta-teal-deep}"
    textColor: "{colors.surface}"
  button-soft:
    backgroundColor: "{colors.teal-wash}"
    textColor: "{colors.tinta-teal}"
    rounded: "{rounded.field}"
    padding: "10px 18px"
    height: "46px"
  button-delete:
    backgroundColor: "{colors.danger-wash}"
    textColor: "{colors.danger-red}"
    rounded: "{rounded.field}"
    height: "46px"
  input:
    backgroundColor: "{colors.surface-tint}"
    textColor: "{colors.ink}"
    rounded: "{rounded.field}"
    padding: "10px 14px"
    height: "48px"
  rp-box:
    backgroundColor: "{colors.surface-tint}"
    textColor: "{colors.ink}"
    typography: "{typography.amount}"
    rounded: "{rounded.rp-box}"
    padding: "6px"
    height: "68px"
  rp-cell:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    rounded: "15px"
    width: "56px"
  chip-filter:
    backgroundColor: "{colors.surface-tint}"
    textColor: "{colors.ink}"
    rounded: "{rounded.pill}"
    padding: "0 16px"
    height: "46px"
  chip-filter-active:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    rounded: "{rounded.pill}"
  panel:
    backgroundColor: "{colors.panel}"
    textColor: "{colors.ink}"
    rounded: "{rounded.panel}"
    padding: "20px"
  nav-fab:
    backgroundColor: "{colors.meterai}"
    textColor: "{colors.surface}"
    rounded: "19px"
    size: "56px"
  sidebar-link-active:
    backgroundColor: "rgba(255, 255, 255, 0.15)"
    textColor: "{colors.surface}"
    rounded: "{rounded.field}"
    height: "46px"
---

# Design System: FinTrack

## Overview

**Creative North Star: "Kuitansi"**

Every entry is a small receipt. The amount is written into a boxed Rp field and read back underneath in words (terbilang), and a save is confirmed with a stamp in meterai magenta, the colour of an Indonesian duty stamp. A deep tinta-teal shell holds one large white sheet with soft corners. Fields are pale tinted wells without outlines.

Phone and desktop share the parts but not the layout. The phone is for recording: balance, Catat cepat and history in one column. Desktop is for looking: a chart, categories that filter the history, a sortable table and a detail panel that edits in place.

It should feel like a household's own book, never a bank. Warmth comes from the soft shapes, the receipt structure and the informal Indonesian copy, not from decoration.

**Key Characteristics:**
- A teal shell (sidebar on desktop, header band on phone) around one white sheet with 28 to 32px corners.
- Rp box: a solid teal "Rp" cell in a large tinted field, with the terbilang line below it.
- Magenta meterai is reserved for the commit action and its confirmation.
- Expenses are written in ink. Only income gets a colour (green).
- Fields and panels are told apart by tone. Strokes appear only as hairlines between rows.
- Category colours and icons belong to the user and are shown exactly as chosen.

## Colors

Teal for structure, magenta for committing, green for incoming money, and nothing else saturated.

### Primary
- **Tinta Teal** (tinta-teal): the shell, headings, labels and links, and every solid fill (primary button, Rp cell, active toggle, active filter chip, balance bar, this month's chart line). In CSS these are three roles: `--shell`, `--brand` (ink on the sheet) and `--fill` with `--on-fill` (solid fills). In dark mode the shell stays dark (dark-shell) while `--brand` and `--fill` become the light dark-brand with dark text, because a dark teal fill disappears against a dark sheet.
- **Deep Tinta** (tinta-teal-deep): hover and active state of teal fills and links, and the chart tooltip.
- **Teal Wash** (teal-wash): soft buttons, the selected or open row, the active tab's pill.
- **Shell Mist** (on-shell-muted): secondary text on the shell.

### Secondary
- **Meterai Magenta** (meterai): the Simpan button, the camera and Catat buttons, the Tercatat stamp, and the keyboard focus outline (2.5px). Hover darkens to **Deep Meterai**.

### Tertiary
- **Income Green** (income-green): income amounts (signed "+"), the Pemasukan toggle in the transaction form when it is active, and success alerts.
- **Danger Red** (danger-red) on **Danger Wash** (danger-wash): destructive actions (filled red on hover), error alerts and scan errors. It never marks an expense.

### Neutral
- **Sheet White** (surface): the page itself, and fields that sit inside a panel.
- **Panel** (panel): the Catat cepat panel, the detail panel, Kuitansi, Kategori baru and cards. On phone it is also the ground of the Atur menu.
- **Tinted Sheet** (surface-tint): fields that sit directly on the sheet, and row hover.
- **Garis** (garis) and **Garis Soft** (garis-soft): the table header rule, hairlines between rows, and bar tracks.
- **Comparison** (comparison): last month's dashed chart line.
- **Ink** (ink): body text and every expense figure. **Ink Muted** (ink-muted): secondary text and placeholders, at full strength and never faded.

### Named Rules
**The Meterai Rule.** Magenta fills or inks only three things: Simpan, the camera (or Catat) button and the Tercatat stamp. Its one other use is the focus outline, which is a state and not a surface. Every other action is teal or neutral.

**The Ink Expense Rule.** Expenses are written in ink with a "−" sign. Red is for danger and errors only. A household's spending is not an alarm.

**The User Colour Rule.** Category colours and icons are user data. They fill medallions with a white glyph, colour the category bars, and ring the chosen category. They are never recoloured, and text is never set in them.

**The Field Rule.** A field is always one step away from what it sits on: tinted on the sheet, white in a panel. Use `var(--field)`, which panels redefine.

## Typography

**Font:** Plus Jakarta Sans (fallback system-ui), weights 400 to 700, with tabular numerals everywhere.

### Hierarchy
- **Display** (700, clamp(2.1rem, 3.1vw, 2.75rem)): the balance only. On phone 600 at clamp(1.7rem, 9.4vw, 2.4rem), white on the band.
- **Headline** (700, 1.65rem): page titles and the greeting. On phone 600 at 1.125rem in the band.
- **Title** (600, 1.125rem): section, panel and card titles, in teal.
- **Amount** (600, 1.75rem): the figure inside the Rp box.
- **Body** (400, 15px, 1.45): running text and rows. Inputs are 16px so iPhone does not zoom.
- **Label** (600, 0.85rem): form labels in teal, sentence case.
- **Meta** (400, 0.82rem): row subtitles, day headers and hints, in muted ink.
- **Stamp** (700, 1.05rem, 0.02em): the word "Tercatat" only.

### Named Rules
**The Tabular Rule.** Every figure is tabular, and "Rp" is joined to its number by a non-breaking space so the pair never wraps apart.

**The Sentence Case Rule.** Labels, buttons and headings are sentence case at normal tracking. The only letter-spaced type is the stamp.

## Layout

**Desktop.** A fixed 232px sidebar on the shell, beside a white sheet with a 32px radius on its left corners. Content is capped at 1320px.
- **Beranda:** two columns, `minmax(0, 1fr)` and `clamp(336px, 29vw, 420px)`, 28px apart. Left: balance with the month bar, the spending chart, then "Uangnya ke mana" beside "Riwayat". Right: the Catat cepat panel.
- **Transaksi:** the table and a 364px detail panel that sticks while the table scrolls. The panel is empty, editing or selecting, never two at once.
- **Laporan:** the total, chart and category table, beside a 340px column that sticks: Kuitansi above the detail panel. The largest category is open by default; a row or a day in the chart replaces it.
- **Atur:** a 250px menu, the open section, and for Kategori a third 340px panel, Kategori baru.

**1230px and below.** The side panel leaves the grid. Editing, a report detail and Kategori baru open it as a drawer from the right over a scrim, and selecting shows it as a small floating panel in the bottom-right corner. Kuitansi moves below the table.

**992px and below.** The sidebar becomes a 76px icon rail.

**Phone (768px and below).** The sidebar goes. Each page opens with a teal band (safe-area aware), and the white sheet rises over it with 28px corners. A five-slot tab bar replaces navigation.
- **Beranda** leaves out the chart, categories, search and PDF export. Catat cepat has no panel around it; its toggle sits beside the heading. Until an amount is entered it shows "Sering kamu catat" and the history stays in view. After that, description, category and Simpan appear, and categories become one sideways-scrolling row.
- **Transaksi** groups rows by day instead of using columns. Editing and the period picker open as bottom sheets. "Pilih" turns the page into selection mode, where the header counts and a bar with Hapus replaces the tab bar.
- **Laporan** drops the comparison columns: each category is two lines, name and amount over a share bar and percent. Its detail opens as a bottom sheet.
- **Atur** opens on a menu of grouped white cards. Approving a member and choosing the theme happen right there; every other section is its own page with a back arrow.

Rhythm: 14px between form fields, 20px panel padding, 7 to 10px gaps inside chip and button groups, 12px between a row's icon, text and amount. Every tap target is at least 44px.

## Elevation & Depth

The page is flat. Depth comes from tone: shell, sheet, panel, field. Shadows are reserved for things that float above the page: the sign-in card, the period popover, the drawer, the floating selection panel and bottom sheets. Sheets and the drawer sit over a scrim of rgba(8, 30, 33, 0.4 to 0.5).

### Named Rules
**The Flat Paper Rule.** Panels, lists and forms never cast shadows. If it sits on the page, it is told apart by tone. If it floats above the page, it gets a shadow.

## Shapes

Soft and nested: an inner corner is always tighter than the one around it. 32px for the desktop sheet, 28px for panels and bottom sheets, 20px for the Rp box, 16px for Simpan and the date button, 14px for fields, buttons and category medallions, 22px pills for filters and shortcuts. Bars and meters are fully rounded.

Strokes are rare: 1px hairlines between rows, 1.5px under the table header, and a 1.5px dashed frame around the two places that accept a receipt photo.

## Components

### Buttons
- **Simpan:** a meterai fill with white text, 52px tall. It shares a row with the date button at 1.4 : 1.
- **Primary:** a `--fill` fill, 46px tall, for example Terapkan.
- **Soft (default secondary):** Teal Wash with teal text and no outline, for example Ekspor PDF. Inside a panel it is white.
- **Delete:** Danger Wash with red text, filled red on hover. "Hapus transaksi" in the detail panel is text only until hovered.

### Rp Box (signature)
A 68px tinted field with a solid "Rp" cell. The figure is set in the Amount style, and the terbilang line appears below as soon as there is a number. At its right end sits one 60px button: **000** once it has digits. In the sheet on other pages it is **Struk** (camera) while the box is empty. With a mouse, 000 is hidden and Beranda shows a drop zone for receipt photos. The phone's own number keyboard is used; there is no custom keypad.

### Category Picker
A grid of four 42px medallions per row with the name below (three when names no longer fit). The chosen one gets a ring in its own colour and a bold name. Choosing it again clears it.

### Tercatat Stamp (signature)
After a save, Catat cepat opens with "Tercatat" in a 2.5px meterai frame, rotated −4°, landing with a 0.5s press. Beside it, the entry is repeated as "keterangan, Rp X, hari ini." It stays until the next page load, and so do error alerts.

### Receipt Sheet (signature, phone)
A bottom sheet with the photo laid at −2.5° in a tinted well. The total's line is struck with a Dark Brand highlighter (multiply, so the print stays readable), and the total is repeated in 2rem below it. **Pakai total ini** sends that number to the Rp box; **Ketik manual** leaves the form as it was.

### Motion
One sequence, and each step explains where a number comes from: the photo lands (0.45s), the highlighter runs over the total (0.36s), the number flies to the Rp box carrying its highlight (0.46s), then after Simpan the stamp presses, the new row glows for 1.6s and the balance runs to its new value (0.7s). Nothing waits for an animation: every button works from the first frame.

### Undo Bar
Deleting a transaction or a category happens at once, without a confirm dialog. A teal bar then says what was deleted, with **Urungkan**, which restores the last deletion of the session. It does not fade out on its own. Only rejecting or deactivating a member asks first, because it affects someone else.

### Transaction Row
Medallion, description over category, and a right-aligned amount in weight 600: "+" in green for income, "−" in ink for expenses. On phone the day header carries the day's total when it has more than one row. In the desktop table, category and date have their own columns, headers sort, and a checkbox leads each row. In phone selection mode, a chosen row's medallion turns into a teal check.

### Spending Chart
A step line of cumulative spending in this period over the previous period's dashed line, with one shared axis and a legend. Hover, drag or the arrow keys move a marker with both values; a clicked day stays marked until something else is pressed. In Laporan the headline figure follows the marker, so on phone no tooltip covers the lines. It is drawn on the server as SVG and needs no chart library.

### Category Table
One row per category: medallion, name, two bars (this period in the category's colour, the previous one thinner in Comparison), both amounts and the signed difference in ink. The open row sits on Teal Wash. A difference is never red or green: spending more is not an error.

### Segmented Choice
A 52px field with 4px of padding around equal parts; the chosen part is filled with `--fill`. Used for Pengeluaran / Pemasukan and for the theme. Three options at most.

### Icon and Colour Picker
Radios drawn as a 6-column grid of 46px icon tiles and a 5-column grid of 32px colour dots. The chosen icon is filled with `--fill`, the chosen colour gets a ring of its own. A medallion beside the name previews the result.

### Navigation
- **Sidebar:** 46px links in shell mist. The active link is white on a 15% white wash. Every page except Beranda also has a magenta Catat button.
- **Tab bar:** white with a hairline on top. The active icon sits in a Teal Wash pill. The magenta camera button sits inside the bar and opens the phone's camera on every page; the Receipt Sheet waits behind it.

## Do's and Don'ts

### Do:
- **Do** reach every colour through the custom properties (`--shell`, `--brand`, `--fill`, `--field`, `--meterai`, `--income`, `--text` …) so light and dark mode both work.
- **Do** write every rupiah figure with the Rp box or `rupiah()` formatting: "Rp", a non-breaking space, dot thousands, tabular figures.
- **Do** read an entered amount back as terbilang wherever a transaction amount is typed.
- **Do** keep tap targets at least 44px, and give focus the 2.5px meterai outline (white on the teal shell).
- **Do** keep pages working without JavaScript: filters are links and forms, and a row links to the edit page.
- **Do** let `prefers-reduced-motion` remove every transition and animation, including the stamp.

### Don't:
- **Don't** use meterai magenta for anything except Simpan, the camera or Catat button, the Tercatat stamp and the focus outline.
- **Don't** colour expenses red. Red is for destructive actions and errors.
- **Don't** recolour, normalise or tint-shift a user's category colour, or set text in it.
- **Don't** outline fields, or add shadows to panels, lists or forms.
- **Don't** stretch the phone layout onto desktop. If a screen has room, use it for comparison or editing in place.
- **Don't** animate figures on page load or while browsing. The one exception is the balance right after Simpan, which runs once from the old value to the new one (see Motion).
- **Don't** auto-dismiss the Tercatat stamp, the undo bar or error alerts.
