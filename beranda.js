// Beranda: penunjuk grafik, saring riwayat, samarkan saldo, pintasan catat, dan jatuhkan foto struk.
// Semuanya tambahan di atas HTML dari server; tanpa skrip ini halaman tetap bisa dipakai.
document.addEventListener("DOMContentLoaded", () => {
  const $ = (id) => document.getElementById(id)
  const rupiah = (n) => "Rp\u00a0" + Math.round(n).toLocaleString("id-ID")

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

  /* ---------- Grafik: sorot atau geser untuk melihat angka per tanggal ---------- */
  document.querySelectorAll("[data-grafik]").forEach((el) => {
    const d = JSON.parse(el.dataset.grafik)
    const pilih = el.querySelector("[data-grafik-pilih]")
    const tip = el.querySelector("[data-grafik-tip]")
    const tegak = el.querySelector("[data-grafik-tegak]")
    const titik = { ini: el.querySelector("[data-grafik-ini]"), lalu: el.querySelector("[data-grafik-lalu]") }
    const taruh = (t, hari, nilai) => {
      t.hidden = nilai === undefined
      if (t.hidden) return
      t.style.left = ((hari - 1) / (d.panjang - 1)) * 100 + "%"
      t.style.top = 100 - (nilai / d.atas) * 100 + "%"
    }
    const isi = (hari) => {
      const ini = d.ini[hari - 1]
      // Bulan lalu bisa lebih pendek: setelah hari terakhirnya, totalnya tetap
      const lalu = d.lalu.length ? d.lalu[Math.min(hari, d.lalu.length) - 1] : undefined
      const baris = [`${hari} ${d.namaIni}`]
      if (ini === undefined) baris.push("Belum terjadi")
      else baris.push(`Total ${rupiah(ini)}`)
      if (lalu !== undefined) baris.push(`${d.namaLalu} ${rupiah(lalu)}`)
      if (ini !== undefined) baris.push(`Hari itu ${rupiah(ini - (d.ini[hari - 2] || 0))}`)
      return { ini, lalu, baris }
    }
    const tunjuk = (hari) => {
      const { ini, lalu, baris } = isi(hari)
      const x = ((hari - 1) / (d.panjang - 1)) * 100
      taruh(titik.ini, hari, ini)
      taruh(titik.lalu, hari, lalu)
      tegak.hidden = tip.hidden = false
      tegak.style.left = tip.style.left = x + "%"
      tip.classList.toggle("kiri", x > 55)
      tip.replaceChildren(...baris.map((teks, i) => {
        const p = document.createElement(i ? "span" : "b")
        p.textContent = teks
        return p
      }))
    }
    const lepas = () => {
      tegak.hidden = tip.hidden = titik.lalu.hidden = true
      taruh(titik.ini, d.ini.length, d.ini.at(-1))
    }
    const umumkan = () => pilih.setAttribute("aria-valuetext", isi(Number(pilih.value)).baris.join(", "))

    pilih.hidden = false
    umumkan()
    pilih.addEventListener("pointermove", (e) => {
      const k = pilih.getBoundingClientRect()
      const hari = Math.round(((e.clientX - k.left) / k.width) * (d.panjang - 1)) + 1
      tunjuk(Math.min(d.panjang, Math.max(1, hari)))
    })
    pilih.addEventListener("pointerleave", lepas)
    pilih.addEventListener("blur", lepas)
    pilih.addEventListener("input", () => {
      const hari = Number(pilih.value)
      umumkan()
      tunjuk(hari)
      Object.assign(saring, { hari, kategori: null, nama: `${hari} ${d.namaIni}` })
      terapkan()
    })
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
