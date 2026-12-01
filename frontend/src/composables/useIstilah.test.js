import { describe, expect, it } from 'vitest'
import { jenis, Kata, kata, merk } from './useIstilah'

describe('istilah per jenis bengkel', () => {
  it('mengikuti jenis, dan kembali ke motor bila nilainya tidak dikenal', () => {
    for (const [j, k] of [['motor', 'motor'], ['mobil', 'mobil'], ['keduanya', 'kendaraan'], ['', 'motor']]) {
      jenis.value = j
      expect(kata.value).toBe(k)
    }
    jenis.value = 'keduanya'
    expect(Kata.value).toBe('Kendaraan')
    expect(new Set(merk.value).size).toBe(merk.value.length)
  })
})
