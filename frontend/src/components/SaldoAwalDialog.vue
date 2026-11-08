<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useToast } from 'primevue/usetoast'
import { errMsg, fieldErrors, post } from '@/api/http'
import { rp, ymd } from '@/utils/format'

// Saldo awal saat mulai memakai sistem. Dicatat sekali; selisih aset − utang otomatis jadi Modal Pemilik.
const visible = defineModel('visible', { default: false })
const emit = defineEmits(['saved'])
const toast = useToast()

const f = reactive({ tanggal: new Date(), kas_laci: 0, bank: 0, piutang_kasbon: 0, utang_usaha: 0 })
const errors = ref({})
const saving = ref(false)
const modal = computed(() => f.kas_laci + f.bank + f.piutang_kasbon - f.utang_usaha)

watch(visible, (v) => {
  if (v) {
    Object.assign(f, { tanggal: new Date(), kas_laci: 0, bank: 0, piutang_kasbon: 0, utang_usaha: 0 })
    errors.value = {}
  }
})

async function simpan() {
  saving.value = true
  errors.value = {}
  try {
    const res = await post('/akuntansi/saldo-awal', { ...f, tanggal: ymd(f.tanggal) })
    toast.add({ severity: 'success', summary: 'Saldo awal tercatat', detail: res.message, life: 4000 })
    visible.value = false
    emit('saved')
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: 'Gagal menyimpan', detail: errMsg(e), life: 5000 })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <Dialog v-model:visible="visible" modal header="Saldo Awal" :style="{ width: '30rem' }" :breakpoints="{ '600px': '94vw' }" :closable="!saving">
    <form class="form" @submit.prevent="simpan">
      <p class="muted info">Isi kondisi keuangan pada hari pertama memakai sistem. Hanya bisa dicatat sekali. Barang dan stok awal dicatat lewat Master Data (isi Stok awal dan Harga beli).</p>
      <div class="field"><label for="sa-tgl">Tanggal mulai</label><DatePicker v-model="f.tanggal" input-id="sa-tgl" date-format="dd/mm/yy" :max-date="new Date()" fluid /></div>
      <div class="field">
        <label for="sa-kas">Uang tunai di laci</label>
        <InputNumber v-model="f.kas_laci" input-id="sa-kas" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid :invalid="!!errors.kas_laci" />
        <small v-if="errors.kas_laci" class="err">{{ errors.kas_laci }}</small>
      </div>
      <div class="field"><label for="sa-bank">Saldo bank / e-wallet</label><InputNumber v-model="f.bank" input-id="sa-bank" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid /></div>
      <div class="field"><label for="sa-kasbon">Kasbon mekanik yang belum dipotong</label><InputNumber v-model="f.piutang_kasbon" input-id="sa-kasbon" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid /></div>
      <div class="field"><label for="sa-utang">Utang ke supplier yang belum dibayar</label><InputNumber v-model="f.utang_usaha" input-id="sa-utang" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid /></div>
      <div class="hasil">Modal Pemilik otomatis <strong class="num">{{ rp(modal) }}</strong></div>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="visible = false" />
        <Button type="submit" label="Simpan Saldo Awal" icon="pi pi-check" :loading="saving" :disabled="!(f.kas_laci || f.bank || f.piutang_kasbon || f.utang_usaha)" />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.info {
  margin: 0;
}
.hasil {
  display: flex;
  justify-content: space-between;
  padding: 12px 14px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--p-primary-color) 6%, transparent);
}
.aksi {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
