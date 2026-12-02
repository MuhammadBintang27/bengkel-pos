<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { errMsg, get } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import StatCard from '@/components/StatCard.vue'
import { useAuthStore } from '@/stores/auth'
import { jam, rp, selisih, tglHari, tglJam, uang, ymd } from '@/utils/format'

const router = useRouter()
const auth = useAuthStore()
const daftar = ref(null)
const error = ref('')
const memuat = ref(false)
const kasir = ref(null)
const hanyaSelisih = ref(false)
const terbuka = ref({})

const sekarang = () => new Date()
const mundur = (n) => new Date(Date.now() - n * 864e5)
const bulanIni = (k = 0) => new Date(sekarang().getFullYear(), sekarang().getMonth() - k, 1)
const PRESET = [
  { v: 'hari', l: 'Hari ini', r: () => [sekarang(), sekarang()] },
  { v: '7', l: '7 hari', r: () => [mundur(6), sekarang()] },
  { v: 'bulan', l: 'Bulan ini', r: () => [bulanIni(), sekarang()] },
  { v: '3bulan', l: '3 bulan', r: () => [bulanIni(2), sekarang()] },
]
const preset = ref('bulan')
const rentang = ref(PRESET[2].r())

watch(preset, (v) => {
  const p = PRESET.find((x) => x.v === v)
  if (p) rentang.value = p.r()
})
// Memuat hanya bila kedua ujung rentang sudah terisi.
watch(rentang, (v) => v?.[0] && v?.[1] && load())

async function load() {
  const [a, b] = rentang.value
  memuat.value = true
  error.value = ''
  try {
    daftar.value = (await get('/shift/riwayat', { dari: ymd(a), sampai: ymd(b) })).data
  } catch (e) {
    error.value = e.response?.data?.errors ? Object.values(e.response.data.errors)[0][0] : errMsg(e)
  } finally {
    memuat.value = false
  }
}
onMounted(load)

const warna = (n) => (n === 0 ? 'success' : n < 0 ? 'danger' : 'warn')
const beda = (s) => s.uang_fisik - s.seharusnya
const struk = (id) => router.push({ path: `/cetak/shift/${id}`, query: { print: 1 } })

const pilihanKasir = computed(() => [...new Map((daftar.value || []).map((s) => [s.dibuka_user_id, s.dibuka_oleh?.nama])).entries()].map(([id, nama]) => ({ id, nama })))
const disaring = computed(() =>
  (daftar.value || []).filter((s) => (!kasir.value || s.dibuka_user_id === kasir.value) && (!hanyaSelisih.value || (s.ditutup_at && beda(s) !== 0))),
)

// Dikelompokkan per tanggal buka; shift yang masih berjalan ikut dihitung penjualannya tetapi belum punya selisih.
const hari = computed(() => {
  const per = new Map()
  for (const s of disaring.value) {
    const k = ymd(new Date(s.dibuka_at))
    if (!per.has(k)) per.set(k, { tanggal: k, waktu: s.dibuka_at, shifts: [] })
    per.get(k).shifts.unshift(s) // dalam sehari, shift pertama di atas
  }
  return [...per.values()].map((h) => {
    const tutup = h.shifts.filter((s) => s.ditutup_at)
    return {
      ...h,
      berjalan: h.shifts.some((s) => !s.ditutup_at),
      penjualan: h.shifts.reduce((a, s) => a + s.rincian.total_masuk, 0),
      selisih: tutup.length ? tutup.reduce((a, s) => a + beda(s), 0) : null,
    }
  })
})
const totalSelisih = computed(() => disaring.value.filter((s) => s.ditutup_at).reduce((a, s) => a + beda(s), 0))

