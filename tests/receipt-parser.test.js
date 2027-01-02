const test = require("node:test")
const assert = require("node:assert/strict")
const fs = require("node:fs")
const path = require("node:path")
const { findTotal } = require("../receipt-parser.js")

const fixture = (name) => fs.readFileSync(path.join(__dirname, "fixtures", name), "utf8")
// Teks menjadi baris hasil mesin baca yang yakin, kecuali score disebut lain.
const read = (text, score = 0.97) => findTotal(text.split(/\r?\n/).map((line) => ({ text: line.trim(), score, height: 20 })))

function assertCertain(text, amount) {
  const result = read(text)
  assert.deepEqual([result.amount, result.certain], [amount, true], `${text}\n${JSON.stringify(result)}`)
}
function assertSuggestion(text, amount, evidence = /^/) {
  const result = read(text)
  assert.deepEqual([result.amount, result.certain], [amount, false], `${text}\n${JSON.stringify(result)}`)
  assert.match(result.candidates[0].evidence, evidence)
}
function assertNothing(text) {
  assert.deepEqual(read(text), { amount: null, certain: false, candidates: [] }, text)
}

for (const block of fixture("struk-indonesia.txt").split(/^## /m).slice(1)) {
  const [title, ...lines] = block.trim().split(/\r?\n/)
  const [name, amount, certainty] = title.split(" | ")
  test(`struk ${name}: ${amount}, ${certainty}`, () => {
    const check = certainty === "pasti" ? assertCertain : assertSuggestion
    check(lines.join("\n"), Number(amount.replace(/\D/g, "")))
  })
}

test("nominal rupiah dibaca dalam berbagai penulisan; sen dibuang, bukan dikalikan", () => {
  for (const amount of ["75.000", "75,000", "75000", "75.000,00", "75,000.00", "75000.00", "75.000,50", "Rp 75.000", "Rp. 75.000", "Rp75.000,-", "75,000.-", "1 75.000"]) {
    assertCertain(`TOTAL ${amount}`, 75000)
  }
  assertCertain("GRANDTOTAL:75000", 75000)
  assertCertain("TOTA1:Rp75000", 75000)
  assertCertain("TOTAL75.000", 75000)
  assertCertain("TOTAL 1.275.000,00", 1275000)
  assertCertain("TOTAL 9.999.999.999.999", 9999999999999)
  assertCertain("TOTAL 500", 500)
  for (const amount of ["", "0", "50", "-75000", "-75.000", "Rp -75.000", "12.34.500", "9999999999999", "10000000000000", "75 00", "42 90 0. 00", "Rp ABC", "10%"]) assertNothing(`TOTAL ${amount}`)
})

test("angka yang terpecah spasi atau memuat huruf disambung, tetapi hanya menjadi saran", () => {
  for (const amount of ["42900. 00", "42900 .00", "42900 . 00", "42 . 900, 00", "42, 900. 00", "Rp 42. 900", "42 900. 00", "42.9OO", "4Z.900"]) {
    assertSuggestion(`TOTAL ${amount}`, 42900)
  }
  assertSuggestion("Grand T1tal 248.32S", 248325)
})

test("angka terpotong dilengkapi dari angka lain di struk dan tetap berupa saran", () => {
  assertSuggestion("NASI 53.500\nTOTAL 53,50", 53500)
  assertSuggestion("TOTAL 53,00", 53000)
  assertNothing("TOTAL 53,25")
})

test("total dipilih, bukan subtotal, tunai, kembalian, atau harga barang", () => {
  assertCertain("SUSU 2 x 25.000 50.000\nROTI 1 x 20.000 20.000\nSUB TOTAL 70.000\nPPN 5.000\nTOTAL 75.000\nTUNAI 100.000\nKEMBALI 25.000", 75000)
  assertCertain("TOTAL HARGA 80.000\nDISKON 5.000\nGRAND TOTAL Rp 75.000,00", 75000)
  assertCertain("NET TOTAL 70.000\nPPN 5.000\nTOTAL AMOUNT DUE 75.000", 75000)
  assert.equal(read("TOTAL 75.000\nPEMBULATAN -50\nTOTAL BAYAR 74.950").amount, 74950)
  assert.equal(read("TOTAL BELANJA 80.000\nTOTAL 75.000").amount, 75000)
})

test("dua total yang berbeda menjadi saran dengan pilihan; total yang sama tetap satu", () => {
  for (const text of ["TOTAL 75.000\nTOTAL 80.000", "GRAND TOTAL 75.000\nTOTAL BAYAR 80.000"]) {
    assertSuggestion(text, 80000)
    assert.deepEqual(read(text).candidates.map(({ amount }) => amount), [80000, 75000])
  }
  assert.equal(read("TOTAL 75.000\nTOTAL 75.000,00").candidates.length, 1)
})

test("label total Indonesia, Inggris, dan singkatan dikenali, juga bila angkanya di baris berikut", () => {
  const labels = ["TOTAL", "TOTAL BAYAR", "TOTAL BELANJA", "TOTAL PEMBAYARAN", "TOTAL PEMBELIAN", "TOTAL PENJUALAN", "TOTAL AKHIR", "TOTAL TAGIHAN",
    "TOTAL HARUS DIBAYAR", "TOTAL YANG HARUS DIBAYAR", "TOTAL BERSIH", "TOTAL NETTO", "TOTAL HARGA", "GRAND TOTAL", "GRANDTOTAL", "GRAN TOTAL",
    "GRAND TOTAL BAYAR", "JUMLAH", "JUMLAH BAYAR", "JUMLAH BELANJA", "JUMLAH TAGIHAN", "JUMLAH HARUS DIBAYAR", "JUMLAH HARGA", "JML. BAYAR",
    "JML BELANJA", "TTL BAYAR", "HARUS DIBAYAR", "FINAL TOTAL", "NET TOTAL", "AMOUNT DUE", "TOTAL AMOUNT DUE", "AMOUNT PAYABLE", "TOTAL AMOUNT",
    "BILL TOTAL", "INVOICE TOTAL", "TOTAL (Rp)", "GRAND TOTAL (IDR)", "TOTAL 3 ITEM", "*** Grand Total ***", "grand-total", "T O T A L"]
  for (const label of labels) {
    assertCertain(`${label} : Rp 75.000`, 75000)
    assertSuggestion(`${label}\n75.000`, 75000)
  }
  assertSuggestion("GRAND\nTOTAL\nRp75.000", 75000)
  assertCertain("TOTAL YANG\nHARUS DIBAYAR 75.000", 75000)
})

test("label yang salah baca satu-dua huruf tetap dikenali", () => {
  for (const label of ["GR4ND T0TA1", "GRAND T0TAI", "GRANO TOTAL", "GRAND TITAL", "T0T4L", "TOTA|", "TOTA!", "| TOTAL |", "T0TAL 8AYAR", "JUM1AH HARU5 D1BAYAR", "TOTAL PEM8AYARAN"]) {
    assertCertain(`${label} 75.000`, 75000)
  }
})

test("jumlah barang, diskon, pajak, dan kembalian tidak pernah menjadi total", () => {
  for (const label of ["TOTAL ITEM", "TOTAL BARANG", "TOTAL PCS", "TOTAL QTY", "TOTAL DISKON", "GRAND TOTAL DISKON", "TOTAL HEMAT", "TOTAL PAJAK",
    "TOTAL PPN", "TOTAL SERVICE", "TOTAL DISKON\n", "T1TAL PPN", "DISKON", "PPN", "KEMBALI", "KEMBALIAN", "GRAND TOTAL\nKEMBALI", "TOTALITAS"]) {
    assertNothing(`${label} 100.000`)
  }
  assertNothing("SUSU 50.000\nROTI 25.000")
  assertNothing("")
})

test("tanpa total yang terbaca, angka lain hanya menjadi saran beserta alasannya", () => {
  for (const label of ["SUBTOTAL", "SUB TOTAL", "SUB-TOTAL", "SUBT0TA1", "SUB T1TAL", "SUB\nTOTAL", "SU8\nT0TAL"]) assertSuggestion(`${label} 70.000`, 70000, /pajak atau biaya lain/)
  for (const label of ["CASH", "TUNAI", "TOTAL TUNAI", "TOTAL DIBAYAR", "AMOUNT PAID"]) assertSuggestion(`${label} 100.000`, 100000, /kembaliannya tidak terbaca/)
  assertSuggestion("QRIS 52.000", 52000, /QRIS Rp 52\.000/)
  assertSuggestion("PARKIR MOTOR\nRP 2.000", 2000, /Satu-satunya nominal/)
})

test("tunai dikurangi kembalian menjadi saran bila totalnya tidak terbaca", () => {
  for (const [cash, change] of [["CASH", "CHANGE"], ["TUNAI", "KEMBALI"], ["BAYAR TUNAI", "KEMBALIAN"]]) {
    assertSuggestion(`${cash} 300.000\n${change} 51.675`, 248325, /Rp 300\.000 - .*Rp 51\.675 = Rp 248\.325/)
    assertSuggestion(`${cash}:\n300.000\n----------\n${change}\n51.675`, 248325)
  }
  for (const zero of ["0", "0.00", "0,00"]) assertSuggestion(`CASH 42.900\nCHANGE ${zero}`, 42900)
  assertNothing("CASH 300.000\nCHANGE 350.000")
})

test("subtotal, biaya, pajak, diskon, dan pembulatan dijumlahkan dengan tanda yang benar", () => {
  const sum = /Rp 215\.000 \+ .*Rp 10\.750 \+ .*Rp 22\.575 = Rp 248\.325/
  assertSuggestion("Subtota! 215 000\nService Charge (5%) 10.750\nPBJT (10%) 22.575\nGrand T 1 ta | . i 08.3", 248325, sum)
  assertSuggestion("SUB TOTAL\n215.000\nBIAYA LAYANAN\n10.750\nPAJAK\n22.575\nTOTAL ?", 248325, sum)
  for (const discount of ["5.000", "-5.000", "(5.000)"]) {
    assertSuggestion(`SUBTOTAL 100.000\nDISKON ${discount}\nPPN 10.000\nPEMBULATAN -50\nTOTAL ?`, 104950, /- PEMBULATAN Rp 50 - DISKON Rp 5\.000/)
  }
  assertSuggestion("SUBTOTAL 100.000\nDISCOUNT 5% 5.000\nROUNDING +50\nTOTAL ?", 95050)
})

test("angka total yang salah baca satu digit dibetulkan bila hitungan di struk membuktikannya", () => {
  const receipt = (total) => `SUBTOTAL 215.000\nSERVICE 10.750\nPBJT 22.575\nGRAND TOTAL ${total}\nCASH 300.000\nCHANGE 51.675`
  assertCertain(receipt("248.325"), 248325)
  for (const total of ["248.925", "24.325", "248.3Z5"]) {
    const result = read(receipt(total))
    assert.equal(result.amount, 248325, total)
    assert.match(result.candidates[0].evidence, /= Rp 248\.325\.$/)
  }
  assertSuggestion("TOTAL 24.32S\nCASH 300.000\nCHANGE 51.675", 248325, /Rp 300\.000 - .*Rp 51\.675 = Rp 248\.325/)
  // Tanpa bukti yang cukup, angka yang terbaca jelas tidak diutak-atik.
  assert.equal(read("SUBTOTAL 75.800\nTOTAL 75.000").amount, 75000)
})

test("petunjuk yang bertentangan atau bacaan yang kabur tidak pernah disebut pasti", () => {
  assertSuggestion("TOTAL 75.000\nTUNAI 50.000", 75000)
  assertSuggestion("TOTAL 54.000\nTUNAI 104.000\nKEMBALI 5.000", 54000)
  assertCertain("TOTAL 75.025\nTUNAI 100.000\nKEMBALI 24.900", 75025)
  assertSuggestion("TOTAL 52.636\nGRAND TOTAL ?", 52636)
  assert.equal(read("TOTAL 75.000", 0.6).certain, false)
  assert.equal(read("TOTAL 75.000", 0.6).amount, 75000)
})

test("struk pengembalian barang tidak dihitung sebagai belanja", () => {
  for (const text of ["REFUND\nCASH 300.000\nCHANGE 51.675", "RETUR\nSUBTOTAL 215.000", "TOTAL -248.325\nCASH 300.000\nCHANGE 51.675"]) assertNothing(text)
})

test("teks MINISO dari mesin baca lama tetap menghasilkan Rp 42.900", () => {
  assertCertain(fixture("miniso-ocr.txt"), 42900)
})

test("teks Ichiban yang rusak berat tidak pernah menjadi total pasti; yang terbaca utuh tepat", () => {
  assert.equal(read(fixture("ichiban-ocr.txt")).certain, false)
  assertCertain(`ICHIBAN SUSHI
    Yokohama Spicy
    1X  @48,000  48,000
    Chicken Katsu Toji Donburi
    2X  @39,000  78,000
    Katsu Roll
    1X  @37,000  37,000
    Hokkaido Chocolate Macchiato
    1X  @27,000  27,000
    Ice Tea
    1X  @25,000  25,000
    Subtotal :  215,000
    Service Charge :  10,750
    PBJT :  22,575
    Grand Total :  248,325
    CASH :  300,000
    Change :  51,675`, 248325)
})

test("baris asal nominal dikirim untuk ditandai pada foto; hasil hitungan yang tidak tercetak tidak punya baris", () => {
  const { candidates } = read("WARUNG CONTOH\nTOTAL 250.000\nCASH 300.000\nCHANGE 51.675")
  assert.deepEqual(candidates.map(({ amount, line }) => [amount, line]), [[250000, 1], [248325, null]])
})
