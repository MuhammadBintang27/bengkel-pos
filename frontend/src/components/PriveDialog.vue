<script setup>
import { reactive, ref, watch } from 'vue'
import { useToast } from 'primevue/usetoast'
import { errMsg, fieldErrors, post } from '@/api/http'
import { ymd } from '@/utils/format'

// Prive: pemilik mengambil uang untuk keperluan pribadi. Mengurangi kas dan modal, bukan biaya usaha.
const visible = defineModel('visible', { default: false })
const emit = defineEmits(['saved'])
const toast = useToast()

const SUMBER = [{ l: 'Dari laci', v: 'laci' }, { l: 'Dari bank / e-wallet', v: 'luar' }]
const f = reactive({ tanggal: new Date(), jumlah: null, sumber: 'laci', keterangan: '' })
const errors = ref({})
const saving = ref(false)

watch(visible, (v) => {
  if (v) {
    Object.assign(f, { tanggal: new Date(), jumlah: null, sumber: 'laci', keterangan: '' })
    errors.value = {}
  }
})

async function simpan() {
  saving.value = true
  errors.value = {}
  try {
    await post('/akuntansi/prive', { ...f, tanggal: ymd(f.tanggal) })
    toast.add({ severity: 'success', summary: 'Prive tercatat', life: 3000 })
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
  <Dialog v-model:visible="visible" modal header="Ambil Uang Pribadi (Prive)" :style="{ width: '28rem' }" :breakpoints="{ '600px': '94vw' }" :closable="!saving">
    <form class="form" @submit.prevent="simpan">
      <p class="muted info">Catat uang usaha yang kamu ambil untuk keperluan pribadi. Ini mengurangi modal, bukan dihitung sebagai biaya usaha, jadi laba tidak berubah.</p>
      <div class="field"><label for="pv-tgl">Tanggal</label><DatePicker v-model="f.tanggal" input-id="pv-tgl" date-format="dd/mm/yy" :max-date="new Date()" fluid /></div>
      <div class="field">
        <label for="pv-jml">Jumlah <span class="req">*</span></label>
        <InputNumber v-model="f.jumlah" input-id="pv-jml" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid autofocus :invalid="!!errors.jumlah" />
        <small v-if="errors.jumlah" class="err">{{ errors.jumlah }}</small>
      </div>
      <div class="field"><label>Diambil dari</label><SelectButton v-model="f.sumber" :options="SUMBER" option-label="l" option-value="v" :allow-empty="false" /></div>
      <div class="field"><label for="pv-ket">Keterangan</label><InputText id="pv-ket" v-model="f.keterangan" maxlength="200" fluid placeholder="Mis. uang makan, keperluan rumah" /></div>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="visible = false" />
        <Button type="submit" label="Simpan" icon="pi pi-check" :loading="saving" :disabled="!f.jumlah" />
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
.aksi {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
