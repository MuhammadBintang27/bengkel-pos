<script setup>
import { onMounted, ref, watch } from 'vue'
import { errMsg, get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import { kata, Kata } from '@/composables/useIstilah'
import { useAuthStore } from '@/stores/auth'
import { tgl } from '@/utils/format'
import { waLink } from '@/utils/wa'

const auth = useAuthStore()
const rows = ref(null)
const error = ref('')
const hari = ref(60)
const PILIHAN = [
  { l: '1 bulan', v: 30 },
  { l: '2 bulan', v: 60 },
  { l: '3 bulan', v: 90 },
  { l: '6 bulan', v: 180 },
]

async function load() {
  error.value = ''
  try {
    rows.value = (await get('/pengingat', { hari: hari.value })).data
  } catch (e) {
    error.value = errMsg(e)
  }
}
onMounted(load)
watch(hari, load)

const lalu = (d) => Math.floor((Date.now() - new Date(d).getTime()) / 864e5)
const motor = (r) => [r.merk, r.tipe].filter(Boolean).join(' ')
const pesan = (r) =>
  `Halo ${r.nama}, kami dari ${auth.pengaturan.nama_bengkel || 'bengkel'}. ${Kata.value} ${r.plat}${motor(r) ? ` (${motor(r)})` : ''} terakhir servis pada ${tgl(r.terakhir)}. ` +
  `Sudah waktunya servis berkala lagi supaya tetap prima. Kami tunggu kedatangannya. Terima kasih.`

// Membuka WhatsApp lalu menandai sudah diingatkan; baris hilang dari daftar sampai servis berikutnya.
async function kirim(r) {
  window.open(waLink(r.telepon, pesan(r)), '_blank')
  try {
    await post(`/pengingat/${r.id}/tandai`)
    rows.value = rows.value.filter((x) => x.id !== r.id)
  } catch {
    /* tetap di daftar; bisa ditandai lagi nanti */
  }
}
</script>

<template>
  <PageHeader title="Pengingat Servis" :subtitle="`Pemilik ${kata} yang sudah lama tidak servis. Kirim pengingat lewat WhatsApp.`">
    <SelectButton v-model="hari" :options="PILIHAN" option-label="l" option-value="v" :allow-empty="false" aria-label="Terakhir servis lebih dari" />
  </PageHeader>

  <Message v-if="error" severity="error" :closable="false">{{ error }} <a href="#" class="underline" @click.prevent="load">Coba lagi</a></Message>
  <Skeleton v-else-if="!rows" height="200px" border-radius="12px" />

  <div v-else class="panel">
    <DataTable :value="rows" data-key="id" scrollable>
      <template #empty>Tidak ada yang perlu diingatkan. Pemilik tanpa nomor telepon tidak ikut ditampilkan.</template>
      <Column :header="Kata" style="min-width: 10rem">
        <template #body="{ data }"><strong>{{ data.plat }}</strong><small v-if="motor(data)" class="muted blok">{{ motor(data) }}</small></template>
      </Column>
      <Column header="Pemilik" style="min-width: 10rem">
        <template #body="{ data }">{{ data.nama }}<small class="muted blok">{{ data.telepon }}</small></template>
      </Column>
      <Column header="Servis terakhir" style="min-width: 10rem">
        <template #body="{ data }">{{ tgl(data.terakhir) }}<small class="muted blok">{{ lalu(data.terakhir) }} hari lalu</small></template>
      </Column>
      <Column style="width: 12rem">
        <template #body="{ data }">
          <Button v-if="waLink(data.telepon, '')" label="Kirim WhatsApp" icon="pi pi-whatsapp" size="small" severity="success" outlined @click="kirim(data)" />
          <small v-else class="muted">Nomor tidak valid</small>
        </template>
      </Column>
    </DataTable>
  </div>
  <p class="muted catatan">Setelah dikirim, {{ kata }} hilang dari daftar dan muncul lagi bila sudah lama sejak servis berikutnya.</p>
</template>

<style scoped>
.blok {
  display: block;
}
.catatan {
  margin: 12px 0 0;
  font-size: 0.85rem;
}
</style>
