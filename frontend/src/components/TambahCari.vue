<script setup>
import { nextTick, ref, watch } from 'vue'
import { get } from '@/api/http'
import CabangLain from '@/components/CabangLain.vue'
import SatuanDialog from '@/components/kasir/SatuanDialog.vue'
import PilihJasaDialog from '@/components/PilihJasaDialog.vue'
import { qty as fmtQty, rp } from '@/utils/format'

// Tambah jasa atau barang ke transaksi. Tipe dipilih dulu:
// - Jasa: pilih dari daftar atau ketik bebas lalu Enter; menanyakan mekanik (boleh beberapa) dan harga.
// - Barang: cari nama, kode, atau scan barcode; satu satuan langsung masuk 1, beberapa satuan menanyakan satuan dan jumlah.
// tambahJasa(data) dan tambahBarang(sparepart, satuanId, qty) menambahkan ke transaksi dan mengembalikan true bila berhasil.
const props = defineProps({
  mekaniks: { type: Array, default: () => [] },
  tambahJasa: { type: Function, required: true },
  tambahBarang: { type: Function, required: true },
  servis: Boolean, // penjualan langsung tidak memakai jasa
  disabled: Boolean,
})

const jenis = ref(props.servis ? 'jasa' : 'barang')
const JENIS = [
  { l: 'Jasa', v: 'jasa' },
  { l: 'Barang', v: 'barang' },
]
const input = ref('')
const hasil = ref([])
const auto = ref()
const satuanSp = ref(null)
const dlgSatuan = ref(false)
const jasaPilih = ref(null)
const dlgJasa = ref(false)
let barusaja = false // Enter yang memilih saran tidak boleh diproses dua kali

const stokHabis = (s) => !!s.satuans && Number(s.stok) <= 0
const stokTipis = (s) => !stokHabis(s) && s.stok_min > 0 && Number(s.stok) <= s.stok_min
const hargaDasar = (s) => (s.satuans.find((x) => x.satuan_id === s.satuan_dasar_id) || s.satuans[0])?.harga_jual
const url = () => (jenis.value === 'jasa' ? '/cari/jasa' : '/cari/sparepart')
const fokus = () => nextTick(() => document.getElementById('cari-tambah')?.focus())

watch(jenis, () => {
  input.value = ''
  hasil.value = []
  fokus()
})

async function carikan(e) {
  try {
    hasil.value = (await get(url(), { q: e.query })).data
  } catch {
    hasil.value = []
  }
}

async function masukkan(sp, satuanId, qty) {
  if (await props.tambahBarang(sp, satuanId, qty)) fokus()
}

function pilih(e) {
  const o = e.value
  barusaja = true
  setTimeout(() => (barusaja = false), 300)
  input.value = ''
  if (jenis.value === 'jasa') return bukaJasa(o)
  if (!o.satuans.length) return // belum dijual di cabang ini
  if (o.satuans.length === 1) return masukkan(o, o.satuans[0].satuan_id, 1)
  satuanSp.value = o
  dlgSatuan.value = true
}

function bukaJasa(j) {
  jasaPilih.value = j
  dlgJasa.value = true
}
/** Jasa diketik bebas: dipakai jasa di daftar bila namanya sama, selain itu dicatat sebagai jasa baru. */
function jasaBebas() {
  const nama = typeof input.value === 'string' ? input.value.trim() : ''
  if (!nama) return
  const ada = hasil.value.find((j) => j.nama.toLowerCase() === nama.toLowerCase())
  auto.value?.hide()
  input.value = ''
  bukaJasa(ada || { id: null, nama, baru: true, harga_standar: null })
}

/** Enter di kotak cari. Jasa: pakai teks yang diketik. Barang: satu-satunya hasil (mis. scan barcode) langsung masuk 1 satuan. */
async function enter(e) {
  const q = e.target.value.trim()
  if (!q || barusaja || typeof input.value === 'object') return
  if (jenis.value === 'jasa') return jasaBebas()

  const barang = (await get('/cari/sparepart', { q }).then((r) => r.data).catch(() => []))
  if (barusaja || input.value !== q || barang.length !== 1) return
  const sp = barang[0]
  const sat = sp.satuans.find((s) => s.barcode === q) || sp.satuans.find((s) => s.satuan_id === sp.satuan_dasar_id) || sp.satuans[0]
  if (!sat) return
  auto.value?.hide()
  input.value = ''
  await masukkan(sp, sat.satuan_id, 1)
}

