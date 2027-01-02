const test = require("node:test")
const assert = require("node:assert/strict")
const crypto = require("node:crypto")
const fs = require("node:fs")
const path = require("node:path")
const { FILES, rotate, findBoxes, decodeText, turnsToUpright, groupLines, beforeRotation } = require("../scan-worker.js")

const root = path.resolve(__dirname, "..")
const text = (file) => fs.readFileSync(path.join(root, file), "utf8")
const close = (actual, expected, tolerance, message) => assert.ok(Math.abs(actual - expected) <= tolerance, `${message}: ${actual}, seharusnya ${expected}`)

test("model di folder ocr cocok dengan ukuran di FILES, daftar akses, dan catatan asalnya", () => {
  for (const { url, bytes } of [FILES.detector, FILES.recognizer]) {
    const data = fs.readFileSync(path.join(root, url))
    assert.equal(data.length, bytes, url)
    assert.ok(text("api/index.php").includes(`'${url}'`), `${url} belum ada di api/index.php`)
    assert.ok(text("ocr/README.md").includes(crypto.createHash("sha256").update(data).digest("hex")), `SHA-256 ${url} berbeda dari ocr/README.md`)
  }
  for (const { url, sha256 } of [FILES.runtime, FILES.wasm]) {
    assert.match(url, /@\d+\.\d+\.\d+\//, "Versi berkas CDN harus dikunci")
    assert.equal(Buffer.from(sha256, "base64").length, 32)
  }
})

test("foto diputar searah jarum jam tanpa kehilangan piksel", () => {
  // Gambar 3 x 2 bernomor 1-6; tiap nomor mengisi keempat kanal warnanya.
  const image = { width: 3, height: 2, data: new Uint8ClampedArray([1, 2, 3, 4, 5, 6].flatMap((value) => [value, value, value, value])) }
  const numbers = ({ data }) => Array.from(data).filter((_, index) => index % 4 === 0)
  const expected = { 1: [2, 3, [4, 1, 5, 2, 6, 3]], 2: [3, 2, [6, 5, 4, 3, 2, 1]], 3: [2, 3, [3, 6, 2, 5, 1, 4]] }
  for (const [turns, [width, height, pixels]] of Object.entries(expected)) {
    const turned = rotate(image, Number(turns))
    assert.deepEqual([turned.width, turned.height, numbers(turned)], [width, height, pixels], `${turns} putaran`)
  }
})

// Peta peluang berisi satu balok tulisan yang miring sekian derajat.
function slantedMap(width, height, bar, degrees, value = 0.9) {
  const map = new Float32Array(width * height)
  const [ux, uy] = [Math.cos(degrees * Math.PI / 180), Math.sin(degrees * Math.PI / 180)]
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const [dx, dy] = [x - bar.x, y - bar.y]
      if (Math.abs(dx * ux + dy * uy) <= bar.width / 2 && Math.abs(dy * ux - dx * uy) <= bar.height / 2) map[y * width + x] = value
    }
  }
  return map
}

test("kotak tulisan mengikuti letak dan kemiringan, lalu dilebarkan untuk tepi huruf", () => {
  for (const degrees of [-20, 0, 7, 30]) {
    const boxes = findBoxes(slantedMap(160, 120, { x: 80, y: 60, width: 90, height: 12 }, degrees), 160, 120)
    assert.equal(boxes.length, 1, `${degrees} derajat`)
    const [box] = boxes
    close(box.x, 80, 1, "tengah mendatar")
    close(box.y, 60, 1, "tengah tegak")
    close(Math.atan2(box.uy, box.ux) * 180 / Math.PI, degrees, 1.5, "kemiringan")
    assert.ok(box.width > 95 && box.width < 115 && box.height > 18 && box.height < 32, `ukuran ${box.width} x ${box.height}`)
  }
})

test("bintik kecil dan bayangan samar tidak dianggap tulisan", () => {
  assert.equal(findBoxes(slantedMap(64, 64, { x: 30, y: 30, width: 2, height: 2 }, 0), 64, 64).length, 0)
  assert.equal(findBoxes(slantedMap(64, 64, { x: 30, y: 30, width: 40, height: 10 }, 0, 0.3), 64, 64).length, 0)
  assert.equal(findBoxes(new Float32Array(64 * 64), 64, 64).length, 0)
})

test("keluaran model menjadi teks: huruf berturut-turut digabung kecuali dipisah kolom kosong", () => {
  const classes = 96
  const index = (letter) => letter ? letter.charCodeAt(0) - 31 : 0
  const steps = [["R", 0.9], ["R", 0.9], ["p", 0.8], ["", 1], [" ", 0.7], ["5", 1], ["", 1], ["5", 0.6], ["~", 1]]
  const data = new Float32Array(steps.length * classes)
  steps.forEach(([letter, chance], step) => { data[step * classes + index(letter)] = chance })
  const result = decodeText(data, steps.length, classes)
  assert.equal(result.text, "Rp 55~")
  close(result.score, (0.9 + 0.8 + 0.7 + 1 + 0.6 + 1) / 6, 1e-6, "keyakinan")
  assert.deepEqual(decodeText(new Float32Array(classes), 1, classes), { text: "", score: 0 })
})

