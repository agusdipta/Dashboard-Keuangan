---
name: FinTrack
description: A household money log where every entry is a small receipt, written in a boxed Rp field and read back in words.
colors:
  tinta-teal: "#14525c"
  tinta-teal-deep: "#0c3940"
  teal-wash: "#e3eeef"
  on-shell-muted: "#bfdadc"
  shell-line: "#5e8f95"
  meterai: "#b4245a"
  meterai-deep: "#951a49"
  income-green: "#1e7a4c"
  danger-red: "#b3261e"
  kertas: "#f3f6f4"
  surface: "#ffffff"
  surface-tint: "#eef4f4"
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
  dark-meterai: "#c2306a"
  dark-meterai-deep: "#a11f52"
  dark-income: "#4cc38a"
  dark-danger: "#f07a6e"
typography:
  display:
    fontFamily: "Barlow Semi Condensed, Barlow, system-ui, sans-serif"
    fontSize: "clamp(2.25rem, 4vw, 3.25rem)"
    fontWeight: 600
    lineHeight: 1
    letterSpacing: "0"
  headline:
    fontFamily: "Barlow Semi Condensed, Barlow, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 600
    lineHeight: 1.1
    letterSpacing: "0"
  title:
    fontFamily: "Barlow Semi Condensed, Barlow, system-ui, sans-serif"
    fontSize: "1.3rem"
    fontWeight: 600
    lineHeight: 1.2
  amount:
    fontFamily: "Barlow, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "clamp(1.6rem, 5vw, 2rem)"
    fontWeight: 600
    fontFeature: "tnum"
  body:
    fontFamily: "Barlow, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "16px"
    fontWeight: 400
    lineHeight: 1.45
    fontFeature: "tnum"
  label:
    fontFamily: "Barlow, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "0.9rem"
    fontWeight: 600
    lineHeight: 1.3
  meta:
    fontFamily: "Barlow, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "0.85rem"
    fontWeight: 400
    lineHeight: 1.4
  stamp:
    fontFamily: "Barlow Semi Condensed, Barlow, system-ui, sans-serif"
    fontSize: "1.35rem"
    fontWeight: 700
    letterSpacing: "0.04em"
rounded:
  bar: "2px"
  sm: "4px"
  card: "6px"
  sheet: "10px"
  pill: "22px"
  round: "50%"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  field: "14px"
  lg: "18px"
  xl: "20px"
  column: "32px"
components:
  button-simpan:
    backgroundColor: "{colors.meterai}"
    textColor: "{colors.surface}"
    rounded: "{rounded.sm}"
    padding: "10px 16px"
    height: "52px"
    typography: "{typography.label}"
  button-simpan-hover:
    backgroundColor: "{colors.meterai-deep}"
    textColor: "{colors.surface}"
  button-primary:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    rounded: "{rounded.sm}"
    padding: "10px 16px"
    height: "44px"
  button-primary-hover:
    backgroundColor: "{colors.tinta-teal-deep}"
    textColor: "{colors.surface}"
  button-outline:
    backgroundColor: "transparent"
    textColor: "{colors.tinta-teal}"
    rounded: "{rounded.sm}"
    padding: "10px 16px"
    height: "44px"
  button-outline-hover:
    backgroundColor: "{colors.teal-wash}"
    textColor: "{colors.tinta-teal-deep}"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.sm}"
    padding: "10px 12px"
    height: "46px"
  rp-cell:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    padding: "0 14px"
    height: "60px"
  rp-field:
    textColor: "{colors.ink}"
    typography: "{typography.amount}"
    rounded: "{rounded.sm}"
    padding: "0 14px"
    height: "60px"
  chip-kategori:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.pill}"
    padding: "0 14px"
    height: "44px"
  chip-filter-active:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    rounded: "{rounded.pill}"
    padding: "0 14px"
    height: "40px"
  tipe-toggle-active:
    backgroundColor: "{colors.tinta-teal}"
    textColor: "{colors.surface}"
    height: "44px"
  card:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.card}"
    padding: "18px 20px"
  nav-fab:
    backgroundColor: "{colors.meterai}"
    textColor: "{colors.surface}"
    rounded: "{rounded.round}"
    size: "58px"
  sidebar-link-active:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.tinta-teal}"
    rounded: "{rounded.sm}"
    height: "46px"
