<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'primevue/usetoast'
import { errMsg, fieldErrors, get, post, put } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import TableSkeleton from '@/components/TableSkeleton.vue'
import { JENIS } from '@/composables/useIstilah'
import { useAuthStore } from '@/stores/auth'
import { rp, ymd } from '@/utils/format'

const auth = useAuthStore()
const toast = useToast()

const cabang = ref(null)
const error = ref('')
const awalBulan = new Date(new Date().getFullYear(), new Date().getMonth(), 1)
const rentang = ref([awalBulan, new Date()])
const ringkas = ref(null)

const pemilik = computed(() => [...new Map((cabang.value || []).map((c) => [c.pemilik.id, c.pemilik])).values()])
const aktif = computed(() => (cabang.value || []).filter((c) => c.aktif).length)
const penuh = computed(() => aktif.value >= (auth.cabang.maks || 1))

async function muat() {
  error.value = ''
  try {
    cabang.value = (await get('/cabang')).data
  } catch (e) {
    error.value = errMsg(e)
  }
}
async function muatRingkasan() {
  const [dari, sampai] = rentang.value || []
  if (!dari || !sampai) return
  try {
    ringkas.value = (await get('/cabang/ringkasan', { dari: ymd(dari), sampai: ymd(sampai) })).data
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Laporan tidak bisa dimuat', detail: errMsg(e), life: 5000 })
  }
}
watch(rentang, muatRingkasan)
onMounted(() => {
  muat()
  muatRingkasan()
})

// ---------------------------------------------------------------- tambah / ubah
const dialog = ref(false)
const id = ref(null)
const form = reactive({})
const errors = ref({})
const saving = ref(false)
const e = (k) => errors.value[k]

function buka(c = null) {
  id.value = c?.id ?? null
  Object.assign(form, {
    kode: c?.kode ?? '', nama: c?.nama ?? '', alamat: c?.alamat ?? '', telepon: c?.telepon ?? '', jenis: c?.jenis ?? 'motor', aktif: c?.aktif ?? true,
    pemilik_id: c?.pemilik_id ?? null, pemilik_nama: '', owner: { nama: '', username: '', password: '' },
  })
  errors.value = {}
  dialog.value = true
}

