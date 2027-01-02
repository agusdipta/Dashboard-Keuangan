// Pengujian browser tanpa dependensi npm dan tanpa menyentuh database aplikasi.
// Node 22+, PHP, dan Chrome/Edge diperlukan. Tambahkan --ocr untuk mencoba mesin baca asli (butuh internet).
const assert = require("node:assert/strict")
const fs = require("node:fs")
const os = require("node:os")
const path = require("node:path")
const http = require("node:http")
const { spawn, spawnSync } = require("node:child_process")

const root = path.resolve(__dirname, "..")
const browserPath = process.env.BROWSER_PATH || [
  "C:/Program Files/Google/Chrome/Application/chrome.exe",
  "C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe",
].find((candidate) => fs.existsSync(candidate))
assert.ok(browserPath, "Set BROWSER_PATH ke lokasi Chrome/Edge")
const source = fs.readFileSync(path.join(root, "index.php"), "utf8")
const desktopForm = source.match(/<form action="tambah.php" method="post" class="transaction-form">[\s\S]*?<\/form>/)[0]
const fixturePhp = (aktif) => `<?php
$AKTIF = '${aktif}';
function csrf_field() { return '<input type="hidden" name="csrf_token" value="test-only">'; }
function e($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function ambil_kategori($db, $uid) { return [
  ['id'=>1, 'tipe'=>'pemasukan', 'nama'=>'Gaji'],
  ['id'=>2, 'tipe'=>'pengeluaran', 'nama'=>'Belanja']
]; }
function sering_dicatat($db, $uid) { return []; }
$koneksi = null; $UID = 1; $daftar_kategori = ambil_kategori(null, 1);
?><!doctype html><html lang="id"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="styles.css"></head><body>
<div class="sidebar"></div><main class="content"><header class="content-header"></header>
<section class="catat-cepat">${desktopForm}</section></main>
<script src="script.js"></script>
<?php require 'partial_mobilenav.php'; ?></body></html>`
// "/" memuat Catat cepat sekaligus lembar halaman lain; "/beranda" hanya Catat cepat, seperti Beranda sungguhan.
const pages = Object.fromEntries([["/", ""], ["/beranda", "dashboard"]].map(([url, aktif]) => {
  const rendered = spawnSync(process.env.PHP_PATH || "php", [], { cwd: root, input: fixturePhp(aktif), encoding: "utf8", windowsHide: true })
  assert.equal(rendered.status, 0, rendered.stderr)
  return [url, rendered.stdout]
}))

const posts = []
// Berkas yang dilayani mengikuti daftar akses aplikasi; "broken" meniru unduhan yang gagal.
const allowlist = fs.readFileSync(path.join(root, "api/index.php"), "utf8")
let broken = ""
const server = http.createServer((req, res) => {
  if (req.method === "POST") {
    let body = ""
    req.on("data", (chunk) => { body += chunk })
    req.on("end", () => { posts.push(Object.fromEntries(new URLSearchParams(body))); res.end("saved-test-only") })
    return
  }
  if (pages[req.url]) { res.setHeader("Content-Type", "text/html; charset=utf-8"); res.end(pages[req.url]); return }
  const file = new URL(req.url, "http://localhost").pathname.slice(1)
  if (!/\.(css|js|onnx)$/.test(file) || !allowlist.includes(`'${file}'`) || file === broken) { res.writeHead(404); res.end(); return }
  res.setHeader("Content-Type", file.endsWith(".css") ? "text/css" : file.endsWith(".js") ? "text/javascript" : "application/octet-stream")
  res.end(fs.readFileSync(path.join(root, file)))
})
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
let browser, socket, profile
const pending = new Map()
let sequence = 0
const errors = []

