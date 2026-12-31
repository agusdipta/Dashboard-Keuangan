// Laporan: angka besar mengikuti grafik, rincian per kategori/hari, dan ganti periode tanpa memuat ulang.
// Tanpa skrip ini semua tautan tetap bekerja dengan memuat ulang halaman.
document.addEventListener("DOMContentLoaded", () => {
  const halaman = document.querySelector("main.laporan")
  const menempel = window.matchMedia("(min-width: 1231px)") // rincian jadi kolom, bukan laci/lembar
  const rupiah = (n) => "Rp\u00a0" + Math.round(n).toLocaleString("id-ID")

  /* ---------- Rincian: kolom tetap di layar lebar, laci atau lembar di layar kecil ---------- */
  const aturPanel = (buka) => {
    const laci = buka && !menempel.matches
    halaman.dataset.panel = laci ? "rinci" : "kosong"
    kunciLatar(laci)
  }
  const bukaRinci = async (url) => {
    if (!await tukarBagian(url, "replaceState", ["rincian"])) return
    const { kunci } = halaman.querySelector(".panel").dataset
    halaman.querySelectorAll("[data-rinci]").forEach((a) => {
      if (a.dataset.rinci === kunci) a.setAttribute("aria-current", "true")
      else a.removeAttribute("aria-current")
    })
    aturPanel(true)
    if (!menempel.matches) document.getElementById("rinciJudul").focus({ preventScroll: true })
  }
  const tutupRinci = () => {
    const { kunci } = halaman.querySelector(".panel").dataset
    history.replaceState(null, "", halaman.querySelector("[data-rinci-tutup]").href)
    aturPanel(false)
    const asal = halaman.querySelector(`[data-rinci="${kunci}"]`)
    if (asal) asal.focus({ preventScroll: true })
  }

  /* ---------- Periode ---------- */
  const muat = async (url, riwayat) => {
    if (await tukarBagian(url, riwayat)) aturPanel(/[?&](kategori|hari)=/.test(url))
  }
  window.addEventListener("popstate", () => muat(location.href))

  halaman.addEventListener("click", (e) => {
    if (e.ctrlKey || e.metaKey || e.shiftKey) return
    const a = e.target.closest("a[data-tukar], a[data-rinci], a[data-rinci-tutup]")
    if (!a) return
    e.preventDefault()
    if ("tukar" in a.dataset) muat(a.href, "pushState")
    else if ("rinci" in a.dataset) bukaRinci(a.href)
    else tutupRinci()
  })
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && halaman.dataset.panel === "rinci") tutupRinci()
  })

  /* ---------- Grafik (grafik.js): angka besar ikut tanggal yang ditunjuk ---------- */
  let semula = null
  const tulis = ({ judul, nilai, banding }) => {
    halaman.querySelector("[data-angka-judul]").textContent = judul
    halaman.querySelector("[data-angka-nilai]").textContent = nilai
    halaman.querySelector("[data-angka-banding]").textContent = banding
  }
  const kembalikan = () => {
    if (semula) tulis(semula)
    semula = null
  }
  document.addEventListener("grafik:lepas", kembalikan)
  document.addEventListener("grafik:tunjuk", ({ detail: { teks, ini, lalu } }) => {
    if (ini === undefined) { // tanggal yang belum terjadi
      kembalikan()
      return
    }
    semula ||= {
      judul: halaman.querySelector("[data-angka-judul]").textContent,
      nilai: halaman.querySelector("[data-angka-nilai]").textContent,
      banding: halaman.querySelector("[data-angka-banding]").textContent,
    }
    const acuan = halaman.querySelector("[data-angka]").dataset.setara
    const beda = Math.round(ini - lalu)
    tulis({
      judul: `Pengeluaran sampai ${teks}`,
      nilai: rupiah(ini),
      banding: lalu === undefined ? semula.banding
        : beda === 0 ? `Sama dengan ${acuan}`
          : `${rupiah(Math.abs(beda))} lebih ${beda > 0 ? "banyak" : "sedikit"} dari ${acuan}`,
    })
  })
  document.addEventListener("isi-baru", () => {
    if (semula && !document.querySelector("[data-grafik-tip]:not([hidden])")) semula = null
  })

  // Di layar lebar, tanggal yang diklik langsung dirinci di kolom kanan
  let jeda
  document.addEventListener("grafik:pilih", ({ detail: { tanggal, ini } }) => {
    clearTimeout(jeda)
    if (!menempel.matches || ini === undefined) return
    jeda = setTimeout(() => {
      const url = new URL(location.href)
      url.searchParams.delete("kategori")
      url.searchParams.set("hari", tanggal)
      bukaRinci(url.href)
    }, 200)
  })

  menempel.addEventListener("change", () => aturPanel(false))
  aturPanel(halaman.dataset.panel === "rinci")
})
