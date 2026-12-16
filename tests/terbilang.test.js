const test = require("node:test")
const assert = require("node:assert/strict")
const { terbilangRupiah } = require("../script.js")

test("terbilang rupiah seperti di kuitansi", () => {
  const kasus = {
    0: "nol rupiah",
    1: "satu rupiah",
    11: "sebelas rupiah",
    12: "dua belas rupiah",
    20: "dua puluh rupiah",
    100: "seratus rupiah",
    115: "seratus lima belas rupiah",
    250: "dua ratus lima puluh rupiah",
    1000: "seribu rupiah",
    1500: "seribu lima ratus rupiah",
    25000: "dua puluh lima ribu rupiah",
    101000: "seratus satu ribu rupiah",
    1000000: "satu juta rupiah",
    2750000: "dua juta tujuh ratus lima puluh ribu rupiah",
    1000000000: "satu miliar rupiah",
    3000000000000: "tiga triliun rupiah",
  }
  for (const [n, kata] of Object.entries(kasus)) assert.equal(terbilangRupiah(n), kata, n)
  assert.equal(terbilangRupiah(-5000), "minus lima ribu rupiah")
  assert.equal(terbilangRupiah("abc"), "")
})
