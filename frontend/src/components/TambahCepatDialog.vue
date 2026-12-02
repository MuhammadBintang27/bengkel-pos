<script setup>
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { get, post } from '@/api/http'
import { useRun } from '@/composables/useRun'
import PilihMekanik from '@/components/PilihMekanik.vue'
import { qty as fmtQty, rp } from '@/utils/format'
import { bagiRata, porsiSah } from '@/utils/porsi'

// Tambah jasa atau barang ke transaksi langsung dari kartu papan servis, tanpa membuka halaman detail.
// Satu atau beberapa mekanik per jasa (porsi dibagi rata, bisa diubah). Diskon tetap di halaman detail.
const props = defineProps({ kartu: { type: Object, default: null } })
const visible = defineModel('visible', { default: false })
const emit = defineEmits(['selesai'])

const router = useRouter()
const run = useRun()
const jenis = ref('jasa')
const JENIS = [
  { l: 'Jasa', v: 'jasa' },
  { l: 'Barang', v: 'barang' },
]
const ditambah = ref([])
const saving = ref(false)

// ---- jasa
const pilihCepat = ref([])
const mekaniks = ref([])
const hasilJasa = ref([])
const isi = ref('') // teks bebas, atau jasa yang dipilih dari daftar
const jasaId = ref(null)
const harga = ref(null)
const mekaniksPilih = ref([]) // [{ mekanik_id, porsi }]
const namaJasa = computed(() => (typeof isi.value === 'string' ? isi.value.trim() : isi.value?.nama || ''))
const bisaJasa = computed(() => namaJasa.value && harga.value != null && porsiSah(mekaniksPilih.value))

// ---- barang
const hasilBarang = ref([])
const cariBarang = ref('')
const sp = computed(() => (typeof cariBarang.value === 'object' ? cariBarang.value : null))
const satuanId = ref(null)
const jumlah = ref(1)
const satuan = computed(() => sp.value?.satuans.find((s) => s.satuan_id === satuanId.value))
const subtotal = computed(() => (satuan.value ? Math.round((jumlah.value || 0) * satuan.value.harga_jual) : 0))
const bisaBarang = computed(() => satuan.value && jumlah.value > 0)
const stokHabis = (s) => Number(s.stok) <= 0

watch(visible, async (v) => {
  if (!v) return
  ditambah.value = []
  jenis.value = 'jasa'
  kosongkanJasa()
  kosongkanBarang()
  try {
    if (!pilihCepat.value.length) pilihCepat.value = (await get('/cari/jasa', { q: '' })).data.slice(0, 8)
    if (!mekaniks.value.length) {
      mekaniks.value = (await get('/cari/mekanik')).data
      if (mekaniks.value.length === 1 && !mekaniksPilih.value.length) mekaniksPilih.value = bagiRata([mekaniks.value[0].id])
    }
  } catch {
    /* daftar kosong; pesan error muncul saat menambah */
  }
})
watch(isi, (v) => {
  if (typeof v === 'string') jasaId.value = null // diketik bebas: bukan dari daftar
})

function kosongkanJasa() {
  isi.value = ''
  jasaId.value = null
  harga.value = null
}
function kosongkanBarang() {
  cariBarang.value = ''
  satuanId.value = null
  jumlah.value = 1
}
function pilihJasa(j) {
  isi.value = j
  jasaId.value = j.id
  harga.value = j.harga_standar
}
function pilihBarang(b) {
  if (!b.satuans.length) return (cariBarang.value = '') // belum dijual di cabang ini
  satuanId.value = (b.satuans.find((s) => s.satuan_id === b.satuan_dasar_id) || b.satuans[0]).satuan_id
  jumlah.value = 1
}
async function cariJasa(e) {
  try {
    hasilJasa.value = (await get('/cari/jasa', { q: e.query })).data
  } catch {
    hasilJasa.value = []
  }
}
async function cariSparepart(e) {
  try {
    hasilBarang.value = (await get('/cari/sparepart', { q: e.query })).data
  } catch {
    hasilBarang.value = []
  }
}

async function tambahJasa() {
  saving.value = true
  const baris = { nama: namaJasa.value, info: rp(harga.value) }
  const ok = await run(() => post(`/transaksi/${props.kartu.id}/jasa`, { jasa_id: jasaId.value, nama: baris.nama, harga: harga.value, diskon: 0, mekaniks: mekaniksPilih.value }))
  if (ok) {
    ditambah.value.push(baris)
    kosongkanJasa() // mekanik tetap: biasanya mekanik yang sama mengerjakan beberapa jasa
  }
  saving.value = false
}

async function tambahBarang() {
  saving.value = true
  const baris = { nama: sp.value.nama, info: `${fmtQty(jumlah.value)} ${satuan.value.nama} · ${rp(subtotal.value)}` }
  const ok = await run(() => post(`/transaksi/${props.kartu.id}/sparepart`, { sparepart_id: sp.value.id, satuan_id: satuanId.value, qty: jumlah.value, diskon: 0 }))
  if (ok) {
    ditambah.value.push(baris)
    kosongkanBarang()
  }
  saving.value = false
}

const buka = () => {
  visible.value = false
  router.push(`/transaksi/${props.kartu.id}`)
}
</script>

