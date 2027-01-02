/*
 * Mesin baca struk: mencari letak tulisan pada foto, lalu membacanya. Semuanya di perangkat ini.
 * Dijalankan sebagai Web Worker agar halaman tidak membeku dan memorinya kembali begitu dihentikan.
 * Modelnya PaddleOCR PP-OCRv6 tiny (Apache-2.0) di folder ocr/; asal dan perubahannya ada di ocr/README.md.
 *
 * Masuk : { image: { data, width, height } } berupa piksel RGBA
 * Keluar: { type: "progress", stage: "download" | "read", ratio }
 *         { type: "lines", lines: [{ text, score, height }] } dari atas ke bawah
 *         { type: "error", reason: "network" | "unsupported" | "read", message }
 */
"use strict"

// Ukuran (byte) dipakai untuk progres dan memastikan berkas utuh; weight = MB yang benar-benar diunduh.
const RUNTIME = "https://cdn.jsdelivr.net/npm/onnxruntime-web@1.24.3/dist/"
const FILES = {
  runtime: { url: RUNTIME + "ort.wasm.bundle.min.mjs", bytes: 72812, weight: 0.02, sha256: "n3FtbjxCgNzO1vD8uYFMHXYw3oPYF3iAou9EX+SMqRM=" },
  wasm: { url: RUNTIME + "ort-wasm-simd-threaded.wasm", bytes: 12361745, weight: 2, sha256: "vg4SmUkGKtUCkO+UaD+si+W7YVb3CeAwt6XxZhovbBc=" },
  detector: { url: "ocr/PP-OCRv6_tiny_det.onnx", bytes: 934394, weight: 0.9 },
  recognizer: { url: "ocr/PP-OCRv6_tiny_rec_ascii.onnx", bytes: 1135934, weight: 1.2 },
}

// Program WebAssembly terkecil yang memakai SIMD; ditolak oleh peramban lama (iOS sebelum 16.4).
const SIMD_SAMPLE = Uint8Array.of(0, 97, 115, 109, 1, 0, 0, 0, 1, 5, 1, 96, 0, 1, 123, 3, 2, 1, 0, 10, 10, 1, 8, 0, 65, 0, 253, 15, 253, 98, 11)

// Mencari tulisan cukup pada foto kecil; membacanya tetap memakai foto ukuran penuh.
const DETECT_PIXELS = 960 * 720
// Ketiga nilai ini bawaan model pencari tulisan.
const TEXT_THRESHOLD = 0.2
const BOX_THRESHOLD = 0.4
const BOX_MARGIN = 1.4
// Ukuran baris yang diminta model pembaca.
const LINE_HEIGHT = 48
const MIN_LINE_WIDTH = 320
const MAX_LINE_WIDTH = 3200

/* ---------- Unduhan ---------- */

function failure(reason, message) {
  const error = new Error(message)
  error.reason = reason
  return error
}

async function download(file, report) {
  const broken = () => failure("network", `Gagal mengunduh ${file.url}`)
  const data = new Uint8Array(file.bytes)
  let loaded = 0
  try {
    const response = await fetch(new URL(file.url, self.location.href))
    if (!response.ok) throw broken()
    const reader = response.body.getReader()
    for (;;) {
      const { done, value } = await reader.read()
      if (done) break
      data.set(value, loaded)
      loaded += value.length
      report(loaded / file.bytes)
    }
  } catch {
    throw broken()
  }
  if (loaded !== file.bytes) throw broken()
  // Kode dari CDN hanya dijalankan bila isinya persis yang sudah diuji (subtle hanya ada di HTTPS/localhost).
  if (file.sha256 && self.crypto.subtle) {
    const hash = new Uint8Array(await self.crypto.subtle.digest("SHA-256", data))
    if (btoa(String.fromCharCode(...hash)) !== file.sha256) throw broken()
  }
  return data
}

async function loadEngine(report) {
  if (!WebAssembly.validate(SIMD_SAMPLE)) throw failure("unsupported", "WebAssembly SIMD tidak tersedia")
  const names = Object.keys(FILES)
  const ratios = names.map(() => 0)
  const total = names.reduce((sum, name) => sum + FILES[name].weight, 0)
  const loaded = await Promise.all(names.map((name, index) => download(FILES[name], (ratio) => {
    ratios[index] = ratio
    report(names.reduce((sum, key, i) => sum + FILES[key].weight * ratios[i], 0) / total)
  })))
  const files = Object.fromEntries(names.map((name, index) => [name, loaded[index]]))
  const url = URL.createObjectURL(new Blob([files.runtime], { type: "text/javascript" }))
  const ort = await import(url)
  URL.revokeObjectURL(url)
  ort.env.logLevel = "error"
  ort.env.wasm.numThreads = 1
  ort.env.wasm.wasmBinary = files.wasm
  return {
    Tensor: ort.Tensor,
    open: (name) => ort.InferenceSession.create(files[name], { executionProviders: ["wasm"] }),
  }
}

