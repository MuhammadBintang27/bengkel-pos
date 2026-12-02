/** Nomor Indonesia ke format wa.me: 0812…, +62 812…, atau 812… menjadi 62812…; null bila bukan nomor HP. */
export function waNomor(tel) {
  let n = String(tel || '').replace(/\D/g, '')
  if (n.startsWith('0')) n = '62' + n.slice(1)
  else if (n.startsWith('8')) n = '62' + n
  return n.length >= 10 && n.length <= 15 ? n : null
}

/** Tautan untuk membuka WhatsApp dengan pesan yang sudah terisi; null bila nomornya tidak bisa dipakai. */
export function waLink(tel, pesan) {
  const n = waNomor(tel)
  return n ? `https://wa.me/${n}?text=${encodeURIComponent(pesan)}` : null
}
