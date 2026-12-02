<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useConfirm } from 'primevue/useconfirm'
import { errMsg, fieldErrors, get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import StatCard from '@/components/StatCard.vue'
import { useRun } from '@/composables/useRun'
import { useAuthStore } from '@/stores/auth'
import { useShiftStore } from '@/stores/shift'
import { rp, tgl, ymd } from '@/utils/format'

const auth = useAuthStore()
const shift = useShiftStore()
const run = useRun()
const confirm = useConfirm()

const JENIS = ['Listrik', 'Air', 'Internet & pulsa', 'Bensin & transport', 'Makan & minum', 'Gaji karyawan', 'Sewa tempat', 'Perawatan alat', 'Kebersihan', 'Lain-lain']
const bulan = ref(new Date())
const d = ref(null)
const error = ref('')

const dlg = ref(false)
const kosong = () => ({ kategori: '', keterangan: '', jumlah: null, sumber: 'laci', tanggal: new Date() })
const f = ref(kosong())
const errors = ref({})
const saving = ref(false)

const bisaUbah = computed(() => auth.role !== 'pusat')
const perKategori = computed(() => {
  const per = {}
  for (const p of d.value?.data || []) if (!p.batal_at) per[p.kategori] = (per[p.kategori] || 0) + p.jumlah
  return Object.entries(per).sort((a, b) => b[1] - a[1])
})

async function load() {
  error.value = ''
  const a = new Date(bulan.value.getFullYear(), bulan.value.getMonth(), 1)
  const b = new Date(bulan.value.getFullYear(), bulan.value.getMonth() + 1, 0)
  try {
    d.value = await get('/pengeluaran', { dari: ymd(a), sampai: ymd(b) })
  } catch (e) {
    error.value = errMsg(e)
  }
}
onMounted(load)
watch(bulan, (v) => v && load())

function buka() {
  f.value = kosong()
  errors.value = {}
  dlg.value = true
}

async function simpan() {
  saving.value = true
  errors.value = {}
  try {
    await post('/pengeluaran', { ...f.value, tanggal: ymd(f.value.tanggal), keterangan: f.value.keterangan || null })
    dlg.value = false
    await load()
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) errors.value = { umum: errMsg(e) }
  } finally {
    saving.value = false
  }
}

function batal(p) {
  confirm.require({
    header: 'Batalkan pengeluaran?',
    message: `${p.kategori} ${rp(p.jumlah)} pada ${tgl(p.tanggal)}. Uangnya dianggap tidak jadi keluar.`,
    icon: 'pi pi-times',
    acceptProps: { label: 'Batalkan', severity: 'danger' },
    rejectProps: { label: 'Kembali', severity: 'secondary', outlined: true },
    accept: async () => {
      if (await run(() => post(`/pengeluaran/${p.id}/batal`, { alasan: 'Dibatalkan owner' }), 'Pengeluaran dibatalkan')) load()
    },
  })
}
</script>

