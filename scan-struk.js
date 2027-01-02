/* Alur scan struk: foto dibaca di perangkat ini oleh scan-worker.js, lalu totalnya mengisi draf. Foto tidak diunggah. */
;(function () {
  const WORKER = document.currentScript.dataset.worker
  // Cukup untuk membaca struk panjang, tetapi tetap ringan untuk memori HP.
  const MAX_PIXELS = 4000000
  // Pratinjau tampil paling tinggi 180 piksel; tiga kalinya cukup untuk layar HP yang rapat.
  const PREVIEW_HEIGHT = 540
  // Tidak ada kemajuan selama ini berarti unduhan atau pembacaannya macet.
  const STALL_LIMIT = 60000
  const FAILURES = {
    image: "Gambar tidak bisa dibuka. Pilih foto lain.",
    network: "Mesin baca gagal diunduh. Periksa internet, lalu pilih gambar lagi.",
    unsupported: "Peramban ini belum bisa membaca struk. Perbarui peramban atau pilih Ketik manual.",
    read: "Struk gagal dibaca. Coba foto lain atau pilih Ketik manual.",
  }
  const hp = window.matchMedia("(max-width: 768px)")
  let activeScan = null

  // Angka di foto struk dan angka di kotak Rp adalah angka yang sama: salinannya terbang dari satu ke yang lain.
  function terbang(teks, asal, input) {
    if (!input.animate || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return
    const tujuan = input.getBoundingClientRect()
    const huruf = getComputedStyle(input)
    const salinan = document.createElement("span")
    salinan.className = "angka-terbang"
    salinan.setAttribute("aria-hidden", "true")
    salinan.textContent = teks
    salinan.style.left = tujuan.left + parseFloat(huruf.paddingLeft) + "px"
    salinan.style.top = tujuan.top + tujuan.height / 2 + "px"
    salinan.style.fontSize = huruf.fontSize
    document.body.appendChild(salinan)
    const { backgroundColor, color } = getComputedStyle(salinan)
    const akhir = salinan.getBoundingClientRect()
    const gerak = { duration: 460, easing: "cubic-bezier(0.3, 0, 0.1, 1)" }
    const geser = `translate(${asal.left - tujuan.left - parseFloat(huruf.paddingLeft)}px, ${asal.top + asal.height / 2 - akhir.top - akhir.height / 2}px)`
    input.animate({ color: ["transparent", "transparent"] }, gerak)
    const terbangnya = salinan.animate([
      { transform: `${geser} scale(${asal.height / (akhir.height || 1)})`, backgroundColor, color },
      { backgroundColor, color, offset: 0.7 },
      { transform: "none", backgroundColor: "transparent", color: huruf.color },
    ], gerak)
    terbangnya.onfinish = terbangnya.oncancel = () => salinan.remove()
  }

  // Foto menjadi piksel RGBA dan pratinjau kecil. Arah foto dari kamera sudah diterapkan oleh <img>.
  async function readPhoto(file) {
    const url = URL.createObjectURL(file)
    const img = new Image()
    const canvas = document.createElement("canvas")
    const ctx = canvas.getContext("2d", { willReadFrequently: true })
    const draw = (scale) => {
      canvas.width = Math.max(1, Math.round(img.naturalWidth * Math.min(1, scale)))
      canvas.height = Math.max(1, Math.round(img.naturalHeight * Math.min(1, scale)))
      ctx.fillStyle = "#fff"
      ctx.fillRect(0, 0, canvas.width, canvas.height)
      ctx.imageSmoothingQuality = "high"
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
    }
    try {
      img.src = url
      await img.decode()
      draw(Math.sqrt(MAX_PIXELS / (img.naturalWidth * img.naturalHeight)))
      const { data, width, height } = ctx.getImageData(0, 0, canvas.width, canvas.height)
      draw(PREVIEW_HEIGHT / img.naturalHeight)
      return { image: { data, width, height }, preview: canvas.toDataURL("image/jpeg") }
    } catch (error) {
      throw Object.assign(error, { reason: "image" })
    } finally {
      // Foto 12 megapiksel memakan sekitar 50 MB. Safari menahannya sampai gambar dan kanvasnya dilepas.
      img.removeAttribute("src")
      canvas.width = canvas.height = 1
      URL.revokeObjectURL(url)
    }
  }

  function attachScanner(panel) {
    const form = panel.closest("form")
    const field = (name) => form.elements.namedItem(name)
    const status = panel.querySelector("[data-scan-status]")
    const progress = panel.querySelector("[data-scan-progress]")
    const preview = panel.querySelector("[data-scan-preview]")
    const details = panel.querySelector("[data-scan-details]")
    const output = panel.querySelector("[data-scan-text]")
    const choice = panel.querySelector("[data-scan-choice]")
    const candidates = panel.querySelector("[data-scan-candidates]")
    const cancel = panel.querySelector("[data-scan-cancel]")
    const checks = panel.querySelector("[data-scan-checks]")
    const checkList = panel.querySelector("[data-scan-check-list]")
    const fields = form.querySelector("[data-transaction-fields]")
    const manualButton = form.querySelector("[data-transaction-manual]")
    const photoButton = form.querySelector("[data-transaction-photo]")
    const reviewNote = form.querySelector("[data-transaction-summary]")
    const hasil = panel.querySelector("[data-scan-hasil]")
    const total = panel.querySelector("[data-scan-total]")
    const pakai = panel.querySelector("[data-scan-pakai]")
    const stabilo = panel.querySelector("[data-scan-stabilo]")
    const tutup = panel.querySelector("[data-scan-tutup]")
    // Di Beranda HP panel ini melayang sebagai lembar di atas isian; selain itu ia menggantikan isiannya.
    const melayang = () => hp.matches && !form.closest(".sheet-tambah")
    let currentRun = null
    let lastAmount = null
    let submitted = false
    let displayedCandidates = []
    let dipilih = null
    let lines = []
    const rupiah = (amount) => "Rp " + amount.toLocaleString("id-ID")
    const say = (message, error = false) => {
      status.textContent = message
      status.classList.toggle("scan-struk-error", error)
    }

    // siap = pilih foto, baca = sedang dibaca, hasil = total menunggu dipakai (HP saja)
    function setTahap(tahap) {
      panel.dataset.tahap = tahap
      hasil.hidden = tahap !== "hasil"
      panel.querySelector("[data-scan-judul]").textContent = tahap === "hasil" ? "Hasil foto struk" : "Catat dari struk"
    }

    function setMode(mode, focus = false) {
      const photo = mode === "photo"
      panel.hidden = !photo && !melayang()
      fields.hidden = photo && !melayang()
      for (const [nama, nilai] of [["role", "dialog"], ["aria-modal", "true"], ["aria-label", "Foto struk"]]) {
        if (melayang()) panel.setAttribute(nama, nilai)
        else panel.removeAttribute(nama)
      }
      fields.disabled = photo
      manualButton.hidden = !photo
      photoButton.hidden = photo
      form.dataset.transactionMode = mode
      form.querySelector("[data-transaction-title]").textContent = mode === "review" ? "Periksa transaksi" : "Input Manual"
      // Di HP totalnya sudah diperiksa di sebelah fotonya
      reviewNote.hidden = mode !== "review" || hp.matches
      form.dispatchEvent(new CustomEvent("transaction:mode", { detail: mode }))
      if (focus) field("jumlah").focus()
    }

    function applyTotal({ amount, evidence }, suggested) {
      field("tipe").value = "pengeluaran"
      field("tipe").dispatchEvent(new Event("change", { bubbles: true }))
      field("jumlah").value = amount.toLocaleString("id-ID")
      field("jumlah").dispatchEvent(new Event("input", { bubbles: true }))
      lastAmount = amount
      if (!field("keterangan").value.trim()) field("keterangan").value = "Belanja dari struk"
      say(suggested ? `Saran total ${rupiah(amount)} sudah diisi. ${evidence ? evidence + " " : ""}Cocokkan dengan struk sebelum Simpan.`
        : `Total terbaca ${rupiah(amount)} sudah diisi. Bisa dikoreksi sebelum Simpan.`)
      reviewNote.textContent = status.textContent
      setMode("review")
    }

    // Tandai baris asal nominal pada foto. Letaknya dalam piksel foto yang dibaca; pratinjaunya sebanding.
    function tandai({ line }) {
      stabilo.hidden = true
      const baris = lines[line]
      if (!baris || !baris.from) return
      const { width, height } = lines.foto
      const dx = baris.to[0] - baris.from[0]
      const dy = baris.to[1] - baris.from[1]
      Object.assign(stabilo.style, {
        left: baris.from[0] / width * 100 + "%",
        top: baris.from[1] / height * 100 + "%",
        width: Math.hypot(dx, dy) / width * 100 + "%",
        height: baris.height / height * 100 + "%",
        transform: `translateY(-50%) rotate(${Math.atan2(dy, dx)}rad)`,
      })
      void stabilo.offsetWidth // mulai lagi goresannya bila nominal lain dipilih
      stabilo.hidden = false
    }

    function tunjukkan(candidate, suggested) {
      dipilih = { candidate, suggested }
      total.textContent = candidate.amount.toLocaleString("id-ID")
      panel.querySelector("[data-scan-saran]").textContent = suggested
        ? `Saran total. ${candidate.evidence ? candidate.evidence + " " : ""}Cocokkan dengan struk.` : "Total terbaca"
      say(`${suggested ? "Saran total" : "Total terbaca"} ${rupiah(candidate.amount)}.`)
      tandai(candidate)
    }

    candidates.addEventListener("change", () => {
      const selected = displayedCandidates.find((candidate) => candidate.amount === Number(candidates.value))
      if (!selected) return
      if (panel.dataset.tahap === "hasil" && form.dataset.transactionMode === "photo") tunjukkan(selected, selected.derived)
      else applyTotal(selected, selected.derived)
    })

    pakai.addEventListener("click", () => {
      const asal = total.getBoundingClientRect()
      applyTotal(dipilih.candidate, dipilih.suggested)
      terbang(total.textContent, asal, field("jumlah"))
      // Bukan ke kolom teks: keyboard HP akan menutupi Simpan
      form.querySelector(".transaction-save").focus({ preventScroll: true })
    })

    function renderReading() {
      const result = window.ReceiptParser.findTotal(lines)
      output.textContent = lines.map((line) => line.text).join("\n") || "Tidak ada teks yang terbaca."
      details.hidden = false
      // Pilihan lain hanya membingungkan bila totalnya sudah pasti.
      displayedCandidates = result.certain ? result.candidates.slice(0, 1) : result.candidates
      for (const { amount, evidence } of displayedCandidates) {
        if (!evidence) continue
        const item = document.createElement("li")
        item.textContent = `${rupiah(amount)}: ${evidence}`
        checkList.appendChild(item)
      }
      checks.hidden = !checkList.children.length
      if (displayedCandidates.length > 1) {
        displayedCandidates.forEach(({ amount, derived }) => candidates.add(new Option(`${rupiah(amount)} (${derived ? "perkiraan" : "baris total"})`, amount)))
        choice.hidden = false
      }
      // Pilihan nominal lain berada di sebelah angkanya: di lembar foto pada HP, di isian pada layar lebar.
      if (hp.matches) panel.querySelector(".scan-struk-total").after(choice)
      else reviewNote.after(choice)
      setTahap(displayedCandidates.length && hp.matches ? "hasil" : "siap")
      if (panel.dataset.tahap === "hasil") tunjukkan(displayedCandidates[0], !result.certain)
      else if (displayedCandidates.length) applyTotal(displayedCandidates[0], !result.certain)
      else say("Total belum terbaca. Ambil foto baru atau pilih Ketik manual.", true)
    }

    manualButton.addEventListener("click", () => {
      if (!currentRun) setMode("manual", true)
    })
    photoButton.addEventListener("click", () => {
      if (!currentRun) setMode("photo")
    })
    panel.querySelector("[data-scan-manual]").addEventListener("click", () => manualButton.click())
    // Di lembar halaman lain, tombol ini menutup seluruh lembarnya (partial_mobilenav.php)
    if (!form.closest(".sheet-tambah")) tutup.addEventListener("click", () => {
      cancelScan("Scan dibatalkan.")
      setMode("manual")
    })
    hp.addEventListener("change", () => setMode(form.dataset.transactionMode))
    setTahap("siap")
    setMode("manual")

    async function scan(file) {
      if (!file) return
      // Gambar juga bisa dijatuhkan saat form terbuka; pesan di bawah ini hanya terlihat di mode foto.
      setMode("photo")
      if (activeScan) {
        say("Scan lain masih berjalan. Tunggu selesai atau batalkan scan tersebut.")
        return
      }
      if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
        say("Pilih gambar JPG, PNG, atau WebP. Ubah foto HEIC ke JPG terlebih dahulu.", true)
        return
      }
      if (!file.size || file.size > 10 * 1024 * 1024) {
        say("Ukuran gambar harus lebih dari 0 dan maksimal 10 MB.", true)
        return
      }

      // Mode struk tetap pengeluaran bila scan gagal dan jumlah diisi manual.
      field("tipe").value = "pengeluaran"
      field("tipe").dispatchEvent(new Event("change", { bubbles: true }))
      if (lastAmount !== null && Number(field("jumlah").value.replace(/\D/g, "")) === lastAmount) {
        field("jumlah").value = ""
      }
      lastAmount = null
      preview.hidden = true
      output.textContent = ""
      details.hidden = true
      details.open = false
      choice.hidden = true
      candidates.replaceChildren()
      displayedCandidates = []
      checks.hidden = true
      checkList.replaceChildren()
      stabilo.hidden = true
      setTahap("baca")
      progress.hidden = false
      progress.removeAttribute("value")
      cancel.hidden = false
      say("Menyiapkan scan…")

      const run = {}
      currentRun = activeScan = run
      // Jaga isian selama scan agar hasilnya tidak menimpa edit yang sedang diketik.
      const controls = Array.from(form.querySelectorAll("input, select, textarea, button"))
        .filter((control) => control !== cancel && control !== tutup && !control.disabled)
      controls.forEach((control) => { control.disabled = true })
      panel.setAttribute("aria-busy", "true")
      let worker
      let stall
      try {
        lines = await new Promise((resolve, reject) => {
          run.stop = (message) => {
            run.message = message
            reject(new Error(message))
          }
          const fail = (reason) => run.stop(FAILURES[reason] || FAILURES.read)
          const alive = () => {
            clearTimeout(stall)
            stall = setTimeout(() => run.stop("Scan terlalu lama. Ambil foto baru atau isi jumlah manual."), STALL_LIMIT)
          }
          alive()
          readPhoto(file).then((photo) => {
            if (currentRun !== run) return
            preview.src = photo.preview
            preview.hidden = false
            const ukuran = { width: photo.image.width, height: photo.image.height }
            const started = performance.now()
            worker = new Worker(WORKER)
            // Tanpa keterangan berarti berkas worker-nya sendiri yang gagal diunduh.
            worker.onerror = (event) => fail(event.message ? "read" : "network")
            worker.onmessage = ({ data }) => {
              alive()
              if (data.type === "lines") resolve(Object.assign(data.lines, { foto: ukuran }))
              else if (data.type === "error") {
                console.warn(data.message)
                fail(data.reason)
              } else {
                // Selama letak tulisan masih dicari belum ada angkanya; bilah tanpa nilai bergerak sendiri.
                if (data.ratio) progress.value = data.ratio * 100
                else progress.removeAttribute("value")
                // Mesin baca yang sudah tersimpan di peramban biasanya siap sebelum pesannya sempat perlu.
                const message = data.stage === "read" ? "Membaca struk…"
                  : performance.now() - started > 700 ? "Menyiapkan mesin baca. Scan pertama mengunduh sekitar 4 MB…" : status.textContent
                if (message !== status.textContent) say(message)
              }
            }
            worker.postMessage({ image: photo.image }, [photo.image.data.buffer])
          }).catch((error) => fail(error.reason))
        })
        renderReading()
      } catch {
        setTahap("siap")
        say(run.message || FAILURES.read, !run.cancelled)
      } finally {
        clearTimeout(stall)
        // Menghentikan worker juga mengembalikan semua memorinya.
        if (worker) worker.terminate()
        controls.forEach((control) => { control.disabled = false })
        progress.hidden = true
        cancel.hidden = true
        panel.removeAttribute("aria-busy")
        currentRun = activeScan = null
        if (panel.dataset.tahap === "hasil") pakai.focus({ preventScroll: true })
      }
    }

    function cancelScan(message) {
      if (!currentRun) return
      currentRun.cancelled = true
      currentRun.stop(message)
    }
    cancel.addEventListener("click", () => cancelScan("Scan dibatalkan. Kamu bisa memilih gambar lagi atau mengisi transaksi manual."))
    for (const source of ["camera", "upload"]) {
      const input = panel.querySelector(`[data-scan-${source}-input]`)
      panel.querySelector(`[data-scan-${source}]`).addEventListener("click", () => input.click())
      input.addEventListener("change", () => {
        const file = input.files[0]
        input.value = ""
        scan(file)
      })
    }

    form.addEventListener("submit", (event) => {
      if (currentRun || submitted || form.dataset.transactionMode === "photo") {
        event.preventDefault()
        event.stopImmediatePropagation()
        return
      }
      submitted = true
      form.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = true })
    }, true)
    window.addEventListener("pageshow", () => {
      if (!submitted) return
      submitted = false
      form.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = false })
    })
    window.addEventListener("pagehide", () => cancelScan("Scan dibatalkan karena halaman ditutup."))
  }

  document.querySelectorAll("[data-scan-struk]").forEach(attachScanner)
})()
