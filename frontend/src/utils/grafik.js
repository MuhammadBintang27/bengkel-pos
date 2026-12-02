import { ymd } from './format'

/** Warna seri grafik, urutannya tetap; tiga pertama sudah dicek aman untuk buta warna di latar terang dan gelap.
 * Yang keempat abu-abu netral, khusus untuk "belum dibayar" (bon), bukan kategori keempat. */
export const WARNA = { terang: ['#2a78d6', '#eb6834', '#1baf7a', '#a3a3a3'], gelap: ['#3987e5', '#d95926', '#199e70', '#737373'] }

/** Semua hari (atau bulan) dalam rentang, yang tanpa transaksi diisi nol, supaya sumbu waktu tidak meloncat. */
export function isiKosong(dari, sampai, per, data) {
  const ada = new Map(data.map((x) => [x.kunci, x]))
  const out = []
  const t = new Date(`${dari}T00:00`)
  if (per === 'bulan') t.setDate(1)
  const akhir = new Date(`${sampai}T00:00`)
  while (t <= akhir) {
    const kunci = per === 'bulan' ? ymd(t).slice(0, 7) : ymd(t)
    out.push(ada.get(kunci) || { kunci, omzet: 0, hpp: 0, komisi: 0, transaksi: 0 })
    if (per === 'bulan') t.setMonth(t.getMonth() + 1)
    else t.setDate(t.getDate() + 1)
  }
  return out
}