<template>
  <PageHeader title="Pengeluaran" subtitle="Uang keluar untuk keperluan bengkel: listrik, bensin, gaji, sewa, dan lainnya.">
    <DatePicker v-model="bulan" view="month" date-format="MM yy" show-icon :manual-input="false" :max-date="new Date()" aria-label="Pilih bulan" />
    <Button v-if="bisaUbah" label="Catat Pengeluaran" icon="pi pi-plus" @click="buka" />
  </PageHeader>

  <Message v-if="error" severity="error" :closable="false">{{ error }} <a href="#" class="underline" @click.prevent="load">Coba lagi</a></Message>
  <Skeleton v-else-if="!d" height="200px" border-radius="12px" />

  <template v-else>
    <section class="stats">
      <StatCard icon="laporan" label="Total bulan ini" :value="rp(d.total)" :hint="`${d.data.filter((p) => !p.batal_at).length} catatan`" tone="orange" />
      <StatCard v-if="perKategori.length" icon="kas" label="Paling besar" :value="rp(perKategori[0][1])" :hint="perKategori[0][0]" />
    </section>

    <div class="panel">
      <DataTable :value="d.data" data-key="id" scrollable>
        <template #empty>Belum ada pengeluaran pada bulan ini.</template>
        <Column header="Tanggal" style="min-width: 8rem"><template #body="{ data }">{{ tgl(data.tanggal) }}</template></Column>
        <Column header="Jenis" style="min-width: 12rem">
          <template #body="{ data }">
            <strong :class="{ coret: data.batal_at }">{{ data.kategori }}</strong>
            <small v-if="data.keterangan" class="muted blok">{{ data.keterangan }}</small>
          </template>
        </Column>
        <Column header="Dari"><template #body="{ data }">{{ data.sumber === 'laci' ? 'Laci kasir' : 'Luar laci' }}</template></Column>
        <Column header="Dicatat"><template #body="{ data }"><span class="muted">{{ data.user?.nama }}</span></template></Column>
        <Column header="Jumlah" body-class="kanan" header-class="kanan">
          <template #body="{ data }">
            <Tag v-if="data.batal_at" value="Batal" severity="danger" />
            <strong v-else class="num">{{ rp(data.jumlah) }}</strong>
          </template>
        </Column>
        <Column v-if="auth.role === 'owner'" style="width: 3rem">
          <template #body="{ data }"><Button v-if="!data.batal_at" icon="pi pi-times" text rounded severity="danger" size="small" aria-label="Batalkan pengeluaran" @click="batal(data)" /></template>
        </Column>
      </DataTable>
    </div>
  </template>

  <Dialog v-model:visible="dlg" modal header="Catat Pengeluaran" :style="{ width: '30rem' }" :breakpoints="{ '600px': '94vw' }">
    <form class="form" @submit.prevent="simpan">
      <div class="field">
        <label for="pg-jenis">Untuk apa?</label>
        <div class="pilih" role="group" aria-label="Jenis pengeluaran">
          <Button v-for="j in JENIS" :key="j" :label="j" size="small" severity="secondary" outlined :class="{ on: f.kategori === j }" type="button" @click="f.kategori = j" />
        </div>
        <InputText id="pg-jenis" v-model="f.kategori" maxlength="40" placeholder="Atau tulis sendiri" fluid :invalid="!!errors.kategori" />
        <small v-if="errors.kategori" class="err">{{ errors.kategori }}</small>
      </div>
      <div class="field">
        <label for="pg-jumlah">Jumlah</label>
        <InputNumber v-model="f.jumlah" input-id="pg-jumlah" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid :invalid="!!errors.jumlah" @input="f.jumlah = $event.value" />
        <small v-if="errors.jumlah" class="err">{{ errors.jumlah }}</small>
      </div>
      <div class="field">
        <label for="pg-ket">Keterangan <span class="muted">(opsional)</span></label>
        <InputText id="pg-ket" v-model="f.keterangan" maxlength="200" placeholder="Mis. token listrik bulan Desember" fluid />
      </div>
      <template v-if="auth.role === 'owner'">
        <div class="field">
          <label>Uangnya dari</label>
          <SelectButton v-model="f.sumber" :options="[{ l: 'Laci kasir', v: 'laci' }, { l: 'Luar laci (transfer, dompet)', v: 'luar' }]" option-label="l" option-value="v" :allow-empty="false" />
        </div>
        <div class="field">
          <label for="pg-tgl">Tanggal</label>
          <DatePicker v-model="f.tanggal" input-id="pg-tgl" date-format="dd/mm/yy" :max-date="new Date()" fluid />
        </div>
      </template>
      <p v-else class="muted info">Uang diambil dari laci kasir hari ini dan ikut dihitung di shift.</p>
      <Message v-if="f.sumber === 'laci' && !shift.bisa" severity="warn" :closable="false">Shift belum dibuka. Pengeluaran dari laci baru bisa dicatat setelah shift dibuka.</Message>
      <Message v-if="errors.umum || errors.shift" severity="error" :closable="false">{{ errors.umum || errors.shift }}</Message>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="dlg = false" />
        <Button type="submit" label="Simpan" icon="pi pi-check" :loading="saving" :disabled="!f.kategori.trim() || !f.jumlah" />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}
.form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.pilih {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 8px;
}
.pilih .on {
  border-color: var(--p-primary-color);
  color: var(--accent-text);
  box-shadow: 0 0 0 1px var(--p-primary-color);
}
.blok {
  display: block;
}
.coret {
  text-decoration: line-through;
}
.info {
  margin: 0;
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
