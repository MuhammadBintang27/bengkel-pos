<script setup>
import { ref } from 'vue'
import { useRun } from '@/composables/useRun'
import { useShiftStore } from '@/stores/shift'

// Muncul di halaman transaksi saat shift belum dibuka, lengkap dengan formulir buka shift supaya tidak perlu pindah halaman.
const shift = useShiftStore()
const run = useRun()
const modal = ref(null)
const saving = ref(false)

async function buka() {
  saving.value = true
  if (await run(() => shift.buka(modal.value), 'Shift dibuka')) modal.value = null
  await shift.muat() // gagal pun dimuat ulang: shift mungkin sudah dibuka kasir lain
  saving.value = false
}
</script>

<template>
  <form v-if="shift.perluBuka" class="banner" role="alert" @submit.prevent="buka">
    <i class="pi pi-lock ikon" />
    <div class="teks">
      <strong>Shift belum dibuka</strong>
      <small>Isi uang awal di laci, lalu transaksi dan pembayaran bisa dilakukan.</small>
    </div>
    <InputNumber v-model="modal" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" placeholder="Modal awal" aria-label="Modal awal di laci" @input="modal = $event.value" />
    <Button type="submit" label="Buka Shift" icon="pi pi-lock-open" :loading="saving" :disabled="modal === null" />
  </form>
</template>

<style scoped>
.banner {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px 16px;
  margin-bottom: 16px;
  padding: 14px 18px;
  border: 1px solid var(--p-orange-400, #fb923c);
  border-radius: 12px;
  background: color-mix(in srgb, var(--p-orange-500, #f97316) 10%, var(--p-content-background));
}
.ikon {
  font-size: 1.3rem;
  color: var(--p-orange-500, #f97316);
}
.teks {
  flex: 1 1 14rem;
  display: flex;
  flex-direction: column;
}
.teks small {
  color: var(--p-text-muted-color);
}
</style>