async function run(engine, session, input, shape) {
  const output = await session.run({ [session.inputNames[0]]: new engine.Tensor("float32", input, shape) })
  return output[session.outputNames[0]]
}

/* ---------- Gambar ---------- */

function halve(image) {
  const width = Math.max(1, image.width >> 1)
  const height = Math.max(1, image.height >> 1)
  const data = new Uint8ClampedArray(width * height * 4)
  const source = image.data
  const right = image.width > 1 ? 4 : 0
  const below = image.height > 1 ? image.width * 4 : 0
  for (let y = 0, to = 0; y < height; y++) {
    for (let x = 0, from = y * 2 * image.width * 4; x < width; x++, from += 8, to += 4) {
      for (let c = 0; c < 3; c++) {
        data[to + c] = (source[from + c] + source[from + right + c] + source[from + below + c] + source[from + right + below + c]) / 4
      }
    }
  }
  return { data, width, height, factor: image.factor * 2 }
}

// Foto beserta versi 1/2, 1/4, … agar pengecilan besar tidak melewatkan garis huruf yang tipis.
function pyramid(image) {
  const levels = [{ data: image.data, width: image.width, height: image.height, factor: 1 }]
  return (scale) => {
    let index = 0
    while (scale >= 2 && index < 4) {
      if (!levels[index + 1]) levels.push(halve(levels[index]))
      index++
      scale /= 2
    }
    return levels[index]
  }
}

// Putar foto searah jarum jam sebanyak 1-3 kali seperempat putaran.
function rotate(image, turns) {
  const { width, height } = image
  const source = new Uint32Array(image.data.buffer, image.data.byteOffset, width * height)
  const result = new Uint32Array(source.length)
  const newWidth = turns === 2 ? width : height
  for (let y = 0, from = 0; y < height; y++) {
    for (let x = 0; x < width; x++, from++) {
      const to = turns === 1 ? x * newWidth + height - 1 - y : turns === 2 ? source.length - 1 - from : (width - 1 - x) * newWidth + y
      result[to] = source[from]
    }
  }
  return { data: new Uint8ClampedArray(result.buffer), width: newWidth, height: turns === 2 ? height : width }
}

// Salin jajar genjang (titik asal, sisi mendatar, sisi tegak) menjadi kotak width x height pada input yang
// barisnya selebar stride. Hasilnya tiga bidang warna B, G, R sesuai urutan saat model dilatih.
function sample(image, area, width, height, input, stride, mean, deviation) {
  const { data, factor } = image
  const planeSize = stride * height
  const lastX = image.width - 1
  const lastY = image.height - 1
  const stepX = [area.acrossX / width / factor, area.acrossY / width / factor]
  const stepY = [area.downX / height / factor, area.downY / height / factor]
  for (let row = 0; row < height; row++) {
    let x = area.x / factor + stepY[0] * (row + 0.5) + stepX[0] / 2 - 0.5
    let y = area.y / factor + stepY[1] * (row + 0.5) + stepX[1] / 2 - 0.5
    for (let column = 0; column < width; column++, x += stepX[0], y += stepX[1]) {
      const safeX = x < 0 ? 0 : x > lastX ? lastX : x
      const safeY = y < 0 ? 0 : y > lastY ? lastY : y
      const left = safeX | 0
      const top = safeY | 0
      const partX = safeX - left
      const partY = safeY - top
      const a = (top * image.width + left) * 4
      const b = left < lastX ? a + 4 : a
      const down = top < lastY ? image.width * 4 : 0
      for (let c = 0; c < 3; c++) {
        const upper = data[a + 2 - c] * (1 - partX) + data[b + 2 - c] * partX
        const lower = data[a + down + 2 - c] * (1 - partX) + data[b + down + 2 - c] * partX
        input[c * planeSize + row * stride + column] = ((upper * (1 - partY) + lower * partY) / 255 - mean[c]) / deviation[c]
      }
    }
  }
}

/* ---------- Mencari letak tulisan ---------- */

