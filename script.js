/** Nominal rupiah dalam kata, seperti di kuitansi: 25000 -> "dua puluh lima ribu rupiah". */
function terbilangRupiah(nilai) {
  const satuan = ["", "satu", "dua", "tiga", "empat", "lima", "enam", "tujuh", "delapan", "sembilan", "sepuluh", "sebelas"]
  const tingkat = [[1e12, "triliun"], [1e9, "miliar"], [1e6, "juta"], [1e3, "ribu"]]
  const sambung = (depan, sisa) => (sisa ? depan + " " + eja(sisa) : depan)
  const eja = (x) => {
    if (x < 12) return satuan[x]
    if (x < 20) return eja(x - 10) + " belas"
    if (x < 100) return sambung(eja(Math.floor(x / 10)) + " puluh", x % 10)
    if (x < 200) return sambung("seratus", x - 100)
    if (x < 1000) return sambung(eja(Math.floor(x / 100)) + " ratus", x % 100)
    if (x < 2000) return sambung("seribu", x - 1000)
    const [besar, nama] = tingkat.find(([b]) => x >= b)
    return sambung(eja(Math.floor(x / besar)) + " " + nama, x % besar)
  }
  const n = Math.trunc(Number(nilai))
  if (!Number.isFinite(n)) return ""
  if (n === 0) return "nol rupiah"
  return (n < 0 ? "minus " : "") + eja(Math.abs(n)) + " rupiah"
}

if (typeof module !== "undefined" && module.exports) module.exports = { terbilangRupiah }

/** Bekukan halaman di belakang lembar/laci, lalu kembalikan ke posisi semula. */
function kunciLatar(kunci) {
  if (kunci === document.body.classList.contains("sheet-lock")) return
  if (kunci) document.body.style.top = -window.scrollY + "px"
  const posisi = -parseInt(document.body.style.top || "0", 10)
  document.body.classList.toggle("sheet-lock", kunci)
  document.documentElement.classList.toggle("sheet-lock", kunci)
  if (!kunci) {
    document.body.style.top = ""
    window.scrollTo(0, posisi)
  }
}

/**
 * Tukar bagian [data-muat] halaman ini dengan isinya di url, tanpa memuat ulang.
 * riwayat: "pushState" | "replaceState" | undefined; nama: hanya bagian tertentu.
 * Hasilnya true bila isi sudah tertukar. Galat apa pun membuka url seperti tautan biasa.
 */
let permintaanMuat = null
async function tukarBagian(url, riwayat, nama) {
  if (permintaanMuat) permintaanMuat.abort()
  const ini = (permintaanMuat = new AbortController())
  const halaman = document.querySelector("main")
  halaman.setAttribute("aria-busy", "true")
  try {
    const respons = await fetch(url, { signal: ini.signal })
    const dok = new DOMParser().parseFromString(await respons.text(), "text/html")
    const bagian = Array.from(document.querySelectorAll("[data-muat]"))
      .filter((lama) => !nama || nama.includes(lama.dataset.muat))
      .map((lama) => [lama, dok.querySelector(`[data-muat="${lama.dataset.muat}"]`)])
    // Sesi habis atau galat server: biarkan browser membuka halamannya apa adanya
    if (!respons.ok || bagian.some(([, baru]) => !baru)) throw new Error("Jawaban tidak dikenali")
    bagian.forEach(([lama, baru]) => lama.replaceWith(baru))
    if (riwayat) history[riwayat](null, "", url)
    halaman.removeAttribute("aria-busy")
    document.dispatchEvent(new Event("isi-baru"))
    return true
  } catch (e) {
    if (e.name !== "AbortError") location.href = url
    return false
  }
}

