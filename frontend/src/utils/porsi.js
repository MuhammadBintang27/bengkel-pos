// Pembagian porsi jasa antar mekanik. Dihitung dalam perseratus persen supaya totalnya tepat 100.
export function bagiRata(ids) {
  if (!ids.length) return []
  const rata = Math.floor(10000 / ids.length)
  return ids.map((id, i) => ({ mekanik_id: id, porsi: (rata + (i === 0 ? 10000 - rata * ids.length : 0)) / 100 }))
}

export const totalPorsi = (daftar) => daftar.reduce((s, x) => s + Math.round((x.porsi || 0) * 100), 0) / 100

export const porsiSah = (daftar) => daftar.length > 0 && daftar.every((x) => x.porsi > 0) && totalPorsi(daftar) === 100

export const ringkasPorsi = (daftar) => daftar.map(({ mekanik_id, porsi }) => ({ mekanik_id, porsi }))