// Persegi panjang terkecil yang memuat semua titik; sisi "across" selalu mengarah ke kanan.
function smallestRectangle(points) {
  const cross = (o, a, b) => (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0])
  const half = (list) => {
    const chain = []
    for (const point of list) {
      while (chain.length > 1 && cross(chain[chain.length - 2], chain[chain.length - 1], point) <= 0) chain.pop()
      chain.push(point)
    }
    chain.pop()
    return chain
  }
  const sorted = points.slice().sort((a, b) => a[0] - b[0] || a[1] - b[1])
  const hull = [...half(sorted), ...half(sorted.slice().reverse())]
  let best = null
  hull.forEach((point, index) => {
    const next = hull[(index + 1) % hull.length]
    const length = Math.hypot(next[0] - point[0], next[1] - point[1])
    if (!length) return
    let ux = (next[0] - point[0]) / length
    let uy = (next[1] - point[1]) / length
    if (Math.abs(ux) < Math.abs(uy)) [ux, uy] = [-uy, ux]
    if (ux < 0) [ux, uy] = [-ux, -uy]
    let minU = Infinity, maxU = -Infinity, minV = Infinity, maxV = -Infinity
    for (const [x, y] of hull) {
      const u = x * ux + y * uy
      const v = y * ux - x * uy
      if (u < minU) minU = u
      if (u > maxU) maxU = u
      if (v < minV) minV = v
      if (v > maxV) maxV = v
    }
    const size = (maxU - minU) * (maxV - minV)
    if (!best || size < best.size) {
      const u = (minU + maxU) / 2
      const v = (minV + maxV) / 2
      best = { size, ux, uy, width: maxU - minU, height: maxV - minV, x: u * ux - v * uy, y: u * uy + v * ux }
    }
  })
  return best
}

function averageInside(map, width, height, box) {
  const reachX = (box.width * Math.abs(box.ux) + box.height * Math.abs(box.uy)) / 2
  const reachY = (box.width * Math.abs(box.uy) + box.height * Math.abs(box.ux)) / 2
  let sum = 0
  let count = 0
  for (let y = Math.max(0, Math.ceil(box.y - reachY)); y <= Math.min(height - 1, box.y + reachY); y++) {
    for (let x = Math.max(0, Math.ceil(box.x - reachX)); x <= Math.min(width - 1, box.x + reachX); x++) {
      const dx = x - box.x
      const dy = y - box.y
      if (Math.abs(dx * box.ux + dy * box.uy) > box.width / 2 + 0.01 || Math.abs(dy * box.ux - dx * box.uy) > box.height / 2 + 0.01) continue
      sum += map[y * width + x]
      count++
    }
  }
  return count ? sum / count : 0
}

// Tiap kelompok piksel "ada tulisan" pada peta peluang menjadi satu kotak miring.
function findBoxes(map, width, height) {
  const boxes = []
  const seen = new Uint8Array(map.length)
  const stack = []
  for (let start = 0; start < map.length; start++) {
    if (seen[start] || map[start] <= TEXT_THRESHOLD) continue
    const edges = new Map()
    seen[start] = 1
    stack.push(start)
    while (stack.length) {
      const index = stack.pop()
      const x = index % width
      const y = (index - x) / width
      const edge = edges.get(y)
      if (!edge) edges.set(y, [x, x])
      else if (x < edge[0]) edge[0] = x
      else if (x > edge[1]) edge[1] = x
      for (let ny = Math.max(0, y - 1); ny <= Math.min(height - 1, y + 1); ny++) {
        for (let nx = Math.max(0, x - 1); nx <= Math.min(width - 1, x + 1); nx++) {
          const next = ny * width + nx
          if (!seen[next] && map[next] > TEXT_THRESHOLD) {
            seen[next] = 1
            stack.push(next)
          }
        }
      }
    }
    const points = []
    edges.forEach(([left, right], y) => points.push([left, y], [right, y]))
    const box = smallestRectangle(points)
    if (!box || Math.min(box.width, box.height) < 3 || averageInside(map, width, height, box) < BOX_THRESHOLD) continue
    // Peta hanya menandai inti tulisan; lebarkan agar tepi huruf ikut terbaca.
    const margin = box.width * box.height * BOX_MARGIN / (box.width + box.height)
    box.width += margin
    box.height += margin
    boxes.push(box)
  }
  return boxes
}

