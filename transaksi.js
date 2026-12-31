// Transaksi: ganti filter tanpa memuat ulang, panel ubah, dan mode pilih.
// Tanpa skrip ini semua tautan & form tetap bekerja (baris membuka edit.php).
document.addEventListener("DOMContentLoaded", () => {
  const $ = (id) => document.getElementById(id)
  const halaman = document.querySelector("main.transaksi")
  const panel = $("panel")
  const formUbah = $("formUbah")
  const formHapusSatu = $("formHapusSatu")
  const kepalaPilih = halaman.querySelector(".kepala-pilih")
  const hp = window.matchMedia("(max-width: 768px)")
  const menempel = window.matchMedia("(min-width: 1231px)") // panel jadi kolom, bukan laci/lembar
  const rupiah = (n) => (n < 0 ? "− " : "+ ") + "Rp\u00a0" + Math.abs(n).toLocaleString("id-ID")

  const semuaCek = () => Array.from(halaman.querySelectorAll(".cb-item"))
  const barisDari = (el) => el.closest(".tx-row").querySelector(".tx-item")
  let idUbah = null
  let modePilih = false

  /* ---------- Satu keadaan panel: kosong | ubah | pilih ---------- */
  const gambar = () => {
    const cek = semuaCek()
    const dipilih = cek.filter((c) => c.checked)
    const keadaan = dipilih.length || modePilih ? "pilih" : idUbah ? "ubah" : "kosong"
    halaman.dataset.panel = keadaan
    document.body.classList.toggle("mode-pilih", modePilih)
    kepalaPilih.hidden = !modePilih

    cek.forEach((c) => {
      const item = barisDari(c)
      c.closest(".tx-row").classList.toggle("aktif", c.checked || (keadaan === "ubah" && item.dataset.id === idUbah))
    })
    const semua = halaman.querySelector(".cb-all")
    if (semua) {
      semua.checked = dipilih.length > 0 && dipilih.length === cek.length
      semua.indeterminate = dipilih.length > 0 && dipilih.length < cek.length
    }
    const selisih = dipilih.reduce((n, c) => {
      const { tipe, jumlah } = barisDari(c).dataset
      return n + (tipe === "pemasukan" ? -1 : 1) * Number(jumlah)
    }, 0)
    document.querySelectorAll("[data-pilih-jumlah]").forEach((el) => { el.textContent = dipilih.length })
    halaman.querySelector("[data-pilih-selisih]").textContent = rupiah(selisih)
    $("hapusPilihan").disabled = dipilih.length === 0
    kunciLatar(keadaan === "ubah" && !menempel.matches)
  }

  const bersihkanPilihan = () => {
    modePilih = false
    semuaCek().forEach((c) => { c.checked = false })
    gambar()
  }

  /* ---------- Panel ubah ---------- */
  const isi = (nama, nilai, jenis) => {
    const el = formUbah.elements.namedItem(nama)
    el.value = nilai
    el.dispatchEvent(new Event(jenis, { bubbles: true }))
  }
  const bukaUbah = (item) => {
    const { id, tipe, jumlah, kategori, tanggal } = item.dataset
    semuaCek().forEach((c) => { c.checked = false })
    idUbah = formUbah.elements.id.value = formHapusSatu.elements.id.value = id
    isi("tipe", tipe, "change")
    isi("kategori_id", kategori, "change")
    isi("jumlah", jumlah, "input")
    isi("tanggal", tanggal, "change")
    formUbah.elements.keterangan.value = item.querySelector(".tx-title").textContent
    gambar()
    panel.scrollTop = 0
    $("ubahJudul").focus({ preventScroll: true })
  }
  const tutupUbah = () => {
    const item = halaman.querySelector(`.tx-item[data-id="${idUbah}"]`)
    idUbah = null
    gambar()
    if (item) item.focus({ preventScroll: true })
  }

  /* ---------- Tukar isi halaman saat filter berubah ---------- */
  let permintaan
  const muat = async (url, riwayat) => {
    if (permintaan) permintaan.abort()
    permintaan = new AbortController()
    halaman.setAttribute("aria-busy", "true")
    try {
      const respons = await fetch(url, { signal: permintaan.signal })
      const dok = new DOMParser().parseFromString(await respons.text(), "text/html")
      const bagian = Array.from(document.querySelectorAll("[data-muat]"), (lama) => [lama, dok.querySelector(`[data-muat="${lama.dataset.muat}"]`)])
      // Sesi habis atau galat server: biarkan browser membuka halamannya apa adanya
      if (!respons.ok || bagian.some(([, baru]) => !baru)) throw new Error("Jawaban tidak dikenali")
      bagian.forEach(([lama, baru]) => lama.replaceWith(baru))
      if (riwayat) history[riwayat](null, "", url)
      const kembali = "transaksi.php" + new URL(url, location.href).search
      formUbah.elements.kembali.value = formHapusSatu.elements.kembali.value = kembali
      if (!halaman.querySelector(`.tx-item[data-id="${idUbah}"]`)) idUbah = null
      halaman.removeAttribute("aria-busy")
      gambar()
    } catch (e) {
      if (e.name !== "AbortError") location.href = url
    }
  }

  const cari = $("cariTransaksi")
  let jeda
  const jalankanCari = () => {
    clearTimeout(jeda)
    const url = new URL(location.href)
    const kata = cari.q.value.trim()
    if (kata) url.searchParams.set("q", kata)
    else url.searchParams.delete("q")
    url.searchParams.delete("hal")
    if (url.href !== location.href) muat(url.href, "replaceState")
  }
  cari.addEventListener("input", () => {
    clearTimeout(jeda)
    jeda = setTimeout(jalankanCari, 250)
  })
  cari.addEventListener("submit", (e) => {
    e.preventDefault()
    jalankanCari()
  })
  window.addEventListener("popstate", () => {
    cari.q.value = new URL(location.href).searchParams.get("q") || ""
    muat(location.href)
  })

  /* ---------- Klik, centang, tombol ---------- */
  halaman.addEventListener("click", (e) => {
    if (e.ctrlKey || e.metaKey || e.shiftKey) return
    const tukar = e.target.closest("a[data-tukar]")
    if (tukar) {
      e.preventDefault()
      muat(tukar.href, "pushState")
      if (tukar.dataset.tukar === "atas") window.scrollTo(0, 0)
      return
    }
    if (e.target.closest("[data-pilih-batal]")) {
      bersihkanPilihan()
      return
    }
    const item = e.target.closest(".tx-item")
    if (!item) return
    e.preventDefault()
    if (modePilih) {
      const cek = item.parentElement.querySelector(".cb-item")
      cek.checked = !cek.checked
      gambar()
    } else {
      bukaUbah(item)
    }
  })
  halaman.addEventListener("change", (e) => {
    if (e.target.matches(".cb-all")) semuaCek().forEach((c) => { c.checked = e.target.checked })
    if (!e.target.matches(".cb-all, .cb-item")) return
    idUbah = null
    gambar()
  })
  $("pilihMulai").addEventListener("click", () => {
    modePilih = true
    idUbah = null
    gambar()
  })
  $("pilihSemua").addEventListener("click", () => {
    const cek = semuaCek()
    const semua = cek.every((c) => c.checked)
    cek.forEach((c) => { c.checked = !semua })
    gambar()
  })
  $("ubahTutup").addEventListener("click", tutupUbah)
  $("panelTirai").addEventListener("click", tutupUbah)

  // Pemilih periode: tutup saat klik di luar atau Escape
  document.addEventListener("click", (e) => {
    const buka = halaman.querySelector(".periode-pilih[open]")
    if (buka && (!buka.contains(e.target) || e.target === buka)) buka.open = false
  })
  document.addEventListener("keydown", (e) => {
    if (e.key !== "Escape") return
    const buka = halaman.querySelector(".periode-pilih[open]")
    if (buka) {
      buka.open = false
      buka.firstElementChild.focus()
    } else if (halaman.dataset.panel === "pilih") {
      bersihkanPilihan()
    } else if (idUbah) {
      tutupUbah()
    }
  })

  // Mode pilih hanya ada di HP; di layar lebar kotak centang selalu tampil
  hp.addEventListener("change", () => { if (!hp.matches && modePilih) bersihkanPilihan() })
  menempel.addEventListener("change", gambar)

  panel.hidden = false
  $("pilihMulai").hidden = false
  gambar()
})
