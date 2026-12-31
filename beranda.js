// Beranda: saring riwayat, samarkan saldo, pintasan catat, dan jatuhkan foto struk.
// Semuanya tambahan di atas HTML dari server; tanpa skrip ini halaman tetap bisa dipakai.
document.addEventListener("DOMContentLoaded", () => {
  const $ = (id) => document.getElementById(id)

  /* ---------- Riwayat: disaring lewat grafik, kategori, atau kolom cari ---------- */
  const riwayat = $("riwayat")
  const cari = $("cariRiwayat")
  const saringHapus = $("saringHapus")
  const barisKategori = document.querySelectorAll("[data-saring-kategori]")
  const saring = { hari: "", kategori: null, nama: "" }

  const terapkan = () => {
    const kata = cari.q.value.trim().toLowerCase()
    const aktif = saring.hari !== "" || saring.kategori !== null
    const disaring = aktif || kata !== ""
    let tampil = 0
    riwayat.querySelectorAll(".tx-hari").forEach((hari) => {
      let ada = false
      hari.querySelectorAll(".tx-row").forEach((baris) => {
        const { tanggal, kategori, tipe } = baris.firstElementChild.dataset
        const cocok = disaring
          ? (saring.hari === "" || Number(tanggal.slice(8)) === saring.hari) &&
            (saring.kategori === null || (tipe === "pengeluaran" && kategori === saring.kategori)) &&
            baris.textContent.toLowerCase().includes(kata)
          : !("lebih" in baris.dataset)
        baris.hidden = !cocok
        ada ||= cocok
        tampil += cocok
      })
      hari.hidden = !ada
    })
    $("riwayatKosong").hidden = !disaring || tampil > 0
    saringHapus.hidden = !aktif
    saringHapus.firstElementChild.textContent = saring.nama
    saringHapus.setAttribute("aria-label", `Hapus saringan ${saring.nama}`)
    if ($("lihatSemua")) $("lihatSemua").hidden = aktif
    barisKategori.forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.saringKategori === saring.kategori)))
  }

  barisKategori.forEach((b) => b.addEventListener("click", () => {
    const lepas = saring.kategori === b.dataset.saringKategori
    Object.assign(saring, { hari: "", kategori: lepas ? null : b.dataset.saringKategori, nama: b.dataset.nama })
    terapkan()
  }))
  saringHapus.addEventListener("click", () => {
    Object.assign(saring, { hari: "", kategori: null })
    terapkan()
  })
  cari.addEventListener("input", terapkan)
  terapkan()

  /* ---------- Grafik (grafik.js): tanggal yang dipilih menyaring riwayat ---------- */
  document.addEventListener("grafik:pilih", ({ detail: { hari, teks } }) => {
    Object.assign(saring, { hari, kategori: null, nama: teks })
    terapkan()
  })

  /* ---------- Samarkan saldo (diingat di perangkat ini) ---------- */
  const mata = $("saldoMata")
  const akar = document.documentElement
  const gambarMata = () => {
    const samar = akar.classList.contains("saldo-samar")
    mata.firstElementChild.className = samar ? "fas fa-eye-slash" : "fas fa-eye"
    mata.setAttribute("aria-label", samar ? "Tampilkan saldo" : "Sembunyikan saldo")
  }
  mata.hidden = false
  gambarMata()
  mata.addEventListener("click", () => {
    const samar = akar.classList.toggle("saldo-samar")
    try {
      localStorage.setItem("saldoSamar", samar ? "1" : "0")
    } catch (e) {
      /* localStorage tidak tersedia */
    }
    gambarMata()
  })

  /* ---------- Catat cepat ---------- */
  const form = document.querySelector(".catat-cepat form")
  const { tipe, jumlah, keterangan, kategori_id: kategori } = form.elements
  const isi = (el, nilai, jenis) => {
    el.value = nilai
    el.dispatchEvent(new Event(jenis, { bubbles: true }))
  }
  const sering = form.querySelector("[data-sering]")
  if (sering) {
    sering.hidden = false
    sering.addEventListener("click", (e) => {
      const b = e.target.closest("button")
      if (!b) return
      isi(tipe, b.dataset.tipe, "change")
      isi(kategori, b.dataset.kategori, "change")
      isi(jumlah, b.dataset.jumlah, "input")
      keterangan.value = b.dataset.keterangan
      form.querySelector(".transaction-save").focus({ preventScroll: true })
    })
  }

  // Foto struk dijatuhkan atau dipilih: teruskan ke input yang sudah dipakai scan-struk.js
  const jatuh = $("strukJatuh")
  const unggah = form.querySelector("[data-scan-upload-input]")
  jatuh.hidden = false
  jatuh.addEventListener("click", () => unggah.click())
  jatuh.addEventListener("dragover", (e) => {
    e.preventDefault()
    jatuh.classList.add("siap")
  })
  jatuh.addEventListener("dragleave", () => jatuh.classList.remove("siap"))
  jatuh.addEventListener("drop", (e) => {
    e.preventDefault()
    jatuh.classList.remove("siap")
    if (!e.dataTransfer.files.length) return
    unggah.files = e.dataTransfer.files
    unggah.dispatchEvent(new Event("change", { bubbles: true }))
  })

  // "Catat" di sidebar halaman lain menuju index.php#catat
  // Tandanya dibuang dulu: browser memindahkan fokus lagi saat memproses #catat
  if (location.hash === "#catat") {
    history.replaceState(null, "", location.pathname)
    jumlah.focus()
  }
})