async function simpan() {
  saving.value = true
  errors.value = {}
  const isi = { ...form, pemilik_nama: form.pemilik_nama.trim() || null }
  if (id.value) delete isi.owner
  if (isi.pemilik_nama) delete isi.pemilik_id
  try {
    const res = id.value ? await put(`/cabang/${id.value}`, isi) : await post('/cabang', isi)
    toast.add({ severity: 'success', summary: res.message, life: 3000 })
    dialog.value = false
    await auth.fetchMe() // jumlah cabang menentukan menu yang tampil
    muat()
    muatRingkasan()
  } catch (err) {
    errors.value = fieldErrors(err)
    if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: 'Gagal menyimpan', detail: errMsg(err), life: 5000 })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <PageHeader title="Cabang" :subtitle="`${aktif} dari ${auth.cabang.maks} cabang pada paket Anda dipakai.`">
    <Button label="Tambah Cabang" icon="pi pi-plus" :disabled="penuh" @click="buka()" />
  </PageHeader>
  <Message v-if="penuh" severity="info" :closable="false" class="mb-3">Jatah cabang sudah terpakai semua. Hubungi penjual untuk menambah paket.</Message>
  <Message v-if="error" severity="error" :closable="false" class="mb-3">{{ error }} <a href="#" class="underline" @click.prevent="muat">Coba lagi</a></Message>

  <div class="panel">
    <TableSkeleton v-if="!cabang" :cols="5" />
    <DataTable v-else :value="cabang" data-key="id" scrollable>
      <Column header="Kode"><template #body="{ data }"><strong>{{ data.kode }}</strong></template></Column>
      <Column header="Nama" style="min-width: 12rem">
        <template #body="{ data }">{{ data.nama }} <Tag v-if="!data.aktif" value="Nonaktif" severity="secondary" /></template>
      </Column>
      <Column header="Pemilik" style="min-width: 10rem"><template #body="{ data }">{{ data.pemilik.nama }}</template></Column>
      <Column header="Alamat" style="min-width: 14rem"><template #body="{ data }">{{ data.alamat || '-' }}</template></Column>
      <Column style="width: 4rem">
        <template #body="{ data }"><Button icon="pi pi-pencil" text rounded :aria-label="`Ubah ${data.nama}`" @click="buka(data)" /></template>
      </Column>
    </DataTable>
  </div>

  <div class="panel laporan">
    <header>
      <h2>Laporan per cabang</h2>
      <DatePicker v-model="rentang" selection-mode="range" date-format="dd M yy" :manual-input="false" aria-label="Rentang tanggal" />
    </header>
    <p class="muted">Hanya cabang milik pemilik pertama. Transfer antar cabang sepemilik tidak dihitung sebagai omzet.</p>
    <TableSkeleton v-if="!ringkas" :cols="5" />
    <DataTable v-else :value="ringkas.cabang" data-key="id" scrollable>
      <Column header="Cabang" footer="Gabungan" style="min-width: 10rem"><template #body="{ data }">{{ data.nama }}</template></Column>
      <Column header="Transaksi" :footer="String(ringkas.total.transaksi)"><template #body="{ data }">{{ data.transaksi }}</template></Column>
      <Column header="Omzet" :footer="rp(ringkas.total.omzet)"><template #body="{ data }">{{ rp(data.omzet) }}</template></Column>
      <Column header="Modal barang" :footer="rp(ringkas.total.hpp)"><template #body="{ data }">{{ rp(data.hpp) }}</template></Column>
      <Column header="Komisi" :footer="rp(ringkas.total.komisi)"><template #body="{ data }">{{ rp(data.komisi) }}</template></Column>
      <Column header="Laba kotor" :footer="rp(ringkas.total.laba_kotor)"><template #body="{ data }"><strong>{{ rp(data.laba_kotor) }}</strong></template></Column>
      <Column header="Nilai stok" :footer="rp(ringkas.total.nilai_stok)"><template #body="{ data }">{{ rp(data.nilai_stok) }}</template></Column>
    </DataTable>
  </div>

  <Dialog v-model:visible="dialog" modal :header="id ? 'Ubah Cabang' : 'Tambah Cabang'" :style="{ width: '36rem' }" :breakpoints="{ '700px': '94vw' }" :closable="!saving">
    <form class="form" @submit.prevent="simpan">
      <div class="field">
        <label for="c-kode">Kode (2-3 huruf)</label>
        <InputText id="c-kode" v-model="form.kode" maxlength="3" fluid :invalid="!!e('kode')" placeholder="BKS" />
        <small v-if="e('kode')" class="err">{{ e('kode') }}</small>
      </div>
      <div class="field">
        <label for="c-nama">Nama cabang</label>
        <InputText id="c-nama" v-model="form.nama" fluid :invalid="!!e('nama')" />
        <small v-if="e('nama')" class="err">{{ e('nama') }}</small>
      </div>
      <div class="field full">
        <label for="c-alamat">Alamat (tampil di nota)</label>
        <InputText id="c-alamat" v-model="form.alamat" fluid />
      </div>
      <div class="field">
        <label for="c-telp">Telepon</label>
        <InputText id="c-telp" v-model="form.telepon" fluid inputmode="tel" />
      </div>
      <div class="field">
        <label>Jenis bengkel</label>
        <Select v-model="form.jenis" :options="JENIS" option-label="label" option-value="value" fluid aria-label="Jenis bengkel" />
      </div>
      <div class="field">
        <label>Pemilik</label>
        <Select v-model="form.pemilik_id" :options="pemilik" option-label="nama" option-value="id" placeholder="Sama dengan pemilik pertama" show-clear fluid aria-label="Pemilik" :disabled="!!form.pemilik_nama.trim()" />
        <small v-if="e('aktif')" class="err">{{ e('aktif') }}</small>
      </div>
      <div class="field">
        <label for="c-pb">Atau pemilik baru</label>
        <InputText id="c-pb" v-model="form.pemilik_nama" fluid placeholder="Isi bila pemiliknya orang lain" />
      </div>
      <label v-if="id" class="field full saklar"><ToggleSwitch v-model="form.aktif" /> Cabang aktif (cabang nonaktif tidak bisa login)</label>
      <template v-if="!id">
        <p class="full muted">Akun owner untuk cabang ini:</p>
        <div class="field">
          <label for="c-on">Nama</label>
          <InputText id="c-on" v-model="form.owner.nama" fluid :invalid="!!e('owner.nama')" />
          <small v-if="e('owner.nama')" class="err">{{ e('owner.nama') }}</small>
        </div>
        <div class="field">
          <label for="c-ou">Username</label>
          <InputText id="c-ou" v-model="form.owner.username" fluid autocomplete="off" :invalid="!!e('owner.username')" />
          <small v-if="e('owner.username')" class="err">{{ e('owner.username') }}</small>
        </div>
        <div class="field full">
          <label for="c-op">Password awal (minimal 6 karakter)</label>
          <InputText id="c-op" v-model="form.owner.password" type="password" fluid autocomplete="new-password" :invalid="!!e('owner.password')" />
          <small v-if="e('owner.password')" class="err">{{ e('owner.password') }}</small>
        </div>
      </template>
      <div class="actions full">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="dialog = false" />
        <Button type="submit" label="Simpan" icon="pi pi-check" :loading="saving" />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.laporan {
  margin-top: 16px;
  padding: 16px;
}
.laporan header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}
.form {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.full {
  grid-column: 1 / -1;
}
.saklar {
  flex-direction: row;
  align-items: center;
}
.actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
@media (max-width: 560px) {
  .form {
    grid-template-columns: 1fr;
  }
}
</style>