async function main() {
  await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve))
  profile = fs.mkdtempSync(path.join(os.tmpdir(), "fintrack-scan-test-"))
  browser = spawn(browserPath, ["--headless=new", "--disable-gpu", "--no-first-run", "--no-default-browser-check",
    "--remote-debugging-port=0", `--user-data-dir=${profile}`, "about:blank"], { windowsHide: true, stdio: "ignore" })
  const portFile = path.join(profile, "DevToolsActivePort")
  for (let i = 0; i < 100 && !fs.existsSync(portFile); i++) await sleep(100)
  assert.ok(fs.existsSync(portFile), "Browser tidak menyediakan port debugging")
  const port = fs.readFileSync(portFile, "utf8").split("\n")[0]
  const targets = await fetch(`http://127.0.0.1:${port}/json/list`).then((response) => response.json())
  socket = new WebSocket(targets.find((target) => target.type === "page").webSocketDebuggerUrl)
  await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject })
  socket.onmessage = ({ data }) => {
    const message = JSON.parse(data)
    if (message.method === "Runtime.exceptionThrown") errors.push(message.params.exceptionDetails)
    if (!message.id) return
    const callback = pending.get(message.id)
    if (!callback) return
    pending.delete(message.id)
    message.error ? callback.reject(message.error) : callback.resolve(message.result)
  }
  socket.onclose = () => {
    pending.forEach(({ reject }) => reject(new Error("Koneksi browser ditutup")))
    pending.clear()
  }
  const cdp = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence
    const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)) }, 15000)
    pending.set(id, {
      resolve: (result) => { clearTimeout(timer); resolve(result) },
      reject: (error) => { clearTimeout(timer); reject(error) },
    })
    socket.send(JSON.stringify({ id, method, params }))
  })
  const evaluate = async (fn, ...args) => {
    const result = await cdp("Runtime.evaluate", {
      expression: `(${fn.toString()})(...${JSON.stringify(args)})`, returnByValue: true, awaitPromise: true,
    })
    if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails))
    return result.result.value
  }
  const until = async (fn, message, timeout = 15000) => {
    const started = Date.now()
    while (Date.now() - started < timeout) { if (await evaluate(fn)) return; await sleep(100) }
    throw new Error(message)
  }
  await cdp("Runtime.enable")
  await cdp("Page.enable")
  await cdp("Emulation.setDeviceMetricsOverride", { width: 1280, height: 1000, deviceScaleFactor: 1, mobile: false })
  await cdp("Page.navigate", { url: `http://127.0.0.1:${server.address().port}/` })
  await until(() => !!window.ReceiptParser && document.readyState === "complete", "Halaman belum siap")
  // Catat cepat di Beranda dan sheet HP sama-sama dibuka sebagai form; foto lewat tombol Struk
  assert.equal(await evaluate(() => document.querySelector('.transaction-form').dataset.transactionMode), 'manual')
  assert.equal(await evaluate(() => document.querySelector('.sheet-form').dataset.transactionMode), 'manual')
  await evaluate(() => document.querySelectorAll('[data-transaction-photo]').forEach((button) => button.click()))
  assert.equal(await evaluate(() => Array.from(document.querySelectorAll('form')).filter((form) => form.querySelector('[data-scan-struk]')).every((form) =>
    form.dataset.transactionMode === 'photo' && form.querySelector('[data-transaction-fields]').hidden && form.querySelector('[data-transaction-fields]').disabled)), true)
  assert.equal(await evaluate(() => document.querySelector('.transaction-form').dispatchEvent(new Event('submit', { cancelable: true }))), false)
  await evaluate(() => document.querySelector('[data-transaction-manual]').click())
  assert.equal(await evaluate(() => document.activeElement.id), 'jumlah')
  assert.equal(await evaluate(() => document.querySelector('.transaction-form').jumlah.matches(':disabled')), false)
  await evaluate(() => {
    document.querySelector('.transaction-form').jumlah.value = '12.000'
    document.querySelector('[data-transaction-photo]').click()
    document.querySelector('[data-transaction-manual]').click()
  })
  assert.equal(await evaluate(() => document.querySelector('.transaction-form').jumlah.value), '12.000')
  await evaluate(() => {
    document.querySelector('.transaction-form').jumlah.value = ''
    document.querySelector('[data-transaction-photo]').click()
  })
  console.log('PASS: Beranda dan sheet mulai mode form, tombol Struk membuka mode foto, input manual bisa dipakai, draf terjaga, dan mode foto tidak bisa dikirim')
  const pasangTiruan = () => {
    // Pengganti mesin baca: tiap kasus menentukan hasilnya lewat window.mock.
    window.RealWorker = window.Worker
    window.mock = { running: 0 }
    window.Worker = class {
      constructor(url) { Object.assign(window.mock, { url, running: window.mock.running + 1 }) }
      terminate() { window.mock.running-- }
      async postMessage({ image }) {
        const { text, score, error, hold, steps } = window.mock
        window.mock.image = { width: image.width, height: image.height, corner: image.data[(image.width + 1) * 40] }
        const send = (data) => this.onmessage({ data })
        for (const { wait, ...data } of steps) {
          await new Promise((resolve) => setTimeout(resolve, wait))
          send({ type: "progress", ...data })
          window.mock.shown.push([document.querySelector("[data-scan-status]").textContent, document.querySelector("[data-scan-progress]").position])
        }
        if (hold) await new Promise((resolve) => { window.mock.release = resolve })
        send(error ? { type: "error", reason: error, message: "kesalahan tiruan" }
          : { type: "lines", lines: text.split("\n").map((line, index) => ({ text: line, score, height: 20, from: [100, 90 + index * 90], to: [900, 90 + index * 90] })) })
      }
    }
    // Gambar struk sintetis. turns = foto rebah, orientation = catatan arah dari kamera (EXIF).
    window.drawReceipt = async ({ width = 1000, height = 900, turns = 0, shadow = false, orientation = 0 } = {}) => {
      const canvas = document.createElement("canvas")
      canvas.width = turns % 2 ? height : width
      canvas.height = turns % 2 ? width : height
      const ctx = canvas.getContext("2d")
      ctx.translate(canvas.width / 2, canvas.height / 2); ctx.rotate(turns * Math.PI / 2); ctx.translate(-width / 2, -height / 2)
      ctx.fillStyle = "white"; ctx.fillRect(0, 0, width, height)
      ctx.fillStyle = "black"; ctx.font = "32px monospace"
      if (shadow) {
        const shade = ctx.createLinearGradient(0, 0, width, height)
        shade.addColorStop(0, "#bcb6ae"); shade.addColorStop(1, "#fbf7f1")
        ctx.fillStyle = shade; ctx.fillRect(0, 0, width, height)
        ctx.translate(500, 450); ctx.rotate(4 * Math.PI / 180); ctx.translate(-500, -450)
        ctx.fillStyle = "#6c6660"; ctx.font = "24px monospace"
      }
      const lines = ["TOKO CONTOH", "STRUK BELANJA", "---------------------------", "SUSU                 50.000", "ROTI                 20.000", "SUBTOTAL             70.000", "PPN                   5.000", "TOTAL                75.000", "TUNAI               100.000", "KEMBALI              25.000"]
      lines.forEach((line, index) => ctx.fillText(line, 45, 80 + index * 65))
      if (!orientation) return new Promise((resolve) => canvas.toBlob(resolve, "image/png"))
      ctx.fillRect(0, height - 100, 100, 100)
      const jpeg = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg"))
      const exif = Uint8Array.of(255, 225, 0, 34, 69, 120, 105, 102, 0, 0, 77, 77, 0, 42, 0, 0, 0, 8, 0, 1, 1, 18, 0, 3, 0, 0, 0, 1, 0, orientation, 0, 0, 0, 0, 0, 0)
      return new Blob([jpeg.slice(0, 2), exif, jpeg.slice(2)], { type: "image/jpeg" })
    }
    window.pickFile = (file, panelIndex = 0) => {
      const transfer = new DataTransfer(); transfer.items.add(file)
      const input = document.querySelectorAll("[data-scan-upload-input]")[panelIndex]
      input.files = transfer.files; input.dispatchEvent(new Event("change", { bubbles: true }))
    }
    window.startScan = async (settings, panelIndex) => {
      Object.assign(window.mock, { text: "", score: 0.97, error: "", hold: false, steps: [], shown: [], photo: {} }, settings)
      const blob = await window.drawReceipt(window.mock.photo)
      window.pickFile(new File([blob], "struk", { type: blob.type }), panelIndex)
    }
  }
  await evaluate(pasangTiruan)
  const done = () => !document.querySelector("[data-scan-struk][aria-busy]")
  const state = (panelIndex = 0) => {
    const form = document.querySelectorAll("[data-scan-struk]")[panelIndex].closest("form")
    const choice = form.querySelector("[data-scan-choice]")
    return { amount: form.jumlah.value, type: form.tipe.value, description: form.keterangan.value, mode: form.dataset.transactionMode,
      locked: form.jumlah.matches(":disabled"), categories: Array.from(form.kategori_id.options, (option) => option.value),
      status: form.querySelector("[data-scan-status]").textContent, failed: form.querySelector("[data-scan-status]").classList.contains("scan-struk-error"),
      summary: form.querySelector("[data-transaction-summary]").textContent, text: form.querySelector("[data-scan-text]").textContent,
      preview: form.querySelector("[data-scan-preview]").hidden ? "" : form.querySelector("[data-scan-preview]").src.slice(0, 23),
      checks: form.querySelector("[data-scan-checks]").hidden ? "" : form.querySelector("[data-scan-check-list]").textContent,
      choices: choice.hidden ? [] : Array.from(choice.querySelectorAll("option"), (option) => option.textContent) }
  }
  const scan = async (settings, panelIndex = 0, timeout) => {
    await evaluate((values, index) => window.startScan(values, index), settings, panelIndex)
    await until(done, `Scan belum selesai: ${JSON.stringify(settings)}`, timeout)
    // Di HP totalnya menunggu "Pakai total ini"
    await evaluate((index) => {
      const panel = document.querySelectorAll("[data-scan-struk]")[index]
      if (panel.dataset.tahap === "hasil") panel.querySelector("[data-scan-pakai]").click()
    }, panelIndex)
    return evaluate(state, panelIndex)
  }

  let current = await scan({ text: "SUBTOTAL 70.000\nPPN 5.000\nGR4ND T0TA1 75.000,00\nTUNAI 100.000\nKEMBALI 25.000" })
  assert.equal(current.amount, "75.000")
  assert.equal(current.type, "pengeluaran")
  assert.equal(current.description, "Belanja dari struk")
  assert.equal(current.mode, "review")
  assert.equal(current.locked, false)
  assert.equal(current.summary, "Total terbaca Rp 75.000 sudah diisi. Bisa dikoreksi sebelum Simpan.")
  assert.deepEqual(current.choices, [])
  assert.deepEqual(current.categories, ["", "2"])
  assert.equal(current.preview, "data:image/jpeg;base64,")
  assert.equal(await evaluate(() => document.querySelector("[data-scan-struk]").hidden), true)
  assert.match(await evaluate(() => window.mock.url), /^scan-worker\.js\?v=\d+$/)
  assert.equal(await evaluate(() => window.mock.running), 0, "Mesin baca harus dihentikan setelah selesai")
  assert.equal(posts.length, 0, "Scan tidak boleh otomatis menyimpan transaksi")
  console.log("PASS: scan mengisi total, mengubah tipe, menyaring kategori, dan menunggu Simpan")

  current = await scan({ text: "TOTAL 250.000\nCASH 300.000\nCHANGE 51.675" })
  assert.equal(current.amount, "250.000")
  assert.match(current.summary, /^Saran total Rp 250\.000 sudah diisi\. Cocokkan dengan struk sebelum Simpan\.$/)
  assert.deepEqual(current.choices, ["Rp 250.000 (baris total)", "Rp 248.325 (perkiraan)"])
  assert.match(current.checks, /Rp 248\.325: CASH Rp 300\.000 - CHANGE Rp 51\.675 = Rp 248\.325\./)
  await evaluate(() => {
    const select = document.querySelector("[data-scan-candidates]")
    select.value = "248325"; select.dispatchEvent(new Event("change", { bubbles: true }))
  })
  current = await evaluate(state)
  assert.equal(current.amount, "248.325")
  assert.match(current.summary, /^Saran total Rp 248\.325 sudah diisi\. CASH Rp 300\.000 - .*Cocokkan dengan struk sebelum Simpan\.$/)
  current = await scan({ text: "TOKO CONTOH\nTERIMA KASIH" })
  assert.equal(current.amount, "", "Total scan sebelumnya tidak boleh tertinggal")
  assert.equal(current.status, "Total belum terbaca. Ambil foto baru atau pilih Ketik manual.")
  assert.equal(current.failed, true)
  assert.equal(current.type, "pengeluaran")
  assert.equal(current.checks, "")
  assert.deepEqual(current.choices, [])
  assert.equal(posts.length, 0)
  console.log("PASS: hasil ragu menjadi saran beserta alasan dan pilihannya; struk tanpa total tidak memakai hasil scan lama")

  current = await scan({ text: '<img src=x onerror="window.ocrInjected=true">\nTOTAL 75.000 <b>\nTUNAI<b> 80.000' })
  assert.match(current.text, /<img src=x/)
  assert.equal(await evaluate(() => !!window.ocrInjected || !!document.querySelector("[data-scan-text] *, [data-scan-check-list] li *, [data-transaction-summary] *")), false)
  console.log("PASS: teks dari struk ditampilkan sebagai teks, tidak dijalankan sebagai HTML")

  await evaluate(() => { document.querySelector(".transaction-form").jumlah.value = "12.000" })
  await evaluate(() => window.pickFile(new File(["%PDF"], "struk.pdf", { type: "application/pdf" })))
  current = await evaluate(state)
  assert.equal(current.amount, "12.000")
  assert.match(current.status, /^Pilih gambar JPG, PNG, atau WebP/)
  await evaluate(() => window.pickFile(new File([new Uint8Array(10 * 1024 * 1024 + 1)], "besar.jpg", { type: "image/jpeg" })))
  assert.match((await evaluate(state)).status, /maksimal 10 MB/)
  await evaluate(() => window.pickFile(new File(["bukan gambar"], "rusak.jpg", { type: "image/jpeg" })))
  await until(done, "Gambar rusak belum ditolak")
  current = await evaluate(state)
  assert.equal(current.status, "Gambar tidak bisa dibuka. Pilih foto lain.")
  assert.equal(current.preview, "", "Pratinjau foto sebelumnya tidak boleh tertinggal")
  for (const [error, message] of [["network", /^Mesin baca gagal diunduh/], ["unsupported", /^Peramban ini belum bisa membaca struk/], ["read", /^Struk gagal dibaca/]]) {
    current = await scan({ error })
    assert.match(current.status, message)
    assert.equal(current.failed, true)
    assert.equal(current.amount, "12.000")
    assert.equal(await evaluate(() => document.querySelector(".transaction-form").jumlah.disabled), false)
    assert.equal(await evaluate(() => window.mock.running), 0)
  }
  await evaluate(() => window.startScan({ text: "TOTAL 99.000", hold: true }))
  await until(() => typeof window.mock.release === "function", "Mesin baca tiruan tidak berjalan")
  assert.equal(await evaluate(() => document.querySelector(".transaction-form").dispatchEvent(new Event("submit", { cancelable: true }))), false)
  await evaluate(() => window.pickFile(new File(["x"], "lain.jpg", { type: "image/jpeg" }), 1))
  assert.match((await evaluate(state, 1)).status, /^Scan lain masih berjalan/)
  await evaluate(() => document.querySelector("[data-scan-cancel]").click())
  await until(done, "Pembatalan belum selesai")
  await evaluate(() => window.mock.release())
  current = await evaluate(state)
  assert.equal(current.amount, "12.000")
  assert.match(current.status, /^Scan dibatalkan/)
  assert.equal(current.failed, false)
  assert.equal(await evaluate(() => window.mock.running), 0)
  console.log("PASS: berkas salah, mesin baca gagal, dan batal scan dijelaskan, isian tetap ada, dan mesin baca dihentikan")

  const shown = async (steps) => {
    await scan({ text: "TOTAL 75.000", steps })
    return evaluate(() => window.mock.shown)
  }
  assert.deepEqual(await shown([{ wait: 0, stage: "download", ratio: 0.4 }, { wait: 800, stage: "download", ratio: 0.9 }, { wait: 0, stage: "read", ratio: 0 }, { wait: 0, stage: "read", ratio: 0.5 }]),
    [["Menyiapkan scan…", 0.4], ["Menyiapkan mesin baca. Scan pertama mengunduh sekitar 4 MB…", 0.9], ["Membaca struk…", -1], ["Membaca struk…", 0.5]])
  await evaluate(() => { document.querySelector(".transaction-form").jumlah.value = "12.000" })
  await evaluate(async () => {
    const realTimeout = window.setTimeout
    window.setTimeout = (fn, delay, ...rest) => realTimeout(fn, delay === 60000 ? 300 : delay, ...rest)
    window.mock.release = null
    await window.startScan({ hold: true, steps: [{ wait: 200, stage: "read", ratio: 0.2 }, { wait: 200, stage: "read", ratio: 0.4 }] })
    await new Promise((resolve) => realTimeout(resolve, 450))
    window.stillRunning = typeof window.mock.release === "function" && !!document.querySelector("[data-scan-struk][aria-busy]")
    await new Promise((resolve) => realTimeout(resolve, 400))
    window.setTimeout = realTimeout
  })
  await until(done, "Scan macet tidak dihentikan")
  current = await evaluate(state)
  assert.equal(await evaluate(() => window.stillRunning), true, "Batas waktu harus diperpanjang selama masih ada kemajuan")
  assert.match(current.status, /^Scan terlalu lama/)
  assert.equal(current.amount, "12.000")
  assert.equal(await evaluate(() => window.mock.running), 0)
  console.log("PASS: pesan kemajuan sesuai tahapnya; scan yang macet dihentikan dan isian tetap bisa dipakai")

  await scan({ text: "TOTAL 75.000", photo: { width: 4000, height: 3000 } })
  assert.deepEqual(await evaluate(() => [document.querySelector("[data-scan-preview]").naturalWidth, document.querySelector("[data-scan-preview]").naturalHeight]), [720, 540])
  let image = await evaluate(() => window.mock.image)
  assert.ok(image.width * image.height <= 4010000 && image.width * image.height > 3900000, JSON.stringify(image))
  assert.ok(Math.abs(image.width / image.height - 4 / 3) < 0.01, JSON.stringify(image))
  await scan({ text: "TOTAL 75.000", photo: { orientation: 6 } })
  image = await evaluate(() => window.mock.image)
  assert.deepEqual([image.width, image.height], [900, 1000], "Arah foto dari kamera harus diterapkan")
  assert.ok(image.corner < 60, "Sudut kiri bawah foto asli harus menjadi kiri atas")
  console.log("PASS: foto besar diperkecil menjadi 4 megapiksel dan arah foto dari kamera diterapkan")

  // Mesin baca asli dengan berkas yang gagal diunduh; tidak membutuhkan internet.
  await evaluate(() => { [window.MockWorker, window.Worker] = [window.Worker, window.RealWorker] })
  for (const file of ["scan-worker.js", "ocr/PP-OCRv6_tiny_rec_ascii.onnx"]) {
    broken = file
    assert.match((await scan({}, 0, 60000)).status, /^Mesin baca gagal diunduh/, file)
  }
  broken = ""
  await evaluate(() => { window.Worker = window.MockWorker })
  console.log("PASS: internet putus saat memuat mesin baca dijelaskan kepada pengguna")

  await evaluate(() => { document.querySelector(".transaction-form").jumlah.value = "12.000" })

  await cdp("Emulation.setDeviceMetricsOverride", { width: 390, height: 844, deviceScaleFactor: 1, mobile: true })
  await evaluate(() => {
    document.documentElement.setAttribute('data-theme', 'dark')
    window.kamera = 0
    document.querySelectorAll('[data-scan-camera-input]').forEach((input) => { input.click = () => { window.kamera++ } })
    document.getElementById('mnavFab').click()
  })
  // Tanpa menunggu: kamera dan keyboard HP hanya terbuka bila dipanggil di dalam ketukan
  assert.equal(await evaluate(() => window.kamera), 1, 'Tombol tengah harus langsung membuka kamera')
  assert.equal(await evaluate(() => document.querySelector('.sheet-form').dataset.transactionMode), 'photo')
  await evaluate(() => document.querySelector('.sheet-form [data-transaction-manual]').click())
  assert.equal(await evaluate(() => document.activeElement.id), 's_jumlah', 'Ketik manual harus langsung fokus ke jumlah')
  assert.equal(await evaluate(() => document.querySelector('.sheet-form').dataset.transactionMode), 'manual')
  await evaluate(() => {
    const jumlah = document.getElementById('s_jumlah')
    jumlah.value = '15'
    document.querySelector('.sheet-form [data-tambah-nol]').click()
  })
  assert.equal(await evaluate(() => document.getElementById('s_jumlah').value), '15.000')
  await evaluate(() => document.querySelector('.sheet-form [data-transaction-photo]').click())
  assert.equal(await evaluate(() => document.querySelector('.sheet-form').dataset.transactionMode), 'photo')
  if (process.argv.includes('--screenshot')) {
    const screenshot = await cdp('Page.captureScreenshot', { format: 'png' })
    const screenshotPath = path.join(os.tmpdir(), 'fintrack-photo-mobile.png')
    fs.writeFileSync(screenshotPath, Buffer.from(screenshot.data, 'base64'))
    console.log(`Screenshot: ${screenshotPath}`)
  }
  await evaluate(() => {
    document.querySelectorAll('[data-transaction-manual]')[1].click()
    document.getElementById('s_keterangan').value = 'Draf manual'
    document.getElementById('sheetClose').click()
    document.getElementById('mnavFab').click()
    document.querySelector('.sheet-form [data-transaction-manual]').click()
  })
  assert.equal(await evaluate(() => document.querySelector('.sheet-form').dataset.transactionMode), 'manual')
  assert.equal(await evaluate(() => document.getElementById('s_keterangan').value), 'Draf manual')
  assert.equal(await evaluate(() => document.getElementById('s_jumlah').value), '15.000')
  console.log('PASS: tombol tengah HP langsung membuka kamera, Ketik manual fokus ke jumlah, 000 menambah nol, Struk membuka foto, dan draf tersimpan ketika dibuka ulang')
  assert.equal((await scan({ text: "JUM1AH HARU5 D1BAYAR 42.500" }, 1)).amount, "42.500")
  assert.equal((await evaluate(state)).amount, "12.000", "Scan mobile tidak boleh mengubah form desktop")
  assert.equal(await evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true)
  console.log("PASS: form HP, isolasi form, dan lebar layar 390px dalam mode gelap")

  await evaluate(() => {
    const form = document.querySelector('.sheet-form')
    form.querySelector('[data-transaction-photo]').click()
    form.querySelector('[data-transaction-manual]').click()
    form.jumlah.value = '125.000'
  })
  assert.equal(await evaluate(() => document.querySelector('.sheet-form').checkValidity()), true)
  await evaluate(() => {
    const form = document.querySelector('.sheet-form')
    form.tipe.value = 'pemasukan'
    form.tipe.dispatchEvent(new Event('change', { bubbles: true }))
  })
  assert.deepEqual(await evaluate(() => Array.from(document.querySelector('.sheet-form').kategori_id.options, option => option.value)), ['', '1'])
  await evaluate(() => {
    const form = document.querySelector('.sheet-form')
    form.tipe.value = 'pengeluaran'
    form.tipe.dispatchEvent(new Event('change', { bubbles: true }))
  })
  if (process.argv.includes('--screenshot')) {
    await evaluate(async () => {
      await Promise.all(document.getElementById('sheetTambah').getAnimations().map(animation => animation.finished))
      document.querySelector('.sheet-form').scrollTop = 0
    })
    const screenshot = await cdp('Page.captureScreenshot', { format: 'png' })
    const screenshotPath = path.join(os.tmpdir(), 'fintrack-manual-mobile.png')
    fs.writeFileSync(screenshotPath, Buffer.from(screenshot.data, 'base64'))
    console.log('Screenshot: ' + screenshotPath)
  }
  console.log('PASS: form manual valid dan kategori mengikuti tipe')

  if (process.argv.includes("--ocr")) {
    console.log("Membaca gambar struk sintetis dengan mesin baca asli...")
    await evaluate(() => { window.Worker = window.RealWorker })
    const photos = { tegak: {}, "miring 4 derajat, huruf kecil, dan berbayang": { shadow: true }, "rebah ke kanan": { turns: 1 }, terbalik: { turns: 2 }, "rebah ke kiri": { turns: 3 } }
    for (const [name, photo] of Object.entries(photos)) {
      const started = Date.now()
      current = await scan({ photo }, 1, 120000)
      assert.equal(current.amount, "75.000", `${name}: ${JSON.stringify(current)}`)
      for (const words of [/TOKO\s*CONTOH/i, /SUSU\s+50\.000/i, /ROTI\s+20\.000/i, /TUNAI\s+100\.000/i]) assert.match(current.text, words, name)
      console.log(`PASS: mesin baca asli membaca Rp 75.000 pada foto ${name} (${((Date.now() - started) / 1000).toFixed(1)} detik)`)
    }
  }

  await evaluate(() => {
    const form = document.querySelector(".sheet-form")
    if (form.dataset.transactionMode === 'photo') form.querySelector('[data-transaction-manual]').click()
    form.jumlah.value = "74.000"
    form.keterangan.value = "Belanja diperiksa"
    form.requestSubmit()
  })
  for (let i = 0; i < 100 && posts.length === 0; i++) await sleep(100)
  assert.equal(posts.length, 1)
  assert.equal(posts[0].jumlah, "74000")
  assert.equal(posts[0].tipe, "pengeluaran")
  assert.equal(posts[0].csrf_token, "test-only")
  assert.equal(posts[0].keterangan, "Belanja diperiksa")
  assert.ok(!Object.keys(posts[0]).some((key) => /file|image|scan/i.test(key)))
  console.log("PASS: nominal yang dikoreksi dikirim sekali lewat POST transaksi beserta CSRF, tanpa foto")

  // Beranda HP: panel foto naik sebagai lembar di atas Catat cepat, lalu totalnya masuk ke kotak Rp.
  await cdp("Page.navigate", { url: `http://127.0.0.1:${server.address().port}/beranda` })
  await until(() => location.pathname === "/beranda" && !!window.ReceiptParser && document.readyState === "complete", "Beranda belum siap")
  await evaluate(pasangTiruan)
  const lembar = () => {
    const form = document.querySelector(".transaction-form")
    const panel = form.querySelector("[data-scan-struk]")
    const stabilo = panel.querySelector("[data-scan-stabilo]")
    return { terbuka: panel.classList.contains("show") && getComputedStyle(panel).visibility === "visible", terkunci: document.body.classList.contains("sheet-lock"),
      tahap: panel.dataset.tahap, mode: form.dataset.transactionMode, jumlah: form.jumlah.value, mati: form.jumlah.matches(":disabled"),
      total: panel.querySelector("[data-scan-total]").textContent, saran: panel.querySelector("[data-scan-saran]").textContent,
      stabilo: stabilo.hidden ? "" : stabilo.style.top, struk: getComputedStyle(form.querySelector(".buka-struk")).display }
  }
  let layar = await evaluate(lembar)
  assert.deepEqual([layar.terbuka, layar.mode, layar.struk], [false, "manual", "none"])
  await evaluate(() => {
    document.querySelector("[data-scan-camera-input]").click = () => { window.kamera = true }
    document.getElementById("mnavFab").click()
  })
  assert.equal(await evaluate(() => window.kamera), true)
  layar = await evaluate(lembar)
  assert.deepEqual([layar.terbuka, layar.terkunci, layar.tahap, layar.mati], [true, true, "siap", true])
  assert.equal(await evaluate(() => document.querySelector(".transaction-form").dispatchEvent(new Event("submit", { cancelable: true }))), false)
  await evaluate(() => window.startScan({ text: "TOTAL 250.000\nCASH 300.000\nCHANGE 51.675" }))
  await until(done, "Scan di Beranda belum selesai")
  layar = await evaluate(lembar)
  assert.deepEqual([layar.tahap, layar.total, layar.jumlah, layar.stabilo], ["hasil", "250.000", "", "10%"], "Total menunggu persetujuan, barisnya ditandai")
  await evaluate(() => {
    const select = document.querySelector("[data-scan-hasil] [data-scan-candidates]")
    select.value = "248325"; select.dispatchEvent(new Event("change", { bubbles: true }))
  })
  layar = await evaluate(lembar)
  assert.deepEqual([layar.total, layar.jumlah, layar.stabilo], ["248.325", "", ""], "Hasil hitungan tidak tercetak, jadi tidak ada yang ditandai")
  assert.match(layar.saran, /^Saran total\. CASH Rp 300\.000 - .*Cocokkan dengan struk\.$/)
  await evaluate(() => document.querySelector("[data-scan-pakai]").click())
  layar = await evaluate(lembar)
  assert.deepEqual([layar.terbuka, layar.terkunci, layar.mode, layar.jumlah, layar.mati], [false, false, "review", "248.325", false])
  await until(() => !document.querySelector(".angka-terbang"), "Salinan angka tertinggal di layar", 3000)
  // Menutup lembar selama membaca sama dengan batal; isian tetap ada.
  await evaluate(() => document.getElementById("mnavFab").click())
  await evaluate(() => window.startScan({ text: "TOTAL 99.000", hold: true }))
  await until(() => typeof window.mock.release === "function", "Mesin baca tiruan tidak berjalan")
  await evaluate(() => document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" })))
  await until(done, "Scan tidak dibatalkan saat lembar ditutup")
  layar = await evaluate(lembar)
  assert.deepEqual([layar.terbuka, layar.terkunci, layar.mode, layar.mati, layar.tahap], [false, false, "manual", false, "siap"])
  assert.equal(await evaluate(() => window.mock.running), 0)
  assert.equal(errors.length, 0, JSON.stringify(errors))
  console.log("PASS: Beranda HP membuka lembar foto, menandai baris total, menunggu persetujuan, dan menutup lembar membatalkan scan")
  await cdp("Browser.close")
}

main().catch((error) => { console.error(error); process.exitCode = 1 }).finally(async () => {
  if (socket) socket.close()
  if (browser && browser.exitCode === null) { browser.kill(); await sleep(1000) }
  server.closeAllConnections(); server.close()
  // Hapus hanya profil browser sementara yang dibuat pengujian ini.
  if (profile && path.dirname(profile) === path.resolve(os.tmpdir()) && path.basename(profile).startsWith("fintrack-scan-test-")) {
    try { fs.rmSync(profile, { recursive: true, force: true, maxRetries: 3, retryDelay: 250 }) } catch {}
  }
})