// Kotak tegak lurus sumbu: wide = tulisan mendatar, tall = tulisan rebah karena fotonya miring seperempat putaran.
const wide = (length = 200) => ({ x: 0, y: 0, acrossX: length, acrossY: 0, downX: 0, downY: 20 })
const tall = (length = 200) => ({ x: 0, y: 0, acrossX: 20, acrossY: 0, downX: 0, downY: length })
// Tulisan terbaca yakin hanya dari arah yang benar: [1, 0] = dari kiri ke kanan pada foto.
const reader = (directionX, directionY) => {
  const read = async (area) => {
    read.count++
    return Math.sign(area.acrossX) === directionX && Math.sign(area.acrossY) === directionY ? { text: "TOTAL", score: 0.97 } : { text: "7V1O1", score: 0.4 }
  }
  read.count = 0
  return read
}

test("arah foto ditentukan dengan membaca beberapa tulisan dari dua arah", async () => {
  const upright = reader(1, 0)
  assert.equal(await turnsToUpright([wide(), wide(150), wide(90)], upright), 0)
  assert.equal(upright.count, 3, "foto tegak tidak perlu dibaca dua kali")
  assert.equal(await turnsToUpright([wide(), wide(), wide()], reader(-1, 0)), 2)
  assert.equal(await turnsToUpright([tall(), tall(), tall()], reader(0, 1)), 3)
  assert.equal(await turnsToUpright([tall(), tall(), tall()], reader(0, -1)), 1)
  // Merek yang dicetak tegak di tepi kertas tidak ikut memutar foto.
  assert.equal(await turnsToUpright([tall(900), wide(), wide(), wide()], reader(1, 0)), 0)
  assert.equal(await turnsToUpright([], reader(1, 0)), 0)
})

// Satu kotak tulisan pada foto yang miring sekian derajat.
function placed(words, x, y, width, degrees = 0, score = 0.95, height = 20) {
  const [ux, uy] = [Math.cos(degrees * Math.PI / 180), Math.sin(degrees * Math.PI / 180)]
  return { text: words, score, x: x * ux - y * uy, y: x * uy + y * ux, acrossX: width * ux, acrossY: width * uy, downX: -height * uy, downY: height * ux }
}

test("label dan nominal yang sebaris disambung dari atas ke bawah walau foto miring", () => {
  for (const degrees of [-12, 0, 4, 15]) {
    const lines = groupLines([
      placed("100.000", 420, 100, 90, degrees), placed("TOTAL", 20, 70, 80, degrees), placed("TUNAI", 20, 100, 80, degrees),
      placed("75.000", 430, 70, 80, degrees), placed("TOKO CONTOH", 120, 10, 220, degrees), placed("Rp", 380, 70, 30, degrees),
    ])
    assert.deepEqual(lines.map((line) => line.text), ["TOKO CONTOH", "TOTAL  Rp  75.000", "TUNAI  100.000"], `${degrees} derajat`)
    const [from, to] = [placed("", 20, 80, 0, degrees), placed("", 510, 80, 0, degrees)]
    close(Math.hypot(lines[1].from[0] - from.x, lines[1].from[1] - from.y), 0, 0.01, "awal baris total")
    close(Math.hypot(lines[1].to[0] - to.x, lines[1].to[1] - to.y), 0, 0.01, "akhir baris total")
  }
})

test("keyakinan baris memakai bagian terlemah; tulisan kosong atau sangat ragu dibuang", () => {
  const lines = groupLines([placed("TOTAL", 20, 70, 80, 0, 0.99), placed("75.000", 430, 70, 80, 0, 0.7), placed("~~", 20, 110, 80, 0, 0.1), placed("  ", 20, 150, 80)])
  assert.equal(lines.length, 1)
  assert.equal(lines[0].score, 0.7)
  close(lines[0].height, 20, 0.01, "tinggi huruf")
  assert.deepEqual(groupLines([]), [])
})

test("letak pada foto yang diputar tegak kembali ke letaknya pada foto asli", () => {
  const [width, height] = [5, 3]
  const image = { data: new Uint8ClampedArray(width * height * 4), width, height }
  image.data[(1 * width + 4) * 4] = 255 // titik di kolom 4, baris 1
  for (const turns of [1, 2, 3]) {
    const upright = rotate(image, turns)
    const at = upright.data.findIndex((value) => value === 255) / 4
    const center = [at % upright.width + 0.5, Math.floor(at / upright.width) + 0.5]
    assert.deepEqual(beforeRotation(center, turns, width, height), [4.5, 1.5], `${turns} putaran`)
  }
  assert.deepEqual(beforeRotation([4.5, 1.5], 0, width, height), [4.5, 1.5])
})