---

# Design System: FinTrack

## Overview

**Creative North Star: "Kuitansi"**

Every entry is a small receipt. A deep tinta-teal shell holds a pale kertas (paper) ground, forms sit on white sheets ruled in pale teal garis, and the amount is written into a boxed Rp field and read back underneath in words (terbilang). The stamp that confirms a save is printed in meterai magenta, the colour of an Indonesian duty stamp. That stamp, Simpan and the + button are the only places the colour appears.

The density is that of a pocket ledger: one column of ruled rows on a phone, two columns on desktop (the Catat cepat form on the left, balance, notes and history on the right). Surfaces stay flat and are told apart by tone and hairline rules. Shadows appear only on things that float above the page. Type is Barlow throughout, with its Semi Condensed cut for headings, the balance and the Rp cell. Figures are tabular everywhere so columns of rupiah line up.

It should feel like a household's own book, never a bank. Warmth comes from the paper ground, the handwritten-receipt structure and the informal Indonesian copy, not from decoration.

**Key Characteristics:**
- A teal shell (sidebar on desktop, header band on phone) around a pale paper ground with white forms.
- Rp box: a solid teal "Rp" cell beside a finely hatched white field, with the terbilang readout on a dotted rule below.
- Magenta meterai is reserved for the commit action and its confirmation.
- Expenses are written in ink. Only income gets a colour (green).
- Square-ish 4px corners on fields and buttons, pill chips for categories, round category medallions.
- Category colours and icons belong to the user and are shown exactly as chosen.

## Colors

A two-tone ink-and-paper palette: teal for structure, magenta for committing, green for incoming money, and nothing else saturated.

### Primary
- **Tinta Teal** (tinta-teal): the shell (sidebar, phone header band, auth backdrop), primary buttons, the Rp cell, the active type-toggle segment, the active filter chip, and all headings, labels and links on paper. In dark mode the shell becomes dark-shell and ink-on-paper roles move to the light teal dark-brand.
- **Deep Tinta** (tinta-teal-deep): hover and active state of teal fills and links.
- **Teal Wash** (teal-wash): hover fill for outline buttons, pager and history rows, the selected-row background, the input focus halo and info alerts.
- **Shell Mist** (on-shell-muted) and **Shell Rule** (shell-line): secondary text and outlined round buttons on the teal band.

### Secondary
- **Meterai Magenta** (meterai): the Simpan button, the + button in the phone tab bar, the Tercatat stamp, and the keyboard focus outline (2.5px). Hover darkens to **Deep Meterai** (meterai-deep). In dark mode the base is dark-meterai and the hover dark-meterai-deep, still darker than the base.

### Tertiary
- **Income Green** (income-green): income amounts (signed "+"), the Pemasukan toggle when it is active, the income bar in Laporan, and success alerts.
- **Danger Red** (danger-red): destructive actions (outlined, filled on hover), error alerts, scan errors, and the weak end of the password meter. It never marks an expense.

### Neutral
- **Kertas** (kertas): page ground.
- **Sheet White** (surface): cards, forms, inputs, the tab bar and the bottom sheet.
- **Tinted Sheet** (surface-tint): input-group cells, neutral badges, bar tracks, and the dark stripe of the hatch.
- **Garis** (garis): 1.5px field and button strokes, card borders, the day-header rule and the dotted terbilang rule.
- **Garis Soft** (garis-soft): 1px hairlines between list rows and table cells.
- **Ink** (ink): body text and every expense figure. **Ink Muted** (ink-muted): secondary text, meta lines and placeholders, used at full strength and never faded.

