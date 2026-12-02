import { describe, expect, it } from 'vitest'
import { waLink, waNomor } from './wa'

describe('waNomor', () => {
  it('menyeragamkan nomor Indonesia', () => {
    expect(waNomor('0812-3456-7890')).toBe('6281234567890')
    expect(waNomor('+62 812 3456 7890')).toBe('6281234567890')
    expect(waNomor('81234567890')).toBe('6281234567890')
  })

  it('menolak nomor yang bukan HP', () => {
    expect(waNomor('')).toBeNull()
    expect(waNomor('021-555')).toBeNull()
    expect(waNomor(null)).toBeNull()
  })

  it('tautan memuat pesan yang di-encode', () => {
    expect(waLink('0812345678901', 'Halo & terima kasih')).toBe('https://wa.me/62812345678901?text=Halo%20%26%20terima%20kasih')
    expect(waLink('123', 'x')).toBeNull()
  })
})