// Excel Indonesia memakai titik koma sebagai pemisah kolom dan butuh BOM untuk membaca UTF-8.
function unduh() {
  const sel = (v) => `"${String(v ?? '').replaceAll('"', '""')}"`
  const baris = [
    ['Tanggal', 'Dibuka', 'Kasir buka', 'Ditutup', 'Kasir tutup', 'Modal awal', 'Penjualan', 'Tunai masuk', 'Keluar dari laci', 'Seharusnya', 'Uang fisik', 'Selisih', 'Catatan'],
    ...disaring.value.map((s) => {
      const t = !!s.ditutup_at
      return [ymd(new Date(s.dibuka_at)), tglJam(s.dibuka_at), s.dibuka_oleh?.nama, t ? tglJam(s.ditutup_at) : 'Berjalan', s.ditutup_oleh?.nama, s.modal_awal, s.rincian.total_masuk,
        s.rincian.tunai_masuk, s.rincian.total_keluar, t ? s.seharusnya : '', t ? s.uang_fisik : '', t ? beda(s) : '', s.catatan]
    }),
  ]
  const [a, b] = rentang.value
  const link = document.createElement('a')
  link.href = URL.createObjectURL(new Blob(['﻿' + baris.map((r) => r.map(sel).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' }))
  link.download = `riwayat-shift_${ymd(a)}_${ymd(b)}.csv`
  link.click()
  URL.revokeObjectURL(link.href)
}
</script>

<template>
  <PageHeader title="Riwayat Shift" subtitle="Buka-tutup kasir, penjualan, dan selisih kas per shift">
    <SelectButton v-model="preset" :options="PRESET" option-label="l" option-value="v" :allow-empty="false" aria-label="Periode cepat" />
    <DatePicker v-model="rentang" selection-mode="range" date-format="dd/mm/yy" show-icon :manual-input="false" :max-date="new Date()" aria-label="Rentang tanggal" @update:model-value="preset = ''" />
    <Button label="Excel" icon="pi pi-file-excel" severity="secondary" outlined :disabled="!disaring.length" @click="unduh" />
  </PageHeader>

  <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
  <div v-else-if="!daftar" class="stats"><Skeleton v-for="i in 2" :key="i" height="96px" border-radius="12px" /></div>

  <div v-else :class="{ pudar: memuat }">
    <section class="stats">
      <StatCard icon="kas" label="Jumlah shift" :value="String(disaring.length)" />
      <StatCard icon="laporan" label="Total selisih kas" :value="uang(totalSelisih)" :tone="totalSelisih < 0 ? 'red' : 'primary'" hint="Uang fisik dikurangi yang seharusnya, shift yang sudah ditutup" />
    </section>

    <div class="panel kotak">
      <div class="filter">
        <Select v-if="auth.isOwner" v-model="kasir" :options="pilihanKasir" option-label="nama" option-value="id" show-clear placeholder="Semua kasir" class="kasir" aria-label="Filter kasir" />
        <label class="cek"><Checkbox v-model="hanyaSelisih" binary /> Hanya yang ada selisih kas</label>
      </div>

      <DataTable v-model:expanded-rows="terbuka" :value="hari" data-key="tanggal" row-hover scrollable>
        <template #empty>Tidak ada shift pada periode ini.</template>
        <Column expander style="width: 3rem" />
        <Column header="Tanggal" style="min-width: 14rem">
          <template #body="{ data }">
            <strong class="tanggal">{{ tglHari(data.waktu) }}</strong>
            <Tag v-if="data.berjalan" value="Berjalan" severity="info" class="ml" />
          </template>
        </Column>
        <Column header="Shift"><template #body="{ data }">{{ data.shifts.length }}</template></Column>
        <Column header="Penjualan"><template #body="{ data }">{{ rp(data.penjualan) }}</template></Column>
        <Column header="Selisih" style="min-width: 12rem">
          <template #body="{ data }"><Tag v-if="data.selisih !== null" :value="selisih(data.selisih)" :severity="warna(data.selisih)" /></template>
        </Column>

        <template #expansion="{ data: h }">
          <DataTable :value="h.shifts" data-key="id" size="small" scrollable class="dalam">
            <Column header="Dibuka" style="min-width: 9rem">
              <template #body="{ data }">{{ jam(data.dibuka_at) }}<small class="muted blok">{{ data.dibuka_oleh?.nama }}</small></template>
            </Column>
            <Column header="Ditutup" style="min-width: 9rem">
              <template #body="{ data }">
                <template v-if="data.ditutup_at">
                  {{ ymd(new Date(data.ditutup_at)) === h.tanggal ? jam(data.ditutup_at) : tglJam(data.ditutup_at) }}<small class="muted blok">{{ data.ditutup_oleh?.nama }}</small>
                </template>
                <Tag v-else value="Berjalan" severity="info" />
              </template>
            </Column>
            <Column header="Modal awal"><template #body="{ data }">{{ rp(data.modal_awal) }}</template></Column>
            <Column header="Penjualan"><template #body="{ data }">{{ rp(data.rincian.total_masuk) }}</template></Column>
            <Column header="Tunai masuk"><template #body="{ data }">{{ rp(data.rincian.tunai_masuk) }}</template></Column>
            <Column header="Keluar"><template #body="{ data }">{{ rp(data.rincian.total_keluar) }}</template></Column>
            <Column header="Seharusnya"><template #body="{ data }">{{ data.ditutup_at ? uang(data.seharusnya) : '-' }}</template></Column>
            <Column header="Uang fisik"><template #body="{ data }">{{ data.ditutup_at ? rp(data.uang_fisik) : '-' }}</template></Column>
            <Column header="Selisih" style="min-width: 12rem">
              <template #body="{ data }">
                <Tag v-if="data.ditutup_at" :value="selisih(beda(data))" :severity="warna(beda(data))" />
                <small v-if="data.catatan" class="muted blok">{{ data.catatan }}</small>
              </template>
            </Column>
            <Column header="Struk">
              <template #body="{ data }"><Button v-if="data.ditutup_at" icon="pi pi-print" severity="secondary" outlined aria-label="Struk penutupan shift" @click="struk(data.id)" /></template>
            </Column>
          </DataTable>
        </template>
      </DataTable>
    </div>
  </div>
</template>

<style scoped>
.mb {
  margin-bottom: 16px;
}
.pudar {
  opacity: 0.55;
  transition: opacity 0.15s;
}
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}
.kotak {
  padding: 20px;
}
.filter {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
  margin-bottom: 16px;
}
.kasir {
  min-width: 14rem;
}
.cek {
  display: flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
}
.tanggal {
  color: var(--accent-text);
}
.ml {
  margin-left: 8px;
}
.blok {
  display: block;
}
.dalam {
  margin: 4px 0 8px;
}
</style>
