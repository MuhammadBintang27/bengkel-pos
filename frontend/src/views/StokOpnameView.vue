<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useConfirm } from 'primevue/useconfirm'
import { get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import TableSkeleton from '@/components/TableSkeleton.vue'
import { usePagedList } from '@/composables/usePagedList'
import { useRun } from '@/composables/useRun'
import { useAuthStore } from '@/stores/auth'
import { qty, rp } from '@/utils/format'
import { load, remove, save } from '@/utils/storage'

// Stok opname: hitung fisik banyak barang, bisa dicicil (hasil hitung tersimpan di perangkat ini), lalu disimpan sekaligus.
const router = useRouter()
const confirm = useConfirm()
const run = useRun()
const auth = useAuthStore()

const KUNCI = `bengkelOpname-${auth.cabang.aktif?.id ?? 0}`
const list = usePagedList('/stok', { kategori_id: '', rak_id: '', sort: 'rak' })
list.state.per_page = 50
const kategori = ref([])
const raks = ref([])
const opsiRak = computed(() => [{ id: 'kosong', nama: 'Tanpa rak' }, ...raks.value])

const hitung = ref(load(KUNCI, {})) // { id: { stok_baru, nama, stok, hpp, satuan } }
const keterangan = ref('')
const saving = ref(false)
watch(hitung, (v) => save(KUNCI, v), { deep: true })

const daftar = computed(() => Object.entries(hitung.value).map(([id, x]) => ({ id: Number(id), ...x, selisih: Math.round((x.stok_baru - x.stok) * 100) / 100 })))
const beda = computed(() => daftar.value.filter((x) => x.selisih !== 0))
const nilai = computed(() => beda.value.reduce((a, x) => a + Math.round(x.selisih * (x.hpp || 0)), 0))

watch(() => [list.state.kategori_id, list.state.rak_id], () => list.reset())
onMounted(async () => {
  list.load()
  try {
    kategori.value = (await get('/master/kategori-sparepart', { per_page: 100 })).data
    raks.value = (await get('/master/rak', { per_page: 100 })).data
  } catch {
    /* filter tambahan tidak muncul; daftar tetap bisa dipakai */
  }
})

function isi(s, v) {
  if (v === null || v === undefined) {
    const { [s.id]: _, ...sisa } = hitung.value
    hitung.value = sisa
  } else {
    // jam hitung dicatat: penjualan sesudahnya tidak ikut dikoreksi saat disimpan
    hitung.value = { ...hitung.value, [s.id]: { stok_baru: v, nama: s.nama, stok: Number(s.stok), hpp: s.hpp, satuan: s.satuan_dasar?.nama, dihitung_at: new Date().toISOString() } }
  }
}
const samakan = (s) => isi(s, Number(s.stok)) // dihitung dan ternyata sama dengan sistem
const tanda = (n) => (n === 0 ? 'success' : n < 0 ? 'danger' : 'warn')
const teksSelisih = (n) => (n === 0 ? 'Sesuai' : `${n > 0 ? '+' : ''}${qty(n)}`)

function kosongkan() {
  confirm.require({
    header: 'Buang hasil hitungan?',
    message: `${daftar.value.length} barang yang sudah dihitung akan dikosongkan.`,
    icon: 'pi pi-trash',
    acceptProps: { label: 'Buang', severity: 'danger' },
    rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
    accept: () => {
      hitung.value = {}
      remove(KUNCI)
    },
  })
}

function simpan() {
  confirm.require({
    header: 'Simpan stok opname?',
    message: `${beda.value.length} barang berbeda akan disesuaikan (nilai selisih ${nilai.value < 0 ? '-' : ''}${rp(Math.abs(nilai.value))}). Selisihnya tercatat di kartu stok dan buku besar.`,
    icon: 'pi pi-check',
    acceptProps: { label: 'Simpan' },
    rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
    accept: async () => {
      saving.value = true
      const items = daftar.value.map((x) => ({ sparepart_id: x.id, stok_baru: x.stok_baru, dihitung_at: x.dihitung_at }))
      let pesan = ''
      const ok = await run(async () => (pesan = (await post('/stok/opname', { keterangan: keterangan.value, items })).message))
      saving.value = false
      if (!ok) return
      hitung.value = {}
      remove(KUNCI)
      keterangan.value = ''
      confirm.require({ header: 'Stok opname tersimpan', message: pesan, icon: 'pi pi-check-circle', acceptProps: { label: 'Lihat Stok' }, rejectProps: { label: 'Tutup', severity: 'secondary', outlined: true }, accept: () => router.push('/stok') })
      list.load()
    },
  })
}
</script>

<template>
  <PageHeader title="Stok Opname" subtitle="Hitung barang di rak, isi hasilnya, lalu simpan sekaligus. Boleh sambil berjualan: penjualan setelah barang dihitung tetap terhitung." back="/stok" />

  <div class="panel">
    <div class="toolbar">
      <IconField class="cari">
        <InputIcon class="pi pi-search" />
        <InputText v-model="list.state.q" placeholder="Cari nama, kode, rak, atau scan barcode..." fluid aria-label="Cari barang" @input="list.search" />
      </IconField>
      <Select v-model="list.state.kategori_id" :options="kategori" option-label="nama" option-value="id" placeholder="Semua kategori" show-clear class="filter" aria-label="Kategori" />
      <Select v-model="list.state.rak_id" :options="opsiRak" option-label="nama" option-value="id" placeholder="Semua rak" show-clear class="filter" aria-label="Rak" />
    </div>

    <TableSkeleton v-if="list.loading.value && !list.rows.value.length" :cols="5" />
    <DataTable
      v-else :value="list.rows.value" lazy paginator :rows="list.state.per_page" :rows-per-page-options="[50, 100]" :total-records="list.total.value"
      :loading="list.loading.value" data-key="id" scrollable paginator-template="RowsPerPageDropdown PrevPageLink PageLinks NextPageLink CurrentPageReport"
      current-page-report-template="{first}-{last} dari {totalRecords}" @page="list.onPage"
    >
      <template #empty>Tidak ada barang yang cocok.</template>
      <Column header="Barang" style="min-width: 14rem">
        <template #body="{ data }"><strong>{{ data.nama }}</strong><small class="muted blok">{{ data.kode }}<template v-if="data.rak"> · Rak {{ data.rak.nama }}</template></small></template>
      </Column>
      <Column header="Stok sistem" style="min-width: 8rem"><template #body="{ data }">{{ qty(data.stok) }} {{ data.satuan_dasar?.nama }}</template></Column>
      <Column header="Hasil hitung" style="min-width: 12rem">
        <template #body="{ data }">
          <div class="hitung">
            <InputNumber :model-value="hitung[data.id]?.stok_baru ?? null" :min="0" :max-fraction-digits="2" locale="id-ID" fluid size="small" :aria-label="`Hasil hitung ${data.nama}`" @update:model-value="isi(data, $event)" />
            <Button v-if="hitung[data.id] === undefined" icon="pi pi-check" text rounded size="small" severity="secondary" title="Sama dengan sistem" aria-label="Sama dengan sistem" @click="samakan(data)" />
          </div>
        </template>
      </Column>
      <Column header="Selisih" style="min-width: 7rem">
        <template #body="{ data }">
          <Tag v-if="hitung[data.id]" :value="teksSelisih(Math.round((hitung[data.id].stok_baru - data.stok) * 100) / 100)" :severity="tanda(Math.round((hitung[data.id].stok_baru - data.stok) * 100) / 100)" />
        </template>
      </Column>
    </DataTable>
  </div>

  <div class="panel bawah">
    <div class="ringkas">
      <strong>{{ daftar.length }} barang dihitung</strong>
      <span class="muted">{{ beda.length }} berbeda · nilai selisih {{ nilai < 0 ? '-' : '' }}{{ rp(Math.abs(nilai)) }}</span>
    </div>
    <InputText v-model="keterangan" placeholder="Keterangan, mis. opname akhir Desember" maxlength="200" class="ket" aria-label="Keterangan opname" />
    <Button label="Buang" icon="pi pi-trash" severity="secondary" text :disabled="!daftar.length || saving" @click="kosongkan" />
    <Button label="Simpan Opname" icon="pi pi-check" :loading="saving" :disabled="!daftar.length || keterangan.trim().length < 3" @click="simpan" />
  </div>
</template>

<style scoped>
.toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  padding: 14px 16px;
  border-bottom: 1px solid var(--p-content-border-color);
}
.cari {
  flex: 1 1 280px;
}
.filter {
  min-width: 12rem;
}
.blok {
  display: block;
}
.hitung {
  display: flex;
  align-items: center;
  gap: 4px;
  max-width: 12rem;
}
.bawah {
  position: sticky;
  bottom: 0;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-top: 16px;
  padding: 14px 16px;
  box-shadow: 0 -4px 16px rgb(0 0 0 / 0.06);
}
.ringkas {
  display: flex;
  flex-direction: column;
  margin-right: auto;
}
.ket {
  flex: 1 1 16rem;
  max-width: 24rem;
}
</style>
