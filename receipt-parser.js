/*
 * Mencari total belanja dari baris hasil baca struk. Terpisah dari mesin baca agar aturannya bisa diuji.
 *
 * Masuk : [{ text, score, height }] dari atas ke bawah; score 0-1 = keyakinan mesin baca, height = tinggi huruf.
 * Keluar: { amount, certain, candidates: [{ amount, derived, evidence }] }, paling mungkin lebih dulu.
 *         amount null bila tidak ada petunjuk; certain hanya bila label total terbaca jelas atau cocok dengan
 *         hitungan; derived = bukan dari label total; evidence = alasannya, boleh kosong.
 *
 * Hasilnya hanya mengisi draf. Pengguna selalu memeriksa dan menekan Simpan sendiri.
 */
;(function (root, factory) {
  if (typeof module === "object" && module.exports) module.exports = factory()
  else root.ReceiptParser = factory()
})(typeof globalThis !== "undefined" ? globalThis : this, function () {
  // Batas kolom jumlah pada form transaksi.
  const MAX_AMOUNT = 9999999999999

  /* ---------- Huruf dan angka ---------- */

  const LETTER_FOR = { 0: "O", 1: "I", "|": "I", "!": "I", "[": "I", "]": "I", 4: "A", 5: "S", 6: "G", 8: "B" }
  const DIGIT_FOR = { O: 0, o: 0, D: 0, Q: 0, l: 1, I: 1, i: 1, Z: 2, z: 2, S: 5, s: 5, b: 6, G: 6, B: 8, g: 9, q: 9 }

  // Huruf besar saja. L ikut menjadi I karena 1, l, I, dan | paling sering tertukar.
  function normalize(label) {
    return label.toUpperCase().replace(/[0-9|![\]]/g, (sign) => LETTER_FOR[sign] || "").replace(/[^A-Z]/g, "").replace(/L/g, "I")
  }

  // Berapa huruf/angka yang harus diganti, ditambah, atau dibuang agar a menjadi b.
  function distance(a, b) {
    const row = Array.from({ length: b.length + 1 }, (_, index) => index)
    for (let i = 1; i <= a.length; i++) {
      let diagonal = row[0]
      row[0] = i
      for (let j = 1; j <= b.length; j++) {
        const above = row[j]
        row[j] = Math.min(above + 1, row[j - 1] + 1, diagonal + (a[i - 1] === b[j - 1] ? 0 : 1))
        diagonal = above
      }
    }
    return row[b.length]
  }

  /* ---------- Label ---------- */

  // Jenis baris, bobot, dan labelnya. Salah baca satu-dua huruf tidak perlu didaftarkan (lihat similarity).
  // Bobot total lebih besar = lebih mungkin jumlah akhir yang dibayar.
  const LABELS = [
    ["total", 5, "GRAND TOTAL, GRAND TOTAL BAYAR, GRAND TOTAL PEMBAYARAN, TOTAL AKHIR, TOTAL BAYAR, TOTAL PEMBAYARAN, TOTAL TAGIHAN, TOTAL HARUS DIBAYAR, TOTAL YANG HARUS DIBAYAR, JUMLAH BAYAR, JUMLAH PEMBAYARAN, JUMLAH TAGIHAN, JUMLAH HARUS DIBAYAR, JUMLAH YANG HARUS DIBAYAR, JML BAYAR, JML PEMBAYARAN, JML TAGIHAN, JML HARUS DIBAYAR, TTL BAYAR, HARUS DIBAYAR, YANG HARUS DIBAYAR, FINAL TOTAL, TOTAL DUE, AMOUNT DUE, TOTAL AMOUNT DUE, AMOUNT PAYABLE, TOTAL PAYABLE, TOTAL AMOUNT PAYABLE, PAYABLE AMOUNT, TOTAL TO PAY, TOTAL SETELAH DISKON, TOTAL SETELAH PAJAK, TOTAL TERMASUK PAJAK, TOTAL TERMASUK PPN, TOTAL AFTER DISCOUNT, TOTAL AFTER TAX, TOTAL INCL TAX, TOTAL INCL PPN"],
    ["total", 4, "TOTAL, TOTAL BELANJA, TOTAL PEMBELIAN, TOTAL PENJUALAN, TOTAL JUAL, TOTAL TRANSAKSI, JUMLAH BELANJA, JUMLAH PEMBELIAN, JUMLAH TRANSAKSI, NILAI TRANSAKSI, JML BELANJA, TTL BELANJA, JUMLAH RUPIAH, JML RUPIAH, TOTAL RUPIAH, TOTAL AMOUNT, TOTAL SALES, BILL TOTAL, TOTAL BILL, INVOICE TOTAL, TOTAL INVOICE, DINE IN TOTAL, EAT IN TOTAL, TAKE AWAY TOTAL, TAKE OUT TOTAL"],
    ["total", 3, "TTL, TL, DUE, TOTAL HARGA, JUMLAH HARGA, JML HARGA, TOTAL BERSIH, JUMLAH BERSIH, NET TOTAL, NETT TOTAL, TOTAL NET, TOTAL NETT, TOTAL NETO, TOTAL NETTO"],
    ["total", 2, "JUMLAH, JML, DU, NET SALES, NOMINAL, TARIF, TARIF PARKIR, TARIF TOL, BIAYA PARKIR"],
    ["other", 0, "TOTAL ITEM, TOTAL ITEMS, TOTAL BARANG, TOTAL PCS, TOTAL QTY, TOTAL QUANTITY, JUMLAH ITEM, JUMLAH BARANG, JML ITEM, JML BARANG, TOTAL LITER, JUMLAH LITER, JML LITER, TOTAL DISC, TOTAL DISCOUNT, TOTAL DISKON, GRAND TOTAL DISKON, DISCOUNT TOTAL, TOTAL HEMAT, TOTAL SAVING, TOTAL SAVINGS, TOTAL PAJAK, TOTAL TAX, TOTAL PPN, TOTAL SERVICE, TOTAL POIN, TOTAL POINT, TOTAL POINTS"],
    ["subtotal", 0, "SUBTOTAL, SUBTTL, SUBTL, ST, HARGA JUAL, TOTAL SEBELUM DISKON, TOTAL SEBELUM PAJAK, TOTAL BEFORE DISCOUNT, TOTAL BEFORE TAX"],
    ["cash", 0, "CASH, CA, TUNAI, BAYAR, BAYAR CASH, BAYAR TUNAI, PAY CASH, CASH PAYMENT, CASH IDR, UANG BAYAR, UANG TUNAI, TENDER, TENDERED, CASH TENDERED, CATEND, PAID, AMOUNT PAID, TOTAL PAID, DIBAYAR, TOTAL DIBAYAR, TOTAL TUNAI, TOTAL CASH"],
    ["change", 0, "CHANGE, CHANGED, CHANGE DUE, KEMBALI, KEMBALIAN, UANG KEMBALI, TOTAL KEMBALI, TOTAL KEMBALIAN, CG"],
    ["card", 0, "CARD, CREDIT CARD, DEBIT CARD, DEBET CARD, CARD PAYMENT, BAYAR CREDIT CARD, PAYMENT, DEBIT, DEBET, KREDIT, KARTU, KARTU DEBIT, KARTU KREDIT, VISA, MASTER, MASTERCARD, VISA MASTER, QRIS, GOPAY, OVO, DANA, SHOPEEPAY, LINKAJA, TRANSFER, NON TUNAI"],
    ["discount", 0, "DISCOUNT, DISCOUNT PRICE, DISKON, DISC, POTONGAN, HEMAT, ANDA HEMAT, VOUCHER"],
    ["extra", 0, "TAX, PAJAK, PPN, PB, PBI, PBJT, VAT, SERVICE, SERVICE CHARGE, SERVICE CHRG, SVC CHG, SRV CH, BIAYA LAYANAN, BIAYA SERVIS, PAJAK RESTO, RESTAURANT TAX, ROUNDING, PEMBULATAN"],
  ].flatMap(([kind, weight, labels]) => labels.split(", ").map((label) => ({ kind, weight, text: normalize(label) })))
  const TOTAL = normalize("TOTAL")

  // Kata yang mengubah arti TOTAL di belakangnya, sehingga tidak boleh dibuang dari label.
  // Pola kedua menangkap SUB yang salah baca, misalnya "8UE TOTAL".
  const QUALIFIER = /^(?:NET|ITEM|DISC|DISCOUNT|DISKON|TAX|PAJAK|PPN|QTY|HEMAT|POIN|POINT|SUBT|.U.|S.B|SU|UB)$/

  // 1 = persis. Toleransi satu kesalahan per empat huruf; label pendek harus persis agar BAYAM bukan BAYAR.
  function similarity(label, target) {
    if (label === target) return 1
    if ((target.length < 6 && target !== TOTAL) || Math.abs(label.length - target.length) > 2) return 0
    const errors = distance(label, target)
    return errors <= Math.floor(target.length / 4) ? 1 - errors / Math.max(label.length, target.length) : 0
  }

  function classify(words) {
    const versions = [[normalize(words.join("")), 0]]
    // "** GRAND TOTAL" atau "f9 TOTAL": coba juga tanpa kata-kata di depannya.
    for (let skip = 1; skip < Math.min(words.length, 5) && !QUALIFIER.test(normalize(words[skip - 1])); skip++) {
      const rest = normalize(words.slice(skip).join(""))
      if (rest.length >= 3) versions.push([rest, 0.1])
    }
    let best = { kind: null, weight: 0, score: 0 }
    for (const [text, penalty] of versions) {
      for (const label of LABELS) {
        const score = similarity(text, label.text) - penalty
        if (score >= 0.68 && score > best.score) best = { kind: label.kind, weight: label.weight, score }
      }
    }
    return best
  }

  /* ---------- Nominal ---------- */

  // "Rp" kadang terbaca "R:" atau "R0".
  const CURRENCY = /^\W*(?:idr|r[p0o:;.,]?)(?=\W*\d)/i
  // "2x", "600ML", "0.5kg": banyaknya dan takaran, bukan rupiah.
  const QUANTITY = /^\W*(?:\d{1,4}|\d{1,2}[.,]\d{1,2})(?:[xz]|k?g|gr|ml|l|ltr?|[cm]m|pcs)\W*$/i

  // Satu kata menjadi nominal, atau null bila bukan angka.
  // value null = angkanya rusak atau terpotong; digits tetap disimpan untuk dicocokkan dengan hitungan.
  // repaired = memuat huruf yang ditebak sebagai angka, jadi tidak pernah dianggap terbaca jelas.
  function readAmount(word) {
    if (/%/.test(word) || QUANTITY.test(word)) return null
    const raw = word.replace(CURRENCY, "").replace(/^\W+/, "").replace(/(?:[.,]-|\W)+$/, "").replace(/([.,]\d{3})[a-z]{1,2}$/i, "$1")
    const count = raw.replace(/\D/g, "").length
    const letters = raw.replace(/[\d\W]/g, "")
    if (!count || letters.length >= count || /[^OoDQlIiZzSsbGBgq]/.test(letters)) return null
    const text = raw.replace(/[a-z]/gi, (letter) => DIGIT_FOR[letter])
    // Sen dibuang: form memakai rupiah bulat. "53,00" bukan 53 rupiah, melainkan 53.000 yang terpotong.
    const whole = text.replace(/^(\d{4,}|\d{1,3}(?:[.,]\d{3})+)[.,]\d{2}$/, "$1")
    const digits = whole.replace(/\D/g, "")
    const amount = { value: null, digits, missing: 0, grouped: false, repaired: letters !== "", negative: /^\W*-/.test(word) || /\d-$/.test(word) }
    const zeroFirst = /^0\d/.test(whole)
    // Angka panjang tanpa titik biasanya kode barang, kecuali berakhiran 00.
    if (/^(?:\d{1,7}|\d{6}00)$/.test(whole) && !zeroFirst) amount.value = Number(whole)
    else if (/^\d{1,7}(?:[.,:'-]\d{3})+$/.test(whole) && !zeroFirst) Object.assign(amount, { value: Number(digits), grouped: true })
    else if (/^\d{1,3}(?:[.,]\d{3})*[.,]\d{1,2}$/.test(whole) && !zeroFirst) amount.missing = 3 - whole.match(/\d+$/)[0].length
    else if (!/\d\W?[.,]\d{3}$/.test(text)) return null
    return amount.value > MAX_AMOUNT ? null : amount
  }

  /* ---------- Baris menjadi pasangan label dan nominal ---------- */

  function joinNumbers(text) {
    return text
      .replace(/\S+/g, (word) => (/\d.*\d/.test(word) && /^[\W\dOoDQ]+$/.test(word) ? word.replace(/[OoDQ]/g, "0") : word))
      .replace(/(\d)\s+%/g, "$1%")
      // "Change:10,000" dan "TOTAL75.000" adalah label yang menempel pada angkanya.
      .replace(/([a-z][^\s:;=]*[:;=])(?=\S*\d)/gi, "$1 ")
      .replace(/([a-z]{3,})(?=\d{1,3}[.,]\d{3})/gi, "$1 ")
      // "54  ,000", "101.  640", "42 . 900, 00", dan "57.,900" adalah satu angka yang terpecah.
      .replace(/(\d)\s*([.,])[.,]?\s*(?=(?:\d{3}|00)(?!\d))/g, "$1$2")
      .replace(/(^|[^\d.,]\s*)(\d{1,3})\s{1,2}(\d{3})(?=(?:[.,]00)?\s*$)/, "$1$2.$3")
  }

  // "Pay Cash 50,000  Change: 10,000" memuat dua pasangan; baris tanpa angka tetap dicatat labelnya.
  function parseLines(lines) {
    const pairs = []
    let prefix = ""
    lines.forEach((line, index) => {
      // "SUB" sendirian adalah awal "SUB TOTAL" yang terpotong ke baris berikutnya.
      if (normalize(line.text) === "SUB") {
        prefix = "SUB "
        return
      }
      const words = joinNumbers(prefix + line.text)
        // Keterangan dalam kurung dan "QTY 3" bukan bagian label; "(5.000)" tetap nominal.
        .replace(/\((?![\s\d.,]*\))[^)]*\)?/g, " ").replace(/\bqty\W*\d{1,3}(?![\d.,])/gi, " ")
        .split(/\s+/).filter(Boolean)
      prefix = ""
      let label = []
      let heading = []
      let found = false
      words.forEach((word, position) => {
        const amount = readAmount(word)
        const next = words[position + 1] || ""
        if (!amount) {
          if (/[a-z]/i.test(word) && !/^\W*(?:rp|idr|anda|x?\d+x?)\W*$/i.test(word)) label.push(word)
          return
        }
        // "TOTAL 3 ITEM 60.000": 3 adalah jumlah barang, bukan nominal.
        if (amount.value < 100 && /^(?:items?|pcs|brg|barang|buah)\b/i.test(next)) {
          words[position + 1] = ""
          return
        }
        // "PB 1 Resto" dan "T 1 tal": satu angka di tengah label adalah bagian label.
        if (/^\d$/.test(word) && label.length && /[a-z]/i.test(next)) {
          label.push(word)
          return
        }
        if (normalize(label.join("")).length < 2) label = heading
        // Angka hasil sambungan bisa kehilangan digit di celahnya: "1  ,500" ternyata 17,500.
        if (!line.text.includes(word)) amount.repaired = true
        pairs.push({ index, line, words: label, label: classify(label), amount })
        heading = label
        label = []
        found = true
      })
      if (!found) pairs.push({ index, line, words: label, label: classify(label), amount: null })
    })
    return pairs
  }

  /* ---------- Arti tiap pasangan ---------- */

  const sum = (facts) => facts.reduce((total, fact) => total + fact.value, 0)

  // Angka terpotong "53,00" dilengkapi dari angka lain yang awalannya sama, atau dari nol di belakangnya.
  function complete(amount, printed) {
    const length = amount.digits.length + amount.missing
    const matches = [...printed.keys()].filter((value) => String(value).length === length && String(value).startsWith(amount.digits))
    if (matches.length) return matches.sort((a, b) => printed.get(b) - printed.get(a))[0]
    return /0$/.test(amount.digits) ? Number(amount.digits + "0".repeat(amount.missing)) : null
  }

  function readFacts(pairs, lines, printed) {
    const facts = { total: [], cash: [], change: [], card: [], subtotal: [], discount: [], extra: [] }
    const heights = lines.map((line) => line.height || 1).sort((a, b) => a - b)
    const usualHeight = heights[heights.length >> 1]
    const taken = new Set()
    // Bobot label total tertinggi yang angkanya tidak terbaca; total lain yang lebih lemah jadi meragukan.
    let unread = 0
    // Struk pengembalian barang: hitungannya bukan belanja.
    let refund = lines.some((line) => /^(?:REFUND|RETUR|RETURN|VOID)$/.test(normalize(line.text)))
    pairs.forEach((pair, position) => {
      const { kind, weight, score } = pair.label
      if (!kind) return
      // Nominal boleh sendirian di baris sesudah atau sebelum labelnya, asal belum menjadi milik label lain.
      const source = pair.amount ? pair : [pairs[position + 1], pairs[position - 1]].find((other) => other && other.amount && !taken.has(other) && normalize(other.words.join("")).length < 3)
      const amount = source && source.amount
      const value = !source ? null : amount.missing ? complete(amount, printed) : amount.value
      if (source) taken.add(source)
      if (kind === "total" && value === null) unread = Math.max(unread, weight)
      if (!source || kind === "other") return
      if (amount.negative && (kind === "total" || kind === "cash" || kind === "change")) {
        refund = true
      } else if (kind === "total") {
        if (value !== null && value < 100) return
        const larger = (pair.line.height || 1) > usualHeight * 1.35
        facts.total.push({
          value, digits: amount.digits, index: pair.index, weight, cut: amount.missing > 0,
          broken: value === null || amount.repaired || source.line.score < 0.8,
          // Terbaca jelas: label dan angkanya sebaris, utuh, dan mesin baca yakin.
          clarity: source === pair && !amount.repaired && score >= 0.85 ? pair.line.score : 0,
          score: weight + score + (larger ? 0.6 : 0) + (amount.grouped ? 0.5 : 0) + pair.index / lines.length * 0.5 + position * 0.001,
        })
      } else if (value !== null && !(pairs[position + 1] && pairs[position + 1].words === pair.words)) {
        // "PPN 10 45.000 4.500": tarif dan dasar pajaknya dilewati, yang dipakai nominal terakhir.
        facts[kind].push({ value: amount.negative ? -value : value, index: pair.index, name: pair.words.join(" ").replace(/[\s:;=.]+$/, "") })
      }
    })
    return { facts, taken, unread, refund }
  }

  /* ---------- Hitungan yang tercetak pada struk ---------- */

  const rupiah = (amount) => "Rp " + String(amount).replace(/\B(?=(\d{3})+(?!\d))/g, ".")
  const say = (fact) => `${fact.name} ${rupiah(Math.abs(fact.value))}`
  const isPaid = (facts, amount) => facts.cash.some((cash) => facts.change.some((change) => cash.value - change.value === amount))

  // Kumpulkan alasan tiap nominal. proof = hitungan yang cocok; sisanya hanya petunjuk, misalnya tunai
  // tanpa kembalian, yang boleh menjadi saran tetapi tidak boleh membetulkan angka di label total.
  function collectSupport(facts, payments, amounts, printed, taken) {
    const support = new Map()
    const add = (amount, weight, evidence, proof = true) => {
      if (!Number.isSafeInteger(amount) || amount < 100 || amount > MAX_AMOUNT) return
      const entry = support.get(amount) || { weight: 0, proof: 0, strongest: 0, evidence: "" }
      entry.weight += weight
      if (proof) entry.proof += weight
      if (weight > entry.strongest) Object.assign(entry, { strongest: weight, evidence })
      support.set(amount, entry)
    }

    for (const cash of facts.cash) {
      for (const change of facts.change) {
        const amount = cash.value - change.value
        add(amount, change.value === 0 ? 1.5 : printed.has(amount) ? 2.5 : 1, `${say(cash)} - ${say(change)} = ${rupiah(amount)}.`)
      }
      if (!facts.change.length && !facts.subtotal.some((subtotal) => subtotal.value < cash.value)) {
        add(cash.value, 0.9, `Sama dengan ${say(cash)}; kembaliannya tidak terbaca.`, false)
      }
    }
    if (!facts.cash.length) for (const card of facts.card) add(card.value, 1.5, `Sama dengan ${say(card)}.`)
    // Dibayar dengan beberapa cara: jumlah semuanya dikurangi kembalian, asal hasilnya tercetak.
    if (payments.length > 1) {
      const paid = sum(payments) - sum(facts.change.slice(0, 1))
      if (printed.has(paid)) add(paid, 1.5, `Jumlah semua pembayaran dikurangi kembalian = ${rupiah(paid)}.`)
    }

    for (const subtotal of facts.subtotal) {
      const after = (list) => list.filter((fact) => fact.index > subtotal.index)
      const extras = after(facts.extra)
      const discounts = after(facts.discount).map((fact) => ({ ...fact, value: -Math.abs(fact.value) }))
      // Diskon bisa sudah termasuk dalam subtotal, jadi coba biaya saja, diskon saja, lalu keduanya.
      const options = [extras, discounts, extras.length && discounts.length ? [...extras, ...discounts] : []].filter((list) => sum(list))
      let matched = false
      options.forEach((list, option) => {
        const amount = subtotal.value + sum(list)
        const reason = `${say(subtotal)}${list.map((fact) => ` ${fact.value < 0 ? "-" : "+"} ${say(fact)}`).join("")} = ${rupiah(amount)}`
        // Selisih kecil = pembulatan; yang dipakai tetap angka yang tercetak.
        for (const value of printed.keys()) {
          const gap = Math.abs(value - amount)
          if (value === subtotal.value || (gap > Math.max(2, amount * 0.0002) && !(gap < 100 && value % 100 === 0))) continue
          add(value, 2, `${reason}${gap ? `, dibulatkan menjadi ${rupiah(value)}` : ""}.`)
          matched = true
        }
        // Dua hitungan terpisah yang hasilnya persis sama lebih kuat daripada satu angka yang terbaca jelas.
        if (!printed.has(amount) && isPaid(facts, amount)) add(amount, 2, `${reason}.`)
        else if (!matched && option === options.length - 1) add(amount, 1, `${reason}. Periksa apakah seluruh biaya sudah terbaca.`, false)
      })
      add(subtotal.value, options.length ? 0.1 : 0.6, `Sama dengan ${say(subtotal)}; pajak atau biaya lain mungkin belum termasuk.`, false)
    }

    // Jumlah beberapa angka berurutan, atau selisih dua angka, yang hasilnya tercetak tepat sesudahnya.
    // Angka lain di baris yang sama berarti "2 x 7.000 14.000", bukan penjumlahan ke bawah.
    amounts.forEach(({ value, index }, position) => {
      if (value < 1000 || !position || amounts[position - 1].index === index) return
      let total = 0
      for (let back = 1; back <= 5 && back <= position; back++) {
        const earlier = amounts[position - back]
        total += earlier.value
        if (back >= 2 && Math.abs(total - value) <= 1 && index - earlier.index <= back + 2) {
          add(value, 1.2, `Sama dengan jumlah ${back} angka di atasnya.`)
          break
        }
      }
      const [first, second] = [amounts[position - 2], amounts[position - 1]]
      if (first && first.value - second.value === value && index - first.index <= 3) add(value, 1.2, "Sama dengan selisih dua angka di atasnya.")
    })

    // Harga satuan dan jumlahnya sering sama, jadi angka berulang hanya berarti bila terbesar atau sudah didukung.
    const largest = Math.max(...printed.keys())
    printed.forEach((times, value) => {
      if (times > 1 && (value === largest || support.has(value))) add(value, Math.min(1, 0.35 * (times - 1)), `Angka ini tercetak ${times} kali.`, false)
    })
    // Karcis parkir dan nota kecil kadang hanya memuat satu nominal tanpa label yang dikenal.
    if (!support.size && printed.size === 1 && amounts[0].grouped && !taken.has(amounts[0].pair)) add(amounts[0].value, 0.3, "Satu-satunya nominal yang terbaca.", false)
    return support
  }

  /* ---------- Memilih total ---------- */

  function findTotal(lines) {
    const pairs = parseLines(lines)
    const amounts = pairs.filter((pair) => pair.amount && pair.amount.value >= 100)
      .map((pair) => ({ pair, value: pair.amount.value, index: pair.index, grouped: pair.amount.grouped }))
    const printed = new Map()
    amounts.forEach(({ value }) => printed.set(value, (printed.get(value) || 0) + 1))
    const { facts, taken, unread, refund } = readFacts(pairs, lines, printed)
    // Voucher yang tercetak sesudah total adalah cara bayar, bukan potongan harga.
    const lastTotal = facts.total.length ? facts.total[facts.total.length - 1].index : Infinity
    const payments = [...facts.cash, ...facts.card, ...facts.discount.filter((fact) => fact.index > lastTotal)]
    const support = refund ? new Map() : collectSupport(facts, payments, amounts, printed, taken)
    const backing = (amount) => support.get(amount) || { weight: 0, proof: 0, evidence: "" }

    const ranked = new Map()
    const offer = (option) => {
      const previous = ranked.get(option.amount)
      if (!previous || previous.score < option.score) ranked.set(option.amount, option)
    }
    for (const { value, digits, index, weight, cut, broken, clarity, score } of facts.total) {
      const own = backing(value).weight
      // Total yang meleset satu angka dari hitungan struk ("6.000" padahal tunai 60.000, kembali 0) dibetulkan.
      // Makin jelas angkanya terbaca, makin kuat hitungan yang diperlukan; angka rusak cukup dengan petunjuk.
      // Angka yang tercetak dua kali tidak mungkin salah baca dengan cara yang sama.
      const strength = (amount) => broken ? backing(amount).weight : backing(amount).proof
      const needed = broken ? 0.9 : clarity >= 0.95 ? 2.5 : 1
      const similar = own || printed.get(value) > 1 ? [] : [...support.keys()].filter((amount) => backing(amount).weight >= 0.9 && distance(digits, String(amount)) === 1)
      const [better] = similar.filter((amount) => strength(amount) >= needed).sort((a, b) => strength(b) - strength(a))
      if (better) offer({ amount: better, score: score + backing(better).weight, derived: true })
      if (value === null) continue
      // "8.00" yang dilengkapi dengan nol hanya tebakan; kalah oleh tunai dikurangi kembalian.
      const guess = cut && !own && [...support.keys()].some((amount) => isPaid(facts, amount))
      offer({ amount: value, line: index, score: guess ? 1 : score + own, derived: false, clarity: similar.length ? 0 : clarity, sure: !cut && weight >= unread })
    }
    // Total biasanya di bagian bawah, sesudah rincian barang dan subtotal.
    const place = new Map(amounts.map(({ value, index }) => [value, index / lines.length * 0.5]))
    support.forEach(({ weight }, amount) => {
      if (!ranked.has(amount)) offer({ amount, score: weight + 1 + (place.get(amount) || 0), derived: true })
    })

    // Baris tempat nominal itu tercetak, untuk ditandai pada foto; hasil hitungan bisa tidak tercetak di mana pun.
    const printedAt = new Map(amounts.map(({ value, index }) => [value, index]))
    const order = [...ranked.values()].sort((a, b) => b.score - a.score).slice(0, 4)
    if (!order.length) return { amount: null, certain: false, candidates: [] }
    const [first, second] = order
    const { weight, proof } = backing(first.amount)
    const lead = first.score - (second ? second.score : 0)
    // Uangnya kurang dari total, atau kembaliannya tidak cocok: salah satu angkanya pasti salah baca.
    const received = sum(payments)
    const mismatch = facts.cash.length > 0 && (received < first.amount
      || (payments.length === 1 && facts.change.length === 1 && Math.abs(received - facts.change[0].value - first.amount) >= 100))
    return {
      amount: first.amount,
      certain: lead >= 0.8 && !mismatch && (first.derived ? proof >= 3 : first.sure && (weight >= 1 || (first.clarity >= 0.93 && lead > 1.5))),
      candidates: order.map(({ amount, derived, line }) => ({ amount, derived, evidence: backing(amount).evidence, line: line ?? printedAt.get(amount) ?? null })),
    }
  }

  return { findTotal }
})