### Named Rules
**The Meterai Rule.** Magenta fills or inks only three things: Simpan, the + button and the Tercatat stamp. Its one other use is the focus outline, which is a state and not a surface. Every other action is teal or neutral.

**The Ink Expense Rule.** Expenses are written in ink with a "−" sign. Red is for danger and errors only. A household's spending is not an alarm.

**The User Colour Rule.** Category colours and icons are user data. They fill round medallions with a white glyph, colour the chip icon, the selected chip border and a 16% tint (`color-mix`), and the category bar in Laporan. They are never recoloured, and text is never set in them.

## Typography

**Display Font:** Barlow Semi Condensed (fallback Barlow, system-ui)
**Body Font:** Barlow (fallback system-ui, -apple-system, Segoe UI)

**Character:** One family in two widths. The condensed cut gives headings and the balance a printed-form firmness, while regular Barlow keeps the long Indonesian labels and terbilang text easy to read on a phone. All figures use tabular numerals.

### Hierarchy
- **Display** (600, clamp(2.25rem, 4vw, 3.25rem), line-height 1): the balance only. On phone clamp(1.9rem, 8.4vw, 2.4rem), set in white on the teal band.
- **Headline** (600, 2rem, 1.1): page titles and the greeting "Halo, <nama>". 1.6rem on phone.
- **Title** (600, 1.3rem): section and card titles (Catatan, Riwayat, report cards). Catat cepat and the sheet title use 1.4rem; the scan heading uses 1.15rem.
- **Amount** (Barlow 600, clamp(1.6rem, 5vw, 2rem)): the figure inside the Rp box. The Rp cell beside it is Semi Condensed 600 at 1.25rem.
- **Body** (400, 16px, 1.45): running text, list rows, inputs. Terbilang is 1.05rem 500 in teal.
- **Label** (600, 0.9rem): form labels in teal, sentence case. The terbilang label is 0.75rem 600 muted.
- **Meta** (400, 0.85rem): row subtitles, the balance split and the trend line, in muted ink.
- **Stamp** (Semi Condensed 700, 1.35rem, 0.04em): the word "Tercatat" only.

### Named Rules
**The Tabular Rule.** Every figure is tabular (`font-variant-numeric: tabular-nums` on body), and "Rp" is joined to its number by a non-breaking space so the pair never wraps apart.

**The Sentence Case Rule.** Labels, buttons and headings are sentence case at normal tracking. The only letter-spaced type is the stamp.

## Layout

On desktop a fixed 240px teal sidebar sits beside content capped at 1160px, with side padding of clamp(16px, 3vw, 40px). Beranda uses a two-column grid, minmax(320px, 420px) for the form and 1fr for the rest, with a 32px gap; the Catat cepat card is sticky at 20px from the top. Laporan uses a 1.2fr / 1fr grid with a 20px gap.

At 992px and below the sidebar collapses to a 76px icon rail and both grids drop to a single column. At 768px and below the sidebar is removed. Each page opens with a full-bleed teal header band (safe-area aware). The account controls (theme, sign out) sit as two 40px round outlined buttons in the band's top-right corner, and the user chip is hidden. A five-slot bottom tab bar replaces navigation (Beranda · Transaksi · + · Laporan · Atur), and content is padded 96px at the bottom to clear it. Category chips become a single horizontally scrolling row that bleeds to the screen edge, so the date button and Simpan stay inside the first viewport. At 380px and below the filter form and scan entry buttons stack.

Rhythm: 14px between form fields, 18 to 20px card padding (16px on phone), 8px gaps inside chip and button groups, and 12px between a row's icon, text and amount. History rows are at least 60px tall and grouped under a day header ruled at 1.5px. Every tap target is at least 44px.

## Elevation & Depth

The page is flat. Depth comes from tone (kertas behind white sheets) and from garis rules and strokes. Shadows are reserved for things that float above the page: the auth card, the + button and the bottom sheet. Focus is shown with an outline or a soft halo, never a shadow.

