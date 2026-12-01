import { describe, expect, it } from 'vitest'
import { bagiRata, porsiSah, totalPorsi } from './porsi'

describe('porsi mekanik', () => {
  it('bagi rata selalu berjumlah 100', () => {
    for (const n of [1, 2, 3, 6, 7]) {
      const d = bagiRata(Array.from({ length: n }, (_, i) => i + 1))
      expect(totalPorsi(d)).toBe(100)
      expect(porsiSah(d)).toBe(true)
    }
    expect(bagiRata([1, 2, 3]).map((x) => x.porsi)).toEqual([33.34, 33.33, 33.33])
  })
  it('menolak kosong, nol, dan total bukan 100', () => {
    expect(porsiSah([])).toBe(false)
    expect(porsiSah([{ porsi: 100 }, { porsi: 0 }])).toBe(false)
    expect(porsiSah([{ porsi: 60 }, { porsi: 30 }])).toBe(false)
    expect(porsiSah([{ porsi: 60 }, { porsi: null }])).toBe(false)
  })
})
