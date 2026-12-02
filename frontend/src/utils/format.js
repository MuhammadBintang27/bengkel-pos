export const rp = (n) => 'Rp' + Math.round(Number(n || 0)).toLocaleString('id-ID')

export const qty = (n) => Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })

export const tgl = (d) => (d ? new Date(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-')

export const tglJam = (d) => (d ? new Date(d).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-')

export const jam = (d) => new Date(d).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })

export const tglHari = (d) => new Date(d).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

/** Rupiah yang boleh minus. */
export const uang = (n) => (n < 0 ? '-' : '') + rp(Math.abs(n))

/** Selisih uang fisik terhadap yang seharusnya. */
export const selisih = (n) => (n === 0 ? 'Pas' : `${n < 0 ? 'Kurang' : 'Lebih'} ${rp(Math.abs(n))}`)

export const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

export const ROLE_LABEL = { owner: 'Owner', kasir: 'Kasir', mekanik: 'Mekanik', pusat: 'Pusat' }

export const STATUS_TRANSFER = {
  diminta: { label: 'Menunggu persetujuan', severity: 'warn' },
  menunggu_harga: { label: 'Menunggu setuju harga', severity: 'warn' },
  disetujui: { label: 'Siap dikirim', severity: 'info' },
  dikirim: { label: 'Dalam perjalanan', severity: 'info' },
  diterima: { label: 'Diterima', severity: 'success' },
  ditolak: { label: 'Ditolak', severity: 'danger' },
  batal: { label: 'Batal', severity: 'secondary' },
}

export const STATUS = {
  antri: { label: 'Antri', severity: 'secondary' },
  dikerjakan: { label: 'Dikerjakan', severity: 'info' },
  selesai: { label: 'Selesai', severity: 'warn' },
  lunas: { label: 'Lunas', severity: 'success' },
  batal: { label: 'Batal', severity: 'danger' },
}

export const METODE = {
  tunai: { label: 'Tunai', icon: 'pi pi-money-bill' },
  transfer: { label: 'Transfer', icon: 'pi pi-building-columns' },
  qris: { label: 'QRIS', icon: 'pi pi-qrcode' },
}

/** Pembulatan ke atas untuk tombol cepat uang tunai: 10.000, 50.000, 100.000 terdekat di atas total. */
export function uangCepat(total) {
  const out = new Set()
  for (const k of [5000, 10000, 20000, 50000, 100000]) {
    const v = Math.ceil(total / k) * k
    if (v > total) out.add(v)
  }
  return [...out].sort((a, b) => a - b).slice(0, 4)
}

/** Jenis pergerakan stok untuk kartu stok. */
export const JENIS_STOK = {
  awal: { label: 'Stok awal', severity: 'info' },
  masuk: { label: 'Barang masuk', severity: 'success' },
  keluar: { label: 'Terjual / dipakai', severity: 'warn' },
  kembali: { label: 'Dikembalikan', severity: 'secondary' },
  batal_masuk: { label: 'Batal penerimaan', severity: 'danger' },
  penyesuaian: { label: 'Penyesuaian', severity: 'contrast' },
  koreksi_hpp: { label: 'Koreksi HPP', severity: 'contrast' },
  transfer_keluar: { label: 'Dikirim ke cabang', severity: 'warn' },
  transfer_masuk: { label: 'Dari cabang lain', severity: 'success' },
  retur_masuk: { label: 'Retur dari pelanggan', severity: 'success' },
  retur_keluar: { label: 'Retur ke supplier', severity: 'warn' },
}

export const STATUS_BELI = {
  draft: { label: 'Draft', severity: 'secondary' },
  diterima: { label: 'Diterima', severity: 'success' },
  batal: { label: 'Batal', severity: 'danger' },
}