// Kotak tulisan pada foto: titik kiri atas (x, y), sisi mendatar (across), dan sisi tegak (down).
async function detect(engine, levels, image) {
  const scale = Math.max(1, Math.sqrt(image.width * image.height / DETECT_PIXELS))
  // Model hanya menerima kelipatan 32.
  const width = Math.max(32, Math.round(image.width / scale / 32) * 32)
  const height = Math.max(32, Math.round(image.height / scale / 32) * 32)
  const input = new Float32Array(width * height * 3)
  const whole = { x: 0, y: 0, acrossX: image.width, acrossY: 0, downX: 0, downY: image.height }
  sample(levels(scale), whole, width, height, input, width, [0.485, 0.456, 0.406], [0.229, 0.224, 0.225])
  const session = await engine.open("detector")
  const map = (await run(engine, session, input, [1, 3, height, width])).data
  await session.release()
  const scaleX = image.width / width
  const scaleY = image.height / height
  return findBoxes(map, width, height).map((box) => ({
    x: (box.x + 0.5 - (box.ux * box.width - box.uy * box.height) / 2) * scaleX,
    y: (box.y + 0.5 - (box.uy * box.width + box.ux * box.height) / 2) * scaleY,
    acrossX: box.ux * box.width * scaleX,
    acrossY: box.uy * box.width * scaleY,
    downX: -box.uy * box.height * scaleX,
    downY: box.ux * box.height * scaleY,
  }))
}

/* ---------- Membaca tulisan ---------- */

const widthOf = (area) => Math.hypot(area.acrossX, area.acrossY)
const heightOf = (area) => Math.hypot(area.downX, area.downY)

// Kotak yang sama dengan arah baca diputar seperempat putaran: dari atas ke bawah, bukan dari kiri ke kanan.
function turnArea(area) {
  return { x: area.x + area.acrossX, y: area.y + area.acrossY, acrossX: area.downX, acrossY: area.downY, downX: -area.acrossX, downY: -area.acrossY }
}

// Kotak yang jauh lebih tinggi daripada lebarnya berisi tulisan rebah.
const isTall = (box) => heightOf(box) > widthOf(box) * 1.5
const isWide = (box) => widthOf(box) > heightOf(box) * 1.5
const readingArea = (box) => isTall(box) ? turnArea(box) : box

// Model memberi peluang tiap huruf per kolom: 0 = kosong, lalu ASCII 32 sampai 126 berurutan.
function decodeText(data, steps, classes) {
  let text = ""
  let sum = 0
  let previous = 0
  for (let step = 0; step < steps; step++) {
    let best = 0
    const at = step * classes
    for (let index = 1; index < classes; index++) if (data[at + index] > data[at + best]) best = index
    if (best && best !== previous) {
      text += String.fromCharCode(31 + best)
      sum += data[at + best]
    }
    previous = best
  }
  return { text, score: text ? sum / text.length : 0 }
}

async function readText(engine, session, levels, area) {
  const scale = Math.max(1, heightOf(area)) / LINE_HEIGHT
  const width = Math.min(MAX_LINE_WIDTH, Math.max(1, Math.ceil(widthOf(area) / scale)))
  const paddedWidth = Math.max(MIN_LINE_WIDTH, width)
  const input = new Float32Array(3 * LINE_HEIGHT * paddedWidth)
  sample(levels(scale), area, width, LINE_HEIGHT, input, paddedWidth, [0.5, 0.5, 0.5], [0.5, 0.5, 0.5])
  const { data, dims } = await run(engine, session, input, [1, 3, LINE_HEIGHT, paddedWidth])
  return decodeText(data, dims[1], dims[2])
}

// HP yang dipegang rata di atas meja sering salah mencatat arah foto. Hasilnya: berapa kali seperempat putaran
// searah jarum jam agar foto tegak, dinilai dengan membaca beberapa tulisan terpanjang dari dua arah.
async function turnsToUpright(boxes, read) {
  // Mayoritas menentukan, karena merek di tepi kertas kadang dicetak tegak lurus terhadap isinya.
  const sideways = boxes.filter(isTall).length > boxes.filter(isWide).length
  const longest = boxes.filter(sideways ? isTall : isWide).sort((a, b) => widthOf(b) + heightOf(b) - widthOf(a) - heightOf(a)).slice(0, 5)
  for (const box of longest) Object.assign(box, await read(readingArea(box)))
  let balance = longest.reduce((sum, box) => sum + box.score, 0)
  if (!sideways && balance >= longest.length * 0.85) return 0
  for (const box of longest) balance -= (await read(turnArea(turnArea(readingArea(box))))).score
  if (sideways) return balance >= 0 ? 3 : 1
  return balance < -0.5 ? 2 : 0
}