async function kirimJasa(d) {
  const ok = await props.tambahJasa(d)
  if (ok) fokus()
  return ok
}
</script>

<template>
  <div>
    <div class="baris">
      <SelectButton v-if="servis" v-model="jenis" :options="JENIS" option-label="l" option-value="v" :allow-empty="false" aria-label="Yang ditambahkan" :disabled="disabled" />
      <AutoComplete
        ref="auto"
        v-model="input"
        :suggestions="hasil"
        option-label="nama"
        :option-disabled="stokHabis"
        dropdown
        dropdown-mode="blank"
        fluid
        class="cari"
        input-id="cari-tambah"
        :disabled="disabled"
        :placeholder="jenis === 'jasa' ? 'Pilih dari daftar atau ketik nama jasa bebas' : 'Cari nama, kode, atau scan barcode'"
        @complete="carikan"
        @option-select="pilih"
        @keydown.enter.prevent="enter"
      >
        <template #option="{ option }">
          <div v-if="jenis === 'jasa'" class="opt-jasa">
            <span>{{ option.nama }}</span>
            <small class="muted">{{ [option.kategori, rp(option.harga_standar)].filter(Boolean).join(' · ') }}</small>
          </div>
          <div v-else class="opt-sp">
            <div class="opt">
              <span>{{ option.nama }} <small v-if="option.merk" class="muted">{{ option.merk }}</small></span>
              <small class="muted">{{ option.kode }}<template v-if="option.lokasi"> · Rak {{ option.lokasi }}</template></small>
            </div>
            <div class="opt-kanan">
              <strong class="num">{{ rp(hargaDasar(option)) }}</strong>
              <small v-if="stokHabis(option)" class="habis">Stok habis</small>
              <small v-else :class="stokTipis(option) ? 'tipis' : 'muted'">Stok {{ fmtQty(option.stok) }} {{ option.satuan_dasar }}</small>
              <CabangLain :sparepart="option" />
            </div>
          </div>
        </template>
        <template #empty>{{ jenis === 'jasa' ? 'Tidak ada di daftar. Tekan Enter untuk mencatatnya sebagai jasa baru.' : 'Barang tidak ditemukan.' }}</template>
      </AutoComplete>
      <Button v-if="jenis === 'jasa'" label="Tambah" icon="pi pi-plus" :disabled="disabled || !String(input).trim() || typeof input === 'object'" @click="jasaBebas" />
    </div>
    <small class="hint">
      <template v-if="jenis === 'jasa'">Boleh mengetik jasa sendiri, lalu Enter. Selanjutnya menanyakan mekanik dan harga.</template>
      <template v-else>Barang langsung masuk 1 buah; jumlah dan diskon bisa diubah di tabel.</template>
    </small>

    <PilihJasaDialog v-model:visible="dlgJasa" :jasa="jasaPilih" :mekaniks="mekaniks" :kirim="kirimJasa" />
    <SatuanDialog v-model:visible="dlgSatuan" :sparepart="satuanSp" tanpa-keranjang aksi="Tambahkan ke Transaksi" @tambah="(sp, sat, qty) => masukkan(sp, sat.satuan_id, qty)" />
  </div>
</template>

<style scoped>
.baris {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}
.cari {
  flex: 1 1 16rem;
  min-width: 0;
}
.opt-jasa,
.opt-sp {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  width: 100%;
}
.opt,
.opt-jasa {
  line-height: 1.3;
}
.opt {
  display: flex;
  flex-direction: column;
}
.opt-kanan {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  flex: none;
  line-height: 1.3;
}
.habis {
  color: var(--p-red-500);
}
.tipis {
  color: var(--p-orange-500);
}
.hint {
  display: block;
  margin-top: 6px;
  color: var(--p-text-muted-color);
}
</style>
