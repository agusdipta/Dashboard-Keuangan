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
    unsupported: "Peramban ini belum bisa membaca struk. Perbarui peramban atau pilih Input Manual.",
    read: "Struk gagal dibaca. Coba foto lain atau pilih Input Manual.",
  }
  let activeScan = null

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
    // Alternatif nominal dapat dikoreksi langsung dari form hasil scan.
    reviewNote.after(choice)
    let currentRun = null
    let lastAmount = null
    let submitted = false
    let displayedCandidates = []
    const rupiah = (amount) => "Rp " + amount.toLocaleString("id-ID")
    const say = (message, error = false) => {
      status.textContent = message
      status.classList.toggle("scan-struk-error", error)
    }

    function setMode(mode, focus = false) {
      const photo = mode === "photo"
      panel.hidden = !photo
      fields.hidden = photo
      fields.disabled = photo
      manualButton.hidden = !photo
      photoButton.hidden = photo
      form.dataset.transactionMode = mode
      form.querySelector("[data-transaction-title]").textContent = mode === "review" ? "Periksa transaksi" : "Input Manual"
      reviewNote.hidden = mode !== "review"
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

    candidates.addEventListener("change", () => {
      const selected = displayedCandidates.find((candidate) => candidate.amount === Number(candidates.value))
      if (selected) applyTotal(selected, selected.derived)
    })

    function renderReading(lines) {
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
      if (displayedCandidates.length) applyTotal(displayedCandidates[0], !result.certain)
      else say("Total belum terbaca. Ambil foto baru atau pilih Input Manual.", true)
    }

    manualButton.addEventListener("click", () => {
      if (!currentRun) setMode("manual", true)
    })
    photoButton.addEventListener("click", () => {
      if (!currentRun) setMode("photo")
    })
    form.addEventListener("transaction:open", () => {
      if (!currentRun) {
        setMode("manual")
        form.scrollTop = 0
      }
    })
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
      progress.hidden = false
      progress.removeAttribute("value")
      cancel.hidden = false
      say("Menyiapkan scan…")

      const run = {}
      currentRun = activeScan = run
      // Jaga isian selama scan agar hasilnya tidak menimpa edit yang sedang diketik.
      const controls = Array.from(form.querySelectorAll("input, select, textarea, button"))
        .filter((control) => control !== cancel && !control.disabled)
      controls.forEach((control) => { control.disabled = true })
      panel.setAttribute("aria-busy", "true")
      let worker
      let stall
      try {
        const lines = await new Promise((resolve, reject) => {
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
            const started = performance.now()
            worker = new Worker(WORKER)
            // Tanpa keterangan berarti berkas worker-nya sendiri yang gagal diunduh.
            worker.onerror = (event) => fail(event.message ? "read" : "network")
            worker.onmessage = ({ data }) => {
              alive()
              if (data.type === "lines") resolve(data.lines)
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
        renderReading(lines)
      } catch {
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
      if (currentRun || submitted || fields.hidden) {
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
