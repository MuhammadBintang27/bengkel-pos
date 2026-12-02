<script setup>
import { ref, watch } from 'vue'
import PilihMekanik from '@/components/PilihMekanik.vue'
import { bagiRata, porsiSah } from '@/utils/porsi'

// Setelah memilih jasa dari kotak cari: tentukan mekanik (satu atau lebih) dan harga.
// Pilihan mekanik diingat untuk jasa berikutnya, karena biasanya mekanik yang sama mengerjakan beberapa jasa.
// kirim(data) menambahkan ke transaksi dan mengembalikan true bila berhasil.
const props = defineProps({ jasa: Object, mekaniks: { type: Array, default: () => [] }, kirim: { type: Function, required: true } })
const visible = defineModel('visible', { default: false })

const mekaniksPilih = ref([]) // [{ mekanik_id, porsi }]
const harga = ref(null)
const saving = ref(false)

watch(visible, (v) => {
  if (!v) return
  harga.value = props.jasa?.harga_standar ?? null
  if (!mekaniksPilih.value.length && props.mekaniks.length === 1) mekaniksPilih.value = bagiRata([props.mekaniks[0].id])
})

async function simpan() {
  saving.value = true
  const ok = await props.kirim({ jasa_id: props.jasa.id, nama: props.jasa.nama, harga: harga.value, mekaniks: mekaniksPilih.value })
  saving.value = false
  if (ok) visible.value = false
}
</script>

<template>
  <Dialog v-model:visible="visible" modal :header="jasa?.nama || 'Tambah jasa'" :style="{ width: '30rem' }" :breakpoints="{ '600px': '94vw' }">
    <form class="form" @submit.prevent="simpan">
      <p v-if="jasa?.baru" class="muted baru"><i class="pi pi-info-circle" /> Jasa ini belum ada di daftar. Hanya dicatat di transaksi ini.</p>
      <div class="field">
        <label for="pj-mek">Mekanik <small class="muted">(boleh lebih dari satu, komisi dibagi sesuai porsi)</small></label>
        <PilihMekanik v-model="mekaniksPilih" :options="mekaniks" input-id="pj-mek" />
      </div>
      <div class="field">
        <label for="pj-harga">Harga</label>
        <InputNumber v-model="harga" input-id="pj-harga" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid @input="harga = $event.value" />
      </div>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="visible = false" />
        <Button type="submit" label="Tambah jasa" icon="pi pi-plus" :loading="saving" :disabled="harga == null || !porsiSah(mekaniksPilih)" />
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
.baru {
  margin: 0;
}
.aksi {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
