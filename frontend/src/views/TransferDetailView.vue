<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useConfirm } from 'primevue/useconfirm'
import { get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import { useRun } from '@/composables/useRun'
import { qty, rp, STATUS_TRANSFER, tglJam } from '@/utils/format'

const route = useRoute()
const run = useRun()
const confirm = useConfirm()

const t = ref(null)
const isian = ref([]) // jumlah dan harga yang sedang diketik
const selisih = ref(null)
const proses = ref(false)
const boleh = (a) => t.value?.aksi.includes(a)

function pakai(data) {
  t.value = data
  selisih.value = null
  isian.value = data.items.map((i) => ({
    id: i.id,
    qty: boleh('terima') ? i.qty_dikirim : i.qty_diminta,
    harga: i.harga ?? i.hpp ?? null,
  }))
}
const muat = () => run(async () => pakai((await get(`/transfer/${route.params.id}`)).data))
onMounted(muat)

const kurang = computed(() => boleh('terima') && t.value.items.some((i, n) => (isian.value[n]?.qty ?? 0) < i.qty_dikirim))

async function lakukan(aksi, isi = {}) {
  proses.value = true
  const ok = await run(async () => pakai((await post(`/transfer/${t.value.id}/${aksi}`, isi)).data), 'Transfer diperbarui')
  if (!ok) await muat()
  proses.value = false
}
const tanya = (pesan, aksi, isi) =>
  confirm.require({
    header: 'Lanjutkan?', message: pesan, icon: 'pi pi-exclamation-triangle',
    acceptProps: { label: 'Ya' }, rejectProps: { label: 'Kembali', severity: 'secondary', outlined: true },
    accept: () => lakukan(aksi, isi),
  })

// tolak / batal butuh alasan
const alasanAksi = ref(null)
const alasan = ref('')
const bukaAlasan = (a) => {
  alasan.value = ''
  alasanAksi.value = a
}
async function kirimAlasan() {
  const a = alasanAksi.value
  alasanAksi.value = null
  await lakukan(a, { alasan: alasan.value })
}
</script>

<template>
  <PageHeader :title="t?.nomor || 'Transfer'" back="/transfer" :subtitle="t ? `${t.dari.nama} ke ${t.ke.nama} · dibuat ${tglJam(t.created_at)}` : ''" />

  <Skeleton v-if="!t" height="240px" />
  <div v-else class="panel p-4 isi">
    <div class="tanda">
      <Tag :value="STATUS_TRANSFER[t.status].label" :severity="STATUS_TRANSFER[t.status].severity" />
      <Tag v-if="t.beda_pemilik" value="Beda pemilik (jual-beli)" severity="contrast" />
      <Tag v-if="t.status_bayar" :value="t.status_bayar === 'lunas' ? `Lunas ${rp(t.total)}` : `Belum dibayar ${rp(t.total)}`" :severity="t.status_bayar === 'lunas' ? 'success' : 'danger'" />
      <span class="muted">Anda cabang {{ t.peran }}.</span>
    </div>
    <p v-if="t.catatan">Catatan: {{ t.catatan }}</p>
    <Message v-if="t.alasan" severity="secondary" :closable="false">Alasan: {{ t.alasan }}</Message>
    <Message v-if="t.selisih" severity="warn" :closable="false">Ada selisih: sisa barang {{ t.selisih === 'kembali' ? 'dikembalikan ke pengirim' : 'dicatat hilang' }}.</Message>

    <DataTable :value="t.items" data-key="id" scrollable>
      <Column header="Barang" style="min-width: 12rem"><template #body="{ data }">{{ data.nama }}<br /><small class="muted">{{ data.kode }} · {{ data.satuan }}</small></template></Column>
      <Column header="Diminta"><template #body="{ data }">{{ qty(data.qty_diminta) }}</template></Column>
      <Column header="Dikirim" style="min-width: 8rem">
        <template #body="{ data, index }">
          <InputNumber v-if="boleh('setujui')" v-model="isian[index].qty" :min="0" :max-fraction-digits="2" fluid :aria-label="`Jumlah dikirim ${data.nama}`" />
          <span v-else>{{ data.qty_dikirim == null ? '-' : qty(data.qty_dikirim) }}</span>
        </template>
      </Column>
      <Column header="Diterima" style="min-width: 8rem">
        <template #body="{ data, index }">
          <InputNumber v-if="boleh('terima')" v-model="isian[index].qty" :min="0" :max="data.qty_dikirim" :max-fraction-digits="2" fluid :aria-label="`Jumlah diterima ${data.nama}`" />
          <span v-else>{{ data.qty_diterima == null ? '-' : qty(data.qty_diterima) }}</span>
        </template>
      </Column>
      <Column v-if="t.items[0]?.hpp !== undefined" header="Modal"><template #body="{ data }">{{ rp(data.hpp) }}</template></Column>
      <Column v-if="t.beda_pemilik" header="Harga transfer" style="min-width: 11rem">
        <template #body="{ data, index }">
          <InputNumber v-if="boleh('setujui')" v-model="isian[index].harga" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" fluid :aria-label="`Harga ${data.nama}`" />
          <span v-else>{{ data.harga == null ? '-' : rp(data.harga) }}</span>
        </template>
      </Column>
    </DataTable>

    <div v-if="kurang" class="field">
      <label>Jumlah yang diterima kurang. Sisanya:</label>
      <SelectButton v-model="selisih" :options="[{ l: 'Kembali ke pengirim', v: 'kembali' }, { l: 'Hilang', v: 'hilang' }]" option-label="l" option-value="v" />
    </div>

    <div v-if="t.aksi.length" class="aksi">
      <Button v-if="boleh('setujui')" :label="t.beda_pemilik ? 'Setujui dan ajukan harga' : 'Setujui'" icon="pi pi-check" :loading="proses" @click="lakukan('setujui', { items: isian })" />
      <Button v-if="boleh('setuju-harga')" label="Setuju dengan harga" icon="pi pi-check" :loading="proses" @click="tanya('Barang akan dikirim dengan harga ini dan menjadi tagihan setelah diterima.', 'setuju-harga')" />
      <Button v-if="boleh('kirim')" label="Kirim barang" icon="pi pi-send" :loading="proses" @click="tanya('Stok cabang ini langsung berkurang.', 'kirim')" />
      <Button v-if="boleh('terima')" label="Terima barang" icon="pi pi-inbox" :loading="proses" :disabled="kurang && !selisih" @click="tanya('Stok bertambah sesuai jumlah diterima. Tidak bisa diubah setelah ini.', 'terima', { items: isian.map(({ id, qty: jumlah }) => ({ id, qty: jumlah ?? 0 })), selisih: kurang ? selisih : null })" />
      <template v-if="boleh('bayar')">
        <Button label="Sudah dibayar tunai" icon="pi pi-money-bill" :loading="proses" @click="tanya(`Catat pembayaran tunai ${rp(t.total)}.`, 'bayar', { metode_bayar: 'tunai' })" />
        <Button label="Sudah dibayar transfer" icon="pi pi-building-columns" outlined :loading="proses" @click="tanya(`Catat pembayaran transfer ${rp(t.total)}.`, 'bayar', { metode_bayar: 'transfer' })" />
      </template>
      <Button v-if="boleh('tolak')" label="Tolak" severity="danger" outlined :disabled="proses" @click="bukaAlasan('tolak')" />
      <Button v-if="boleh('batal')" label="Batalkan" severity="danger" text :disabled="proses" @click="bukaAlasan('batal')" />
    </div>
  </div>

  <Dialog :visible="!!alasanAksi" modal :header="alasanAksi === 'tolak' ? 'Tolak transfer' : 'Batalkan transfer'" :style="{ width: '28rem' }" :breakpoints="{ '600px': '94vw' }" @update:visible="alasanAksi = null">
    <form class="isi" @submit.prevent="kirimAlasan">
      <div class="field">
        <label for="alasan-tf">Alasan</label>
        <Textarea id="alasan-tf" v-model="alasan" rows="3" fluid autofocus />
      </div>
      <div class="aksi">
        <Button type="submit" label="Simpan" severity="danger" :disabled="alasan.trim().length < 3" />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.isi {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.tanda,
.aksi {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}
</style>