<template>
  <Dialog v-model:visible="visible" modal :header="kartu ? `Tambah · ${kartu.plat}` : 'Tambah'" :style="{ width: '32rem' }" :breakpoints="{ '600px': '94vw' }" @hide="ditambah.length && emit('selesai')">
    <SelectButton v-model="jenis" :options="JENIS" option-label="l" option-value="v" :allow-empty="false" class="jenis" aria-label="Yang ditambahkan" />

    <form v-if="jenis === 'jasa'" class="form" @submit.prevent="tambahJasa">
      <div v-if="pilihCepat.length" class="cepat" role="group" aria-label="Jasa yang tersedia">
        <Button v-for="j in pilihCepat" :key="j.id" :label="j.nama" size="small" severity="secondary" outlined :class="{ on: jasaId === j.id }" type="button" @click="pilihJasa(j)" />
      </div>
      <div class="field">
        <label for="tc-jasa">Jasa</label>
        <AutoComplete v-model="isi" :suggestions="hasilJasa" option-label="nama" dropdown dropdown-mode="blank" fluid input-id="tc-jasa" placeholder="Pilih dari daftar atau ketik nama jasa" @complete="cariJasa" @option-select="pilihJasa($event.value)">
          <template #option="{ option }">
            <div class="opt"><span>{{ option.nama }}</span><small class="muted">{{ rp(option.harga_standar) }}</small></div>
          </template>
        </AutoComplete>
      </div>
      <div class="field">
        <label for="tc-mek">Mekanik <small class="muted">(boleh lebih dari satu, komisi dibagi sesuai porsi)</small></label>
        <PilihMekanik v-model="mekaniksPilih" :options="mekaniks" input-id="tc-mek" />
      </div>
      <div class="field">
        <label for="tc-harga">Harga</label>
        <InputNumber v-model="harga" input-id="tc-harga" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid @input="harga = $event.value" />
      </div>
      <Button type="submit" label="Tambah jasa" icon="pi pi-plus" :loading="saving" :disabled="!bisaJasa" />
    </form>

    <form v-else class="form" @submit.prevent="tambahBarang">
      <div class="field">
        <label for="tc-barang">Barang</label>
        <AutoComplete
          v-model="cariBarang" :suggestions="hasilBarang" option-label="nama" :option-disabled="stokHabis" dropdown dropdown-mode="blank" fluid input-id="tc-barang"
          placeholder="Cari nama, kode, atau scan barcode" @complete="cariSparepart" @option-select="pilihBarang($event.value)"
        >
          <template #option="{ option }">
            <div class="opt">
              <span>{{ option.nama }} <small v-if="option.merk" class="muted">{{ option.merk }}</small></span>
              <small :class="stokHabis(option) ? 'habis' : 'muted'">{{ stokHabis(option) ? 'Stok habis' : `Stok ${fmtQty(option.stok)} ${option.satuan_dasar}` }}</small>
            </div>
          </template>
          <template #empty>Barang tidak ditemukan atau stok habis.</template>
        </AutoComplete>
      </div>
      <div class="dua">
        <div class="field">
          <label for="tc-satuan">Satuan</label>
          <Select v-model="satuanId" :options="sp?.satuans || []" option-label="nama" option-value="satuan_id" input-id="tc-satuan" :disabled="!sp" placeholder="Satuan" fluid />
        </div>
        <div class="field">
          <label for="tc-qty">Jumlah</label>
          <InputNumber v-model="jumlah" input-id="tc-qty" :min="0" :max-fraction-digits="2" locale="id-ID" :disabled="!sp" fluid @input="jumlah = $event.value" />
        </div>
      </div>
      <Button type="submit" :label="subtotal ? `Tambah barang · ${rp(subtotal)}` : 'Tambah barang'" icon="pi pi-plus" :loading="saving" :disabled="!bisaBarang" />
    </form>

    <ul v-if="ditambah.length" class="sudah" aria-live="polite">
      <li v-for="(b, i) in ditambah" :key="i"><i class="pi pi-check" /> {{ b.nama }}<strong class="num">{{ b.info }}</strong></li>
    </ul>

    <template #footer>
      <Button label="Buka detail" icon="pi pi-external-link" severity="secondary" text @click="buka" />
      <Button :label="ditambah.length ? 'Selesai' : 'Tutup'" icon="pi pi-check" @click="visible = false" />
    </template>
  </Dialog>
</template>

<style scoped>
.jenis {
  margin-bottom: 14px;
}
.form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.cepat {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.cepat .on {
  border-color: var(--p-primary-color);
  color: var(--accent-text);
  box-shadow: 0 0 0 1px var(--p-primary-color);
}
.dua {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.opt {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
}
.habis {
  color: var(--p-red-500);
}
.sudah {
  display: grid;
  gap: 6px;
  margin: 14px 0 0;
  padding: 10px 12px;
  list-style: none;
  border-radius: 10px;
  background: color-mix(in srgb, var(--p-green-500) 10%, transparent);
}
.sudah li {
  display: flex;
  align-items: center;
  gap: 8px;
}
.sudah strong {
  margin-left: auto;
  font-weight: 600;
}
@media (max-width: 500px) {
  .dua {
    grid-template-columns: 1fr;
  }
}
</style>