### Shadow Vocabulary
- **Lift** (`box-shadow: 0 14px 30px -18px rgba(12, 57, 64, 0.45)`; dark `0 16px 32px -16px rgba(0, 0, 0, 0.7)`): the sign-in card floating on the teal backdrop.
- **FAB** (`box-shadow: 0 10px 18px -8px rgba(12, 57, 64, 0.6)`): the magenta + button rising out of the tab bar.
- **Sheet** (`box-shadow: 0 -18px 44px -16px rgba(8, 30, 33, 0.45)`): the add-transaction bottom sheet, over a scrim of rgba(8, 30, 33, 0.5).
- **Focus halo** (`box-shadow: 0 0 0 3px var(--brand-soft)`): text inputs and selects on focus, along with a teal border.

### Named Rules
**The Flat Paper Rule.** Cards, lists and forms never cast shadows. If it sits on the page, it is drawn with a rule. If it floats above the page, it gets a shadow.

## Shapes

Corners are nearly square, like a printed form: 4px on fields, buttons, alerts, badges and the Rp box; 6px on cards, the scan panel and theme options; 2px on bars and meters. The bottom sheet has 10px top corners. Pills (22px) are reserved for category and period chips. Circles are used for category medallions (38px in rows, 26px in read-only chips), the initial avatar, the round header buttons and the + button.

Strokes carry the structure: 1px card borders and row hairlines, 1.5px field, button and day-header strokes, and 2px around the Rp box and a selected chip. The scan panel uses a 1.5px dashed border over the hatch, and the terbilang line is a 1.5px dotted rule. The hatch is a 135° repeating stripe (2px tint, 5px white) and appears only behind amount entry (the Rp field) and the scan panel.

## Components

### Buttons
Firm, printed and square-cornered.
- **Shape:** 4px corners, 1.5px border, at least 44px tall (40px for the small size), weight 600, icon gap 8px.
- **Simpan:** a meterai fill with white text, 52px tall at 1.1rem. On the transaction form it shares a row with the date button at a 1 : 1.4 ratio (date on the left). Hover and active darken to Deep Meterai.
- **Primary:** a teal fill with white text. Hover and active darken to Deep Tinta.
- **Outline (default secondary):** a teal stroke and teal text on a transparent ground; hover fills with Teal Wash. Neutral outline buttons use a garis stroke and ink text, with Tinted Sheet on hover.
- **Danger:** a red stroke and red text, filled red with white text on hover. When disabled it falls back to muted ink and a garis stroke at full opacity.
- **Link button:** teal, weight 600, 1px underline, at least 44px tall. Used for in-text actions such as "Rapikan", "Laporan lengkap" and "Ekspor PDF bulan ini".

### Chips
- **Category chip (input):** a 22px pill, 44px tall, with a 1.5px garis stroke on white. The icon takes the user's category colour. On hover the border turns that colour. When selected (aria-pressed) it gets a 2px border in the category colour, a 16% category tint and weight 600.
- **Period filter chip:** a 40px pill with a garis stroke. Hover turns it teal. The active chip is filled teal with white text.
- **Read-only category tag:** a 26px colour medallion with a white glyph, followed by the name in ink.

### Cards / Containers
- **Corner Style:** 6px.
- **Background:** Sheet White on kertas.
- **Shadow Strategy:** none (The Flat Paper Rule).
- **Border:** 1px garis.
- **Internal Padding:** 18px 20px 4px for the header and 14px 20px 20px for the body (16px on phone). The Catat cepat card has 18px all round, with "Scan struk" as a 44px teal-outlined button in its top-right corner.

