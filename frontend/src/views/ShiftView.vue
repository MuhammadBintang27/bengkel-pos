<script setup>
import { computed, onMounted, ref } from 'vue'
import { useConfirm } from 'primevue/useconfirm'
import { useShiftStore } from '@/stores/shift'
import { useRouter } from 'vue-router'
import { errMsg, get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import StatCard from '@/components/StatCard.vue'
import { useRun } from '@/composables/useRun'
import { useAuthStore } from '@/stores/auth'
import { rp, selisih, tglJam, uang } from '@/utils/format'

const auth = useAuthStore()
const confirm = useConfirm()
const run = useRun()
const shift = useShiftStore()
const router = useRouter()
const d = ref(null)
const error = ref('')
const modal = ref(null)
const fisik = ref(null)
const catatan = ref('')
const saving = ref(false)

const bisaUbah = computed(() => auth.role !== 'pusat')
const struk = (id) => router.push({ path: `/cetak/shift/${id}`, query: { print: 1 } })

async function load() {
  error.value = ''
  try {
    d.value = (await get('/shift')).data
  } catch (e) {
    error.value = errMsg(e)
  }
}
onMounted(load)

async function kirim(url, body, sukses) {
  saving.value = true
  const ok = await run(() => post(url, body), sukses)
  if (ok) {
    modal.value = fisik.value = null
    catatan.value = ''
  }
  await Promise.all([load(), shift.muat()]) // gagal pun dimuat ulang: shift mungkin sudah dibuka atau ditutup orang lain
  saving.value = false
  return ok
}

const buka = () => kirim('/shift', { modal_awal: modal.value }, 'Shift dibuka')

function tutup() {
  const id = d.value.aktif.id
  const body = { uang_fisik: fisik.value, catatan: catatan.value || null }
  confirm.require({
    header: 'Tutup shift?',
    message: `Uang di laci ${rp(body.uang_fisik)}. Setelah ditutup, angkanya tidak bisa diubah.`,
    icon: 'pi pi-lock',
    acceptProps: { label: 'Tutup Shift' },
    rejectProps: { label: 'Batal', severity: 'secondary', outlined: true },
    accept: async () => {
      if (await kirim(`/shift/${id}/tutup`, body, 'Shift ditutup')) struk(id)
    },
  })
}
</script>

<template>
  <PageHeader title="Shift Kasir" subtitle="Buka shift sebelum bertransaksi, tutup dengan menghitung uang di laci.">
    <Button label="Riwayat Shift" icon="pi pi-history" severity="secondary" outlined @click="router.push('/shift/riwayat')" />
  </PageHeader>

  <Message v-if="error" severity="error" :closable="false">{{ error }} <a href="#" class="underline" @click.prevent="load">Coba lagi</a></Message>
  <Skeleton v-else-if="!d" height="160px" border-radius="12px" />

  <template v-else>
    <template v-if="d.aktif">
      <Message severity="success" :closable="false" class="mb-3">Shift dibuka oleh {{ d.aktif.dibuka_oleh?.nama }} pada {{ tglJam(d.aktif.dibuka_at) }}.</Message>
      <section class="stats">
        <StatCard icon="kas" label="Modal awal" :value="rp(d.aktif.modal_awal)" hint="Uang di laci saat dibuka" tone="primary" />
        <StatCard icon="kas" label="Tunai masuk" :value="rp(d.aktif.kas.tunai_masuk)" :hint="`Semua cara bayar ${rp(d.aktif.kas.total_masuk)}`" tone="green" />
        <StatCard icon="laporan" label="Keluar dari laci" :value="rp(d.aktif.kas.total_keluar)" hint="Kasbon, komisi, supplier, prive" tone="orange" />
        <StatCard icon="kas" label="Seharusnya di laci" :value="uang(d.aktif.kas.seharusnya)" hint="Modal + tunai masuk − keluar" :tone="d.aktif.kas.seharusnya < 0 ? 'red' : 'primary'" />
      </section>

      <form v-if="bisaUbah && d.aktif.boleh_tutup" class="panel kotak" @submit.prevent="tutup">
        <h3>Tutup shift</h3>
        <div class="field">
          <label for="fisik">Uang di laci (hasil hitung)</label>
          <InputNumber v-model="fisik" input-id="fisik" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid @input="fisik = $event.value" />
          <small v-if="fisik !== null" aria-live="polite">{{ selisih(fisik - d.aktif.kas.seharusnya) }}</small>
        </div>
        <div class="field">
          <label for="catatan">Catatan (opsional)</label>
          <InputText id="catatan" v-model="catatan" maxlength="255" fluid />
        </div>
        <Button type="submit" label="Tutup Shift" icon="pi pi-lock" :loading="saving" :disabled="fisik === null" />
      </form>
      <Message v-else-if="bisaUbah" severity="info" :closable="false">Shift ini hanya bisa ditutup oleh {{ d.aktif.dibuka_oleh?.nama }} atau owner.</Message>
    </template>

    <form v-else-if="bisaUbah" class="panel kotak" @submit.prevent="buka">
      <h3>Buka shift</h3>
      <div class="field">
        <label for="modal">Modal awal di laci</label>
        <InputNumber v-model="modal" input-id="modal" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid @input="modal = $event.value" />
      </div>
      <Button type="submit" label="Buka Shift" icon="pi pi-lock-open" :loading="saving" :disabled="modal === null" />
    </form>
    <Message v-else severity="info" :closable="false">Tidak ada shift yang terbuka.</Message>

  </template>
</template>

<style scoped>
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}
.kotak {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 14px;
  max-width: 28rem;
  padding: 20px;
}
.kotak .field {
  width: 100%;
}
h3 {
  margin: 0;
  font-size: 1rem;
}
</style>