if (typeof document !== "undefined") document.addEventListener("DOMContentLoaded", () => {
  // Auto pemisah ribuan pada input .js-rupiah (ketik 600000 -> tampil 600.000).
  // Saat form dikirim, nilainya dikembalikan ke angka polos (600000).
  const kelompokRibuan = (digits) => digits.replace(/\B(?=(\d{3})+(?!\d))/g, ".")

  function pasangFormatRupiah(inp) {
    const format = () => {
      const caret = inp.selectionStart ?? inp.value.length
      const digitSebelumCaret = inp.value.slice(0, caret).replace(/\D/g, "").length
      const digits = inp.value.replace(/\D/g, "").replace(/^0+(?=\d)/, "")
      inp.value = digits ? kelompokRibuan(digits) : ""

      // Kembalikan posisi kursor mengikuti jumlah digit sebelumnya
      let terlihat = 0
      let pos = inp.value.length
      if (digitSebelumCaret === 0) {
        pos = 0
      } else {
        for (let i = 0; i < inp.value.length; i++) {
          if (/\d/.test(inp.value[i])) {
            terlihat++
            if (terlihat === digitSebelumCaret) {
              pos = i + 1
              break
            }
          }
        }
      }
      try {
        inp.setSelectionRange(pos, pos)
      } catch (e) {
        /* input belum fokus */
      }
    }

    inp.addEventListener("input", format)
    if (inp.value) format()

    const form = inp.closest("form")
    if (form && !form.dataset.rupiahBound) {
      form.dataset.rupiahBound = "1"
      form.addEventListener("submit", () => {
        form.querySelectorAll("input.js-rupiah").forEach((el) => {
          el.value = el.value.replace(/\D/g, "")
        })
      })
    }
  }

  document.querySelectorAll("input.js-rupiah").forEach(pasangFormatRupiah)

  // Terbilang: kotak Rp dibaca ulang dalam kata, di bawah input atau di angka laporan
  const kata = (n) => {
    const t = terbilangRupiah(n)
    return t.charAt(0).toUpperCase() + t.slice(1)
  }
  document.querySelectorAll("[data-terbilang-for]").forEach((el) => {
    const inp = document.getElementById(el.dataset.terbilangFor)
    if (!inp) return
    const tulis = () => {
      const digits = inp.value.replace(/\D/g, "")
      el.textContent = digits ? kata(digits) : ""
    }
    inp.addEventListener("input", tulis)
    tulis()
  })
  const tulisTerbilang = () => document.querySelectorAll("[data-terbilang]").forEach((el) => {
    el.textContent = kata(el.dataset.terbilang)
  })
  document.addEventListener("isi-baru", tulisTerbilang)
  tulisTerbilang()

  // Pemilih periode: tutup saat klik di luar atau Escape
  const periodeTerbuka = () => document.querySelector(".periode-pilih[open]")
  document.addEventListener("click", (e) => {
    const buka = periodeTerbuka()
    if (buka && (!buka.contains(e.target) || e.target === buka)) buka.open = false
  })
  document.addEventListener("keydown", (e) => {
    const buka = e.key === "Escape" && periodeTerbuka()
    if (!buka) return
    e.stopImmediatePropagation() // Escape ini hanya untuk pemilih periode, bukan panel di belakangnya
    buka.open = false
    buka.firstElementChild.focus()
  })

  // "Hari ini" / "Kemarin" / "14 Des" untuk tombol tanggal di samping Simpan
  const isoLokal = (d) => [d.getFullYear(), String(d.getMonth() + 1).padStart(2, "0"), String(d.getDate()).padStart(2, "0")].join("-")
  const labelTanggal = (nilai) => {
    const kini = new Date()
    if (nilai === isoLokal(kini)) return "Hari ini"
    kini.setDate(kini.getDate() - 1)
    if (nilai === isoLokal(kini)) return "Kemarin"
    const d = new Date(nilai + "T00:00:00")
    return Number.isNaN(d.getTime()) ? "Pilih tanggal" : d.toLocaleDateString("id-ID", { day: "numeric", month: "short" })
  }

  // Form transaksi: tombol jenis + chip kategori/tanggal mengisi <select>/<input> asli.
  document.querySelectorAll("[data-transaction-fields]").forEach((fs) => {
    const { tipe, jumlah, kategori_id: kat, tanggal: tgl } = fs.form.elements
    const toggle = fs.querySelector("[data-tipe-toggle]")
    const katChips = fs.querySelector("[data-kategori-chips]")
    const tglTeks = fs.querySelector("[data-tanggal-teks]")
    const nol = fs.querySelector("[data-tambah-nol]")
    const semuaKategori = Array.from(kat.options).slice(1)
    const pilih = (el, value) => {
      el.value = value
      el.dispatchEvent(new Event("change", { bubbles: true }))
    }

    // Pilihan kategori mengikuti jenis transaksi
    const saringKategori = () => {
      const sebelumnya = kat.value
      kat.replaceChildren(kat.options[0], ...semuaKategori.filter((o) => o.dataset.tipe === tipe.value))
      kat.value = sebelumnya
      if (kat.selectedIndex < 0) kat.value = ""
    }

    // Di Beranda HP chip kategori berupa satu baris yang digeser: bawa pilihan ke tengah
    const geserKePilihan = () => {
      const c = katChips.querySelector('[aria-pressed="true"]')
      if (!c) return
      const kotak = katChips.getBoundingClientRect()
      const chip = c.getBoundingClientRect()
      katChips.scrollLeft += chip.left + chip.width / 2 - kotak.left - kotak.width / 2
    }

    const sync = () => {
      fs.dataset.tipe = tipe.value
      toggle.querySelectorAll("button").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.value === tipe.value)))
      let ada = false
      katChips.querySelectorAll(".chip").forEach((c) => {
        c.hidden = c.dataset.tipe !== tipe.value
        ada ||= !c.hidden
        c.setAttribute("aria-pressed", String(c.dataset.value === kat.value))
      })
      katChips.querySelector("[data-kategori-empty]").hidden = ada
      tglTeks.lastElementChild.textContent = labelTanggal(tgl.value)
      geserKePilihan()
    }

    toggle.addEventListener("click", (e) => {
      const b = e.target.closest("button")
      if (b && b.dataset.value !== tipe.value) pilih(tipe, b.dataset.value)
    })
    katChips.addEventListener("click", (e) => {
      const c = e.target.closest(".chip")
      if (c) pilih(kat, kat.value === c.dataset.value ? "" : c.dataset.value)
    })
    // Layar sentuh membuka pemilih tanggal sendiri; mouse perlu showPicker()
    if (window.matchMedia("(pointer: fine)").matches) {
      tgl.addEventListener("click", () => {
        try {
          tgl.showPicker()
        } catch (e) {
          /* browser lama: input tetap bisa diketik */
        }
      })
    }
    // Tanda "kosong" menukar tombol Struk <-> 000 dan membuka isian lanjutan di Beranda HP
    const tandaiKosong = () => {
      const kosong = String(!jumlah.value.trim())
      if (kosong === fs.dataset.kosong) return
      fs.dataset.kosong = kosong
      geserKePilihan()
    }
    jumlah.addEventListener("input", tandaiKosong)
    nol.addEventListener("pointerdown", (e) => e.preventDefault()) // jangan tutup keyboard HP
    nol.addEventListener("click", () => {
      const digits = jumlah.value.replace(/\D/g, "")
      if (digits && digits.length <= 9) {
        jumlah.value = digits + "000"
        jumlah.setSelectionRange(jumlah.value.length, jumlah.value.length)
        jumlah.dispatchEvent(new Event("input", { bubbles: true }))
      }
      jumlah.focus()
    })

    tipe.addEventListener("change", () => {
      saringKategori()
      sync()
    })
    kat.addEventListener("change", sync)
    tgl.addEventListener("input", sync)
    tgl.addEventListener("change", sync)

    fs.classList.add("is-enhanced")
    toggle.hidden = katChips.hidden = tglTeks.hidden = nol.hidden = false
    saringKategori()
    sync()
    tandaiKosong()
  })

  // Notifikasi sukses hilang otomatis. Cap "Tercatat" dan pesan galat tetap tampil:
  // menghapusnya menggeser form di bawah jari, dan galat harus sempat dibaca.
  document.querySelectorAll(".app-flash.alert-success, .app-flash.alert-info").forEach((el) => {
    setTimeout(() => {
      el.style.opacity = "0"
      el.style.transform = "translateY(-6px)"
      setTimeout(() => el.remove(), 400)
    }, 4000)
  })

  // Tema terang / gelap
  const rootEl = document.documentElement
  const temaTersimpan = () => {
    try {
      return localStorage.getItem("appTheme")
    } catch (e) {
      return null
    }
  }
  const setTema = (nama, simpan) => {
    rootEl.setAttribute("data-theme", nama)
    if (simpan) {
      try {
        localStorage.setItem("appTheme", nama)
      } catch (e) {
        /* localStorage tidak tersedia */
      }
    }
    const btn = document.getElementById("themeToggle")
    if (btn) {
      const ic = btn.querySelector("i")
      if (ic) ic.className = nama === "dark" ? "fas fa-sun" : "fas fa-moon"
      btn.setAttribute("aria-label", nama === "dark" ? "Mode terang" : "Mode gelap")
    }
  }

  // Sinkronkan ikon dengan tema yang sudah dipasang oleh skrip <head>
  setTema(
    rootEl.getAttribute("data-theme") ||
      temaTersimpan() ||
      (window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light"),
    false
  )

  const themeToggle = document.getElementById("themeToggle")
  if (themeToggle) {
    themeToggle.addEventListener("click", () => {
      const gelap = rootEl.getAttribute("data-theme") === "dark"
      setTema(gelap ? "light" : "dark", true)
    })
  }

  // Ikuti tema OS selama pengguna belum memilih manual
  window.matchMedia("(prefers-color-scheme: dark)").addEventListener("change", (e) => {
    if (!temaTersimpan()) setTema(e.matches ? "dark" : "light", false)
  })
})
