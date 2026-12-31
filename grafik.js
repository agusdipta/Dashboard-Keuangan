// Penunjuk per tanggal di grafik pengeluaran (Beranda & Laporan): sorot, geser, atau tombol panah.
// Grafiknya sendiri digambar partial_grafik.php. Halaman mengikuti lewat event di elemen .grafik:
//   grafik:tunjuk  sebuah tanggal sedang dilihat   grafik:lepas  kembali ke keadaan penuh
//   grafik:pilih   tanggal diklik / dipilih        detail: { hari, tanggal, teks, ini, lalu }
(() => {
  const rupiah = (n) => "Rp\u00a0" + Math.round(n).toLocaleString("id-ID")
  let terkunci = null // { el, buka }: grafik yang tanggalnya sedang dikunci

  const pasang = (el) => {
    const d = JSON.parse(el.dataset.grafik)
    const pilih = el.querySelector("[data-grafik-pilih]")
    const tip = el.querySelector("[data-grafik-tip]")
    const tegak = el.querySelector("[data-grafik-tegak]")
    const titik = { ini: el.querySelector("[data-grafik-ini]"), lalu: el.querySelector("[data-grafik-lalu]") }
    const [th, bl, tg] = d.mulai.split("-").map(Number)
    const tanggalKe = (hari) => new Date(th, bl - 1, tg + hari - 1)
    const formatTanggal = { day: "numeric", month: "long" }
    if (tanggalKe(d.hari).getFullYear() !== th) formatTanggal.year = "numeric"
    let kunci = 0

    const taruh = (t, hari, nilai) => {
      t.hidden = nilai === undefined
      if (t.hidden) return
      t.style.left = ((hari - 1) / (d.panjang - 1)) * 100 + "%"
      t.style.top = 100 - (nilai / d.atas) * 100 + "%"
    }
    const rincian = (n) => {
      const hari = Math.min(n, d.hari) // periode lalu yang lebih panjang tidak menambah tanggal
      const t = tanggalKe(hari)
      return {
        hari,
        tanggal: [t.getFullYear(), String(t.getMonth() + 1).padStart(2, "0"), String(t.getDate()).padStart(2, "0")].join("-"),
        teks: t.toLocaleDateString("id-ID", formatTanggal),
        ini: d.ini[hari - 1],
        // Periode lalu bisa lebih pendek: setelah hari terakhirnya, totalnya tetap
        lalu: d.lalu.length ? d.lalu[Math.min(hari, d.lalu.length) - 1] : undefined,
      }
    }
    const baris = ({ hari, teks, ini, lalu }) => {
      const b = [teks, ini === undefined ? "Belum terjadi" : `Total ${rupiah(ini)}`]
      if (lalu !== undefined) b.push(`${d.namaLalu} ${rupiah(lalu)}`)
      if (ini !== undefined) b.push(`Hari itu ${rupiah(ini - (d.ini[hari - 2] || 0))}`)
      return b
    }
    const kabari = (nama, detail) => el.dispatchEvent(new CustomEvent("grafik:" + nama, { bubbles: true, detail }))

    const tunjuk = (n) => {
      const r = rincian(n)
      const { hari } = r
      const x = ((hari - 1) / (d.panjang - 1)) * 100
      taruh(titik.ini, hari, r.ini)
      taruh(titik.lalu, hari, r.lalu)
      tegak.hidden = tip.hidden = false
      tegak.style.left = x + "%"
      tip.replaceChildren(...baris(r).map((teks, i) => {
        const p = document.createElement(i ? "span" : "b")
        p.textContent = teks
        return p
      }))
      // Keterangan di kanan garis; pindah ke kiri bila tidak muat, dan tidak pernah keluar layar
      const lebar = pilih.clientWidth
      const garis = (x / 100) * lebar
      const kanan = garis + 12
      const kiri = kanan + tip.offsetWidth > lebar ? garis - 12 - tip.offsetWidth : kanan
      tip.style.left = Math.max(-40, Math.min(kiri, lebar - tip.offsetWidth)) + "px"
      kabari("tunjuk", r)
    }
    // Tanggal yang diklik tetap ditunjuk sampai pengguna menekan tempat lain
    const lepas = () => {
      if (kunci) {
        tunjuk(kunci)
        return
      }
      tegak.hidden = tip.hidden = titik.lalu.hidden = true
      taruh(titik.ini, d.ini.length, d.ini.at(-1))
      kabari("lepas")
    }
    const bukaKunci = () => {
      kunci = 0
      terkunci = null
      lepas()
    }
    const umumkan = () => pilih.setAttribute("aria-valuetext", baris(rincian(Number(pilih.value))).join(", "))
    const pakai = () => {
      if (terkunci && terkunci.el !== el) terkunci.buka()
      terkunci = { el, buka: bukaKunci }
      kunci = Number(pilih.value)
      umumkan()
      tunjuk(kunci)
      kabari("pilih", rincian(kunci))
    }

    pilih.hidden = false
    umumkan()
    pilih.addEventListener("pointermove", (e) => {
      const k = pilih.getBoundingClientRect()
      const hari = Math.round(((e.clientX - k.left) / k.width) * (d.panjang - 1)) + 1
      tunjuk(Math.min(d.panjang, Math.max(1, hari)))
    })
    pilih.addEventListener("pointerleave", lepas)
    pilih.addEventListener("input", pakai)
    // Klik di tanggal yang nilainya tidak berubah tidak memicu "input"
    pilih.addEventListener("click", () => { if (kunci !== Number(pilih.value)) pakai() })
    pilih.addEventListener("blur", () => { if (kunci) bukaKunci() })
  }

  const siapkan = () => document.querySelectorAll("[data-grafik]:not([data-siap])").forEach((el) => {
    el.dataset.siap = ""
    pasang(el)
  })
  document.addEventListener("pointerdown", (e) => {
    if (terkunci && !terkunci.el.contains(e.target)) terkunci.buka()
  })
  document.addEventListener("isi-baru", () => {
    if (terkunci && !terkunci.el.isConnected) terkunci = null
    siapkan()
  })
  siapkan()
})()
