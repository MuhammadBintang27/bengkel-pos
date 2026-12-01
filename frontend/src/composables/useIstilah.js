// Sebutan, saran merek, dan contoh mengikuti Pengaturan > Jenis bengkel (jenis diisi oleh applyTheme).
import { computed, ref } from 'vue'

export const JENIS = [
  { label: 'Motor', value: 'motor' },
  { label: 'Mobil', value: 'mobil' },
  { label: 'Motor & Mobil', value: 'keduanya' },
]

// Daftar merek sama dengan Pengaturan::MERK di backend.
const MERK_MOTOR = ['Honda', 'Yamaha', 'Suzuki', 'Kawasaki', 'TVS', 'Vespa']
const MERK_MOBIL = ['Toyota', 'Daihatsu', 'Honda', 'Mitsubishi', 'Suzuki', 'Nissan', 'Hyundai', 'Wuling']

const DATA = {
  motor: { kata: 'motor', merk: MERK_MOTOR, tipe: 'Vario 125, Beat, NMAX', cocok: 'Beat, Vario, Scoopy' },
  mobil: { kata: 'mobil', merk: MERK_MOBIL, tipe: 'Avanza, Brio, Xpander', cocok: 'Avanza, Xenia, Rush' },
  keduanya: { kata: 'kendaraan', merk: [...new Set([...MERK_MOTOR, ...MERK_MOBIL])], tipe: 'Vario 125, Avanza, NMAX', cocok: 'Beat, Vario, Avanza' },
}

export const jenis = ref('motor')
const data = computed(() => DATA[jenis.value] || DATA.motor)

export const kata = computed(() => data.value.kata)
export const Kata = computed(() => kata.value[0].toUpperCase() + kata.value.slice(1))
export const merk = computed(() => data.value.merk)
export const contohTipe = computed(() => data.value.tipe)
export const contohCocok = computed(() => data.value.cocok)