/* ---------- Menyusun baris ---------- */

// "TOTAL" dan "28.000" biasanya dua kotak terpisah; sambungkan kotak yang sebaris walau foto miring.
function groupLines(boxes) {
  const parts = boxes.filter((box) => box.text.trim() && box.score >= 0.3).map((box) => ({
    text: box.text.trim(), score: box.score,
    x: box.x + box.downX / 2, y: box.y + box.downY / 2,
    endX: box.x + box.acrossX + box.downX / 2, endY: box.y + box.acrossY + box.downY / 2,
    width: widthOf(box), height: heightOf(box),
  }))
  const slope = (part) => (part.endY - part.y) / Math.max(1, part.endX - part.x)
  // Kemiringan umum dari kotak yang lebar; kotak pendek terlalu goyah untuk dipakai sendiri.
  const slopes = parts.filter((part) => part.width > part.height * 2.5).map(slope).sort((a, b) => a - b)
  const common = slopes.length ? slopes[slopes.length >> 1] : 0
  parts.forEach((part) => {
    const own = part.width > part.height * 4 ? slope(part) : common
    part.slope = Math.abs(own - common) < 0.12 ? (own + common) / 2 : common
  })
  const waiting = new Set(parts.sort((a, b) => a.x - b.x))
  const lines = []
  for (const first of parts) {
    if (!waiting.delete(first)) continue
    const line = [first]
    for (let last = first; last;) {
      let nearest = null
      let shortest = Infinity
      for (const part of waiting) {
        if (part.x < last.endX - last.height * 0.8) continue
        const gap = part.x - last.endX
        const shift = Math.abs(part.y - last.endY - gap * (last.slope + part.slope) / 2)
        if (shift > Math.min(last.height, part.height) * 0.6) continue
        const distance = Math.max(0, gap) + shift * 4
        if (distance < shortest) [nearest, shortest] = [part, distance]
      }
      if (nearest) {
        waiting.delete(nearest)
        line.push(nearest)
      }
      last = nearest
    }
    lines.push(line)
  }
  const top = ([first]) => first.y - common * first.x
  return lines.sort((a, b) => top(a) - top(b)).map((line) => ({
    text: line.map((part) => part.text).join("  "),
    score: Math.min(...line.map((part) => part.score)),
    height: Math.max(...line.map((part) => part.height)),
    // Garis tengah baris, dari tepi kiri tulisan pertama ke tepi kanan tulisan terakhir.
    from: [line[0].x, line[0].y],
    to: [line[line.length - 1].endX, line[line.length - 1].endY],
  }))
}

// Titik pada foto yang sudah diputar tegak kembali ke letaknya pada foto asli berukuran width x height.
function beforeRotation([x, y], turns, width, height) {
  return turns === 1 ? [y, height - x] : turns === 2 ? [width - x, height - y] : turns === 3 ? [width - y, x] : [x, y]
}

async function readImage(engine, image, report) {
  let levels = pyramid(image)
  let boxes = await detect(engine, levels, image)
  report(0.5)
  const session = await engine.open("recognizer")
  const read = (area) => readText(engine, session, levels, area)
  const turns = await turnsToUpright(boxes, read)
  if (turns) {
    const upright = rotate(image, turns)
    levels = pyramid(upright)
    boxes = await detect(engine, levels, upright)
  }
  for (const [index, box] of boxes.entries()) {
    if (box.text === undefined) Object.assign(box, await read(readingArea(box)))
    report(0.5 + (index + 1) / boxes.length / 2)
  }
  return groupLines(boxes).map((line) => ({
    ...line,
    from: beforeRotation(line.from, turns, image.width, image.height),
    to: beforeRotation(line.to, turns, image.width, image.height),
  }))
}

if (typeof module === "object" && module.exports) {
  module.exports = { FILES, rotate, findBoxes, decodeText, turnsToUpright, groupLines, beforeRotation }
} else {
  self.onmessage = async ({ data }) => {
    try {
      const report = (stage) => (ratio) => self.postMessage({ type: "progress", stage, ratio })
      const engine = await loadEngine(report("download"))
      report("read")(0)
      self.postMessage({ type: "lines", lines: await readImage(engine, data.image, report("read")) })
    } catch (error) {
      self.postMessage({ type: "error", reason: error.reason || "read", message: String(error) })
    }
  }
}
