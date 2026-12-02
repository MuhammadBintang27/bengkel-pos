<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { errMsg, fieldErrors, get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import { useShiftStore } from '@/stores/shift'
import { qty, rp, tgl, tglJam } from '@/utils/format'

// Retur dari pelanggan (barang kembali ke stok) dan ke supplier (barang keluar dari stok). Khusus owner.
const shift = useShiftStore()
const rows = ref(null)
const error = ref('')

const JENIS = [
  { l: 'Dari pelanggan', v: 'pelanggan' },
  { l: 'Ke supplier', v: 'supplier' },
]
const dlg = ref(false)
const jenis = ref('pelanggan')
const cari = ref('')
const hasil = ref([])
const detail = ref(null) // { id, nomor, baris, sisa_bon | tempo }
const jumlah = ref({}) // { barisId: qty }
const alasan = ref('')
const sumber = ref('laci')
const errors = ref({})
const saving = ref(false)

async function load() {
  error.value = ''
  try {
    rows.value = (await get('/retur')).data
  } catch (e) {
    error.value = errMsg(e)
  }
}
onMounted(load)

function baru() {
  jenis.value = 'pelanggan'
  kosongkan()
  alasan.value = ''
  dlg.value = true
}
function kosongkan() {
  cari.value = ''
  hasil.value = []
  detail.value = null
  jumlah.value = {}
  errors.value = {}
}
watch(jenis, kosongkan)

async function carikan(e) {
  try {
    if (jenis.value === 'pelanggan') {
      const r = await get('/transaksi', { status: 'lunas', q: e.query, per_page: 10 })
      hasil.value = r.data.map((t) => ({ id: t.id, label: t.nomor, sub: [t.kendaraan?.plat, t.pelanggan?.nama, tgl(t.lunas_at || t.created_at)].filter(Boolean).join(' · ') }))
    } else {
      const r = await get('/pembelian', { status: 'diterima', q: e.query, per_page: 10 })
      hasil.value = r.data.map((p) => ({ id: p.id, label: p.nomor, sub: [p.supplier?.nama, p.no_faktur, tgl(p.tanggal_faktur)].filter(Boolean).join(' · ') }))
    }
  } catch {
    hasil.value = []
  }
}
async function pilih(e) {
  errors.value = {}
  try {
    detail.value = { id: e.value.id, ...(await get(`/retur/sumber/${jenis.value}/${e.value.id}`)).data }
    jumlah.value = {}
  } catch (err) {
    errors.value = { umum: errMsg(err) }
  }
}

const total = computed(() => (detail.value?.baris || []).reduce((a, b) => a + Math.round((jumlah.value[b.id] || 0) * b.nilai_per), 0))
// ke mana uangnya: memotong bon/utang lebih dulu, sisanya berupa uang
const potong = computed(() => (jenis.value === 'pelanggan' ? Math.min(detail.value?.sisa_bon || 0, total.value) : detail.value?.tempo ? total.value : 0))
const tunai = computed(() => total.value - potong.value)

async function simpan() {
  saving.value = true
  errors.value = {}
  try {
    const items = Object.entries(jumlah.value).filter(([, q]) => q > 0).map(([id, q]) => ({ id: Number(id), qty_dasar: q }))
    await post('/retur', { jenis: jenis.value, sumber_id: detail.value.id, items, alasan: alasan.value, sumber: tunai.value ? sumber.value : null })
    dlg.value = false
    await load()
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) errors.value = { umum: errMsg(e) }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <PageHeader title="Retur Barang" subtitle="Barang yang dikembalikan pelanggan, atau yang dikembalikan ke supplier.">
    <Button label="Retur Baru" icon="pi pi-replay" @click="baru" />
  </PageHeader>

  <Message v-if="error" severity="error" :closable="false">{{ error }} <a href="#" class="underline" @click.prevent="load">Coba lagi</a></Message>
  <Skeleton v-else-if="!rows" height="200px" border-radius="12px" />

  <div v-else class="panel">
    <DataTable :value="rows" data-key="id" scrollable>
      <template #empty>Belum ada retur.</template>
      <Column header="Nomor" style="min-width: 11rem"><template #body="{ data }"><strong>{{ data.nomor }}</strong><small class="muted blok">{{ tglJam(data.created_at) }}</small></template></Column>
      <Column header="Jenis">
        <template #body="{ data }"><Tag :value="data.jenis === 'pelanggan' ? 'Dari pelanggan' : 'Ke supplier'" :severity="data.jenis === 'pelanggan' ? 'info' : 'secondary'" /></template>
      </Column>
      <Column header="Asal" style="min-width: 11rem">
        <template #body="{ data }">
          <template v-if="data.transaksi">{{ data.transaksi.nomor }}</template>
          <template v-else>{{ data.pembelian?.nomor }}<small class="muted blok">{{ data.pembelian?.supplier?.nama }}</small></template>
        </template>
      </Column>
      <Column header="Barang" style="min-width: 12rem">
        <template #body="{ data }"><span v-for="i in data.items" :key="i.id" class="blok">{{ i.nama }} × {{ qty(i.qty_dasar) }} {{ i.satuan }}</span><small class="muted blok">{{ data.alasan }}</small></template>
      </Column>
      <Column header="Nilai" body-class="kanan" header-class="kanan">
        <template #body="{ data }">
          <strong class="num">{{ rp(data.total) }}</strong>
          <small v-if="data.potong" class="muted blok">{{ data.jenis === 'pelanggan' ? 'potong bon' : 'potong utang' }} {{ rp(data.potong) }}</small>
          <small v-if="data.tunai" class="muted blok">{{ data.jenis === 'pelanggan' ? 'uang kembali' : 'uang diterima' }} {{ rp(data.tunai) }}</small>
        </template>
      </Column>
    </DataTable>
  </div>

  <Dialog v-model:visible="dlg" modal header="Retur Baru" :style="{ width: '40rem' }" :breakpoints="{ '700px': '96vw' }">
    <form class="form" @submit.prevent="simpan">
      <SelectButton v-model="jenis" :options="JENIS" option-label="l" option-value="v" :allow-empty="false" aria-label="Jenis retur" />

      <div class="field">
        <label for="rt-cari">{{ jenis === 'pelanggan' ? 'Nota penjualan' : 'Penerimaan barang' }}</label>
        <AutoComplete v-model="cari" :suggestions="hasil" option-label="label" dropdown dropdown-mode="blank" fluid input-id="rt-cari"
          :placeholder="jenis === 'pelanggan' ? 'Cari nomor nota, plat, atau nama pelanggan' : 'Cari nomor, faktur, atau nama supplier'" @complete="carikan" @option-select="pilih">
          <template #option="{ option }"><div class="opt"><strong>{{ option.label }}</strong><small class="muted">{{ option.sub }}</small></div></template>
          <template #empty>Tidak ditemukan.</template>
        </AutoComplete>
      </div>

      <template v-if="detail">
        <p v-if="!detail.baris.length" class="muted">Nota ini tidak berisi barang.</p>
        <div v-else class="baris">
          <div v-for="b in detail.baris" :key="b.id" class="b">
            <span class="nm">{{ b.nama }}<small class="muted blok">{{ jenis === 'pelanggan' ? 'dibeli' : 'diterima' }} {{ qty(b.qty_dasar) }} {{ b.satuan }} · bisa diretur {{ qty(b.sisa) }} · {{ rp(Math.round(b.nilai_per)) }}/{{ b.satuan || 'satuan' }}</small></span>
            <InputNumber v-model="jumlah[b.id]" :min="0" :max="b.sisa" :max-fraction-digits="2" locale="id-ID" :disabled="b.sisa <= 0" placeholder="0" size="small" class="jml" :aria-label="`Jumlah retur ${b.nama}`" @input="jumlah[b.id] = $event.value" />
          </div>
        </div>

        <div v-if="total" class="ringkas">
          <div><span>Nilai retur</span><strong class="num">{{ rp(total) }}</strong></div>
          <div v-if="potong"><span>{{ jenis === 'pelanggan' ? 'Memotong sisa bon pelanggan' : 'Mengurangi utang ke supplier' }}</span><strong class="num">{{ rp(potong) }}</strong></div>
          <div v-if="tunai"><span>{{ jenis === 'pelanggan' ? 'Uang dikembalikan ke pelanggan' : 'Uang diterima dari supplier' }}</span><strong class="num">{{ rp(tunai) }}</strong></div>
        </div>
        <div v-if="tunai" class="field">
          <label>{{ jenis === 'pelanggan' ? 'Uangnya diambil dari' : 'Uangnya masuk ke' }}</label>
          <SelectButton v-model="sumber" :options="[{ l: 'Laci kasir', v: 'laci' }, { l: 'Luar laci (transfer)', v: 'luar' }]" option-label="l" option-value="v" :allow-empty="false" />
          <small v-if="sumber === 'laci' && !shift.bisa" class="err">Shift belum dibuka; pakai laci setelah shift dibuka.</small>
        </div>
        <div class="field">
          <label for="rt-alasan">Alasan</label>
          <InputText id="rt-alasan" v-model="alasan" maxlength="255" placeholder="Mis. barang cacat, salah ukuran" fluid :invalid="!!errors.alasan" />
        </div>
      </template>

      <Message v-if="errors.umum || errors.items || errors.sumber || errors.qty || errors.shift || errors.alasan" severity="error" :closable="false">
        {{ errors.umum || errors.items || errors.sumber || errors.qty || errors.shift || errors.alasan }}
      </Message>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="dlg = false" />
        <Button type="submit" label="Simpan Retur" icon="pi pi-check" :loading="saving" :disabled="!total || alasan.trim().length < 3" />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.blok {
  display: block;
}
.form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.opt {
  display: flex;
  flex-direction: column;
}
.baris {
  display: grid;
  gap: 10px;
}
.b {
  display: flex;
  align-items: center;
  gap: 12px;
}
.nm {
  flex: 1;
  min-width: 0;
}
.jml {
  width: 7rem;
  flex: none;
}
.ringkas {
  display: grid;
  gap: 6px;
  padding: 12px 14px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--p-primary-color) 6%, transparent);
}
.ringkas div {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}
.err {
  color: var(--p-red-500);
}
.aksi {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
