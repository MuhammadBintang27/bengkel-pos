<script setup>
import { ref, watch } from 'vue'
import { errMsg, fieldErrors, post } from '@/api/http'
import { useShiftStore } from '@/stores/shift'
import { METODE, rp } from '@/utils/format'

// Terima pembayaran bon (sebagian atau sisanya). Mengirim transaksi terbaru lewat 'lunas'.
const props = defineProps({ transaksi: { type: Object, default: null } })
const visible = defineModel('visible', { default: false })
const emit = defineEmits(['lunas'])

const shift = useShiftStore()
const jumlah = ref(null)
const metode = ref('tunai')
const error = ref('')
const saving = ref(false)

watch(visible, (v) => {
  if (!v) return
  jumlah.value = props.transaksi?.sisa_bon ?? null
  metode.value = 'tunai'
  error.value = ''
})

async function simpan() {
  saving.value = true
  error.value = ''
  try {
    const res = await post(`/transaksi/${props.transaksi.id}/pelunasan`, { jumlah: jumlah.value, metode: metode.value })
    emit('lunas', res.data)
    visible.value = false
  } catch (e) {
    error.value = Object.values(fieldErrors(e))[0] || errMsg(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <Dialog v-model:visible="visible" modal header="Terima Pembayaran Bon" :style="{ width: '28rem' }" :breakpoints="{ '600px': '94vw' }">
    <form v-if="transaksi" class="form" @submit.prevent="simpan">
      <div class="sisa">
        <small>{{ transaksi.nomor }} · sisa bon</small>
        <strong class="num">{{ rp(transaksi.sisa_bon) }}</strong>
      </div>
      <div class="field">
        <label for="pl-jumlah">Jumlah yang dibayar</label>
        <InputNumber v-model="jumlah" input-id="pl-jumlah" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" :max="transaksi.sisa_bon" fluid @input="jumlah = $event.value" />
        <div class="cepat">
          <Button label="Lunasi semua" size="small" severity="secondary" outlined type="button" @click="jumlah = transaksi.sisa_bon" />
        </div>
      </div>
      <div class="field">
        <label>Cara bayar</label>
        <SelectButton v-model="metode" :options="Object.entries(METODE).map(([v, m]) => ({ v, l: m.label }))" option-label="l" option-value="v" :allow-empty="false" />
      </div>
      <p v-if="jumlah && jumlah < transaksi.sisa_bon" class="muted info">Sisa setelah ini: {{ rp(transaksi.sisa_bon - jumlah) }}</p>
      <Message v-if="!shift.bisa" severity="warn" :closable="false">Shift belum dibuka. Pembayaran bon baru bisa dicatat setelah shift dibuka.</Message>
      <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="visible = false" />
        <Button type="submit" label="Simpan Pembayaran" icon="pi pi-check" :loading="saving" :disabled="!jumlah || !shift.bisa" />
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
.sisa {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 14px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--p-orange-500) 10%, transparent);
}
.sisa small {
  color: var(--p-text-muted-color);
}
.sisa strong {
  font-size: 1.8rem;
}
.cepat {
  margin-top: 6px;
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