### Inputs / Fields
- **Style:** at least 46px tall, 1.5px garis stroke, 4px corners, white fill, 10px 12px padding, 1rem text. Placeholders use muted ink at full opacity. Labels sit above in teal, 0.9rem 600. Optional fields add a muted "opsional" at weight 400.
- **Focus:** the border turns teal, with a 3px Teal Wash halo.
- **Type toggle (Pengeluaran | Pemasukan):** a two-segment grid with a 1.5px teal frame and a teal divider. The active segment is filled teal, or green for Pemasukan. In dark mode the active segment is light teal with dark text.
- **Date button:** in the enhanced form, the native date input is laid transparently over a 52px teal-outlined button that shows a calendar icon and "Hari ini" or the chosen date. Tapping opens the platform date picker.

### Navigation
- **Sidebar (desktop):** teal and 240px wide. Links are 46px tall with 4px corners, in shell mist; hover gives a 10% white wash. The active link is a white tab with teal text at weight 600.
- **Tab bar (phone, 768px and below):** white with a 1px garis top rule, five equal slots, and 0.8rem labels under 1.2rem icons in muted ink. The active slot is teal at weight 700. The centre slot is the 58px magenta + button, raised 26px. It opens the add form as a bottom sheet (max 88dvh, with a grip and a close button) over a dark teal scrim.

### Rp Box (signature)
The amount field, reused on the transaction form and for Saldo Akhir in Laporan. A 2px teal frame with 4px corners, at least 60px tall, encloses a solid teal "Rp" cell (Semi Condensed 600, 1.25rem, white) beside a transparent field over the hatch, where the figure is set in the Amount style. On focus-within the whole box takes the meterai focus outline. In dark mode the Rp cell is light teal (dark-brand) with dark text. Below the box, a small muted "Terbilang" label sits over the amount in words, written in teal on a dotted garis rule and showing "—" while empty.

### Tercatat Stamp (signature)
After a save, Beranda shows a white 6px card holding a stamp: "Tercatat" in Stamp type, meterai coloured, inside a 2.5px meterai frame with 4px corners, rotated −4°. It lands with a 0.5s scale-and-blur press (cubic-bezier(0.16, 1, 0.3, 1)). Beside it, the entry is repeated as "keterangan, Rp X, hari ini." It stays until the next page load, and so do error alerts. Only success and info flashes fade out on their own.

### History Row
A row at least 60px tall: a 38px category medallion, the description (1rem 500, ellipsis) over the category name (meta), and a right-aligned amount in weight 600. The amount is signed "+" in green for income and "−" in ink for expenses. Rows are grouped under a day header ("Hari ini", "Kemarin", "14 Desember") carrying the day's total, ruled at 1.5px garis. Hover sweeps a Teal Wash gradient from the left. In Transaksi, a 20px teal checkbox leads each row, and a checked row is filled with Teal Wash.

## Do's and Don'ts

### Do:
- **Do** reach every colour through the custom properties (`--shell`, `--brand`, `--meterai`, `--income`, `--text`, `--border` …) so light and dark mode both work.
- **Do** write every rupiah figure with the Rp box or `rupiah()` formatting: "Rp", a non-breaking space, dot thousands, tabular figures.
- **Do** read an entered amount back as terbilang wherever a number is typed.
- **Do** keep Simpan and the date button on one row, with category chips scrolling sideways on phone, so the commit action stays in the first viewport.
- **Do** keep tap targets at least 44px, and give focus the 2.5px meterai outline (white on the teal shell).
- **Do** let `prefers-reduced-motion` remove every transition and animation, including the stamp.

### Don't:
- **Don't** use meterai magenta for anything except Simpan, the + button, the Tercatat stamp and the focus outline.
- **Don't** colour expenses red. Red is for destructive actions and errors.
- **Don't** recolour, normalise or tint-shift a user's category colour, or set text in it.
- **Don't** add shadows to cards, lists or forms. Shadows belong only to the auth card, the + button and the bottom sheet.
- **Don't** animate figures (no count-up on the balance or totals). Numbers appear at their final value.
- **Don't** auto-dismiss the Tercatat stamp or error alerts.
- **Don't** fade placeholders or secondary text below full muted ink.
