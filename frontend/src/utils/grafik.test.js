import { describe, expect, it } from 'vitest'
import { isiKosong } from './grafik'

describe('isiKosong', () => {
  it('mengisi hari tanpa transaksi, melewati pergantian bulan', () => {
    const hasil = isiKosong('2026-11-30', '2026-12-02', 'hari', [{ kunci: '2026-12-01', omzet: 5 }])
    expect(hasil.map((x) => [x.kunci, x.omzet])).toEqual([['2026-11-30', 0], ['2026-12-01', 5], ['2026-12-02', 0]])
  })

  it('per bulan tidak melewatkan bulan pendek', () => {
    const hasil = isiKosong('2026-01-31', '2026-03-01', 'bulan', [])
    expect(hasil.map((x) => x.kunci)).toEqual(['2026-01', '2026-02', '2026-03'])
  })
})
