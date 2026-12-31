// Atur: tema, daftar kategori per jenis, dan panel "Kategori baru".
// Tanpa skrip ini tautan & form tetap bekerja; hanya tema yang memang disimpan di browser.
document.addEventListener("DOMContentLoaded", () => {
  const halaman = document.querySelector("main.atur")

  /* ---------- Tema: terang, gelap, atau ikut perangkat ---------- */
  const NAMA_TEMA = { light: "Terang", dark: "Gelap", system: "Ikut perangkat" }
  const tersimpan = () => {
    try {
      return localStorage.getItem("appTheme")
    } catch (e) {
      return null
    }
  }
  const tandaiTema = (tema) => {
    halaman.querySelectorAll("[data-tema]").forEach((b) => b.setAttribute("aria-pressed", String(b.dataset.tema === tema)))
    halaman.querySelector("[data-tema-teks]").textContent = NAMA_TEMA[tema]
  }
  halaman.addEventListener("click", (e) => {
    const b = e.target.closest("[data-tema]")
    if (!b) return
    const { tema } = b.dataset
    try {
      if (tema === "system") localStorage.removeItem("appTheme")
      else localStorage.setItem("appTheme", tema)
    } catch (err) {
      /* localStorage tidak tersedia: tema hanya berlaku sampai halaman ditutup */
    }
    const gelap = window.matchMedia("(prefers-color-scheme: dark)").matches
    document.documentElement.setAttribute("data-theme", tema === "system" ? (gelap ? "dark" : "light") : tema)
    tandaiTema(tema)
  })
  tandaiTema(NAMA_TEMA[tersimpan()] ? tersimpan() : "system")

  /* ---------- Tindakan yang perlu diyakinkan dulu ---------- */
  halaman.addEventListener("submit", (e) => {
    const { yakin } = e.target.dataset
    if (yakin && !window.confirm(yakin)) e.preventDefault()
  })

  /* ---------- Kategori: pindah jenis tanpa memuat ulang ---------- */
  const form = document.getElementById("formKategori")
  if (!form) return
  const { tipe, ikon, warna, nama } = form.elements
  const pilihJenis = (jenis) => {
    halaman.querySelectorAll("[data-daftar]").forEach((ul) => { ul.hidden = ul.dataset.daftar !== jenis })
    halaman.querySelectorAll("a[data-jenis]").forEach((a) => {
      if (a.dataset.jenis === jenis) a.setAttribute("aria-current", "true")
      else a.removeAttribute("aria-current")
    })
    tipe.value = jenis
  }

  /* ---------- Kategori baru: kolom tetap di layar lebar, laci atau lembar di layar kecil ---------- */
  const menempel = window.matchMedia("(min-width: 1231px)")
  const hp = window.matchMedia("(max-width: 768px)")
  const aturPanel = (buka) => {
    const laci = buka && !menempel.matches
    halaman.dataset.panel = laci ? "baru" : "kosong"
    kunciLatar(laci)
  }
  let pemicu = null
  const tutup = () => {
    aturPanel(false)
    const url = new URL(location.href)
    url.searchParams.delete("baru")
    history.replaceState(null, "", url)
    if (pemicu) pemicu.focus({ preventScroll: true })
    pemicu = null
  }
  halaman.addEventListener("click", (e) => {
    const a = e.target.closest("a[data-jenis], a[data-baru-buka], a[data-baru-tutup]")
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return
    e.preventDefault()
    if (a.dataset.jenis) {
      pilihJenis(a.dataset.jenis)
      history.replaceState(null, "", a.href)
    } else if ("baruBuka" in a.dataset) {
      pemicu = a
      aturPanel(true)
      // Di HP keyboard akan menutupi pilihan ikon, jadi kolom nama tidak langsung difokus
      ;(hp.matches ? document.getElementById("baruJudul") : nama).focus({ preventScroll: true })
    } else {
      tutup()
    }
  })
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && halaman.dataset.panel === "baru") tutup()
  })
  menempel.addEventListener("change", () => aturPanel(false))

  // Pratinjau mengikuti ikon dan warna yang dipilih
  const pratinjau = form.querySelector("[data-pratinjau]")
  const gambar = () => {
    if (ikon.value) pratinjau.firstElementChild.className = "fas " + ikon.value
    if (warna.value) pratinjau.style.setProperty("--kat", warna.value)
  }
  form.addEventListener("change", gambar)
  gambar()
  aturPanel(halaman.dataset.panel === "baru")
})
