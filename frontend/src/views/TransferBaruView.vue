<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import { useRun } from '@/composables/useRun'
import { useAuthStore } from '@/stores/auth'
import { qty } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const run = useRun()

const arah = ref('minta')
const cabang = ref([])
const tujuan = ref(Number(route.query.cabang) || null)
const lawan = computed(() => cabang.value.find((c) => c.id === tujuan.value))
const bedaPemilik = computed(() => lawan.value && lawan.value.pemilik_id !== auth.cabang.aktif?.pemilik_id)
const items = ref([])
const catatan = ref('')
const cari = ref('')
const hasil = ref([])
const saving = ref(false)

onMounted(() =>
  run(async () => {
    cabang.value = (await get('/cabang')).data.filter((c) => c.aktif && c.id !== auth.cabang.aktif?.id)
    if (!tujuan.value && cabang.value.length === 1) tujuan.value = cabang.value[0].id
    // dibuka dari "Minta" di kasir atau transaksi: barangnya langsung masuk daftar
    if (tujuan.value && route.query.kode) {
      const cocok = (await get('/transfer/barang', { cabang_id: tujuan.value, q: route.query.kode })).data.find((x) => x.kode === route.query.kode)
      if (cocok) pilih({ value: cocok })
    }
  }),
)
watch(tujuan, () => (items.value = [])) // stok lawan yang tampil milik cabang sebelumnya

async function cariBarang(e) {
  if (!tujuan.value) return (hasil.value = [])
  await run(async () => (hasil.value = (await get('/transfer/barang', { cabang_id: tujuan.value, q: e.query })).data))
}
function pilih(e) {
  if (!items.value.some((x) => x.id === e.value.id)) items.value.push({ ...e.value, qty: 1, harga: null })
  cari.value = ''
}
const bisa = computed(() => tujuan.value && items.value.length && items.value.every((x) => x.qty > 0))

async function simpan() {
  saving.value = true
  await run(async () => {
    const res = await post('/transfer', {
      cabang_id: tujuan.value, arah: arah.value, catatan: catatan.value || null,
      items: items.value.map((x) => ({ sparepart_id: x.id, qty: x.qty, harga: x.harga })),
    })
    router.replace(`/transfer/${res.data.id}`)
  }, 'Transfer dibuat')
  saving.value = false
}
</script>

<template>
  <PageHeader title="Transfer Baru" back="/transfer" :subtitle="arah === 'minta' ? 'Cabang tujuan akan menyetujui atau menolak permintaan Anda.' : 'Stok baru berkurang setelah Anda menekan Kirim di halaman berikutnya.'" />

  <div class="panel p-4 form">
    <div v-if="auth.role === 'owner'" class="field">
      <label>Jenis</label>
      <SelectButton v-model="arah" :options="[{ l: 'Minta barang', v: 'minta' }, { l: 'Kirim barang', v: 'kirim' }]" option-label="l" option-value="v" :allow-empty="false" />
    </div>
    <div class="field">
      <label for="tuj">{{ arah === 'minta' ? 'Minta dari cabang' : 'Kirim ke cabang' }}</label>
      <Select v-model="tujuan" input-id="tuj" :options="cabang" option-label="nama" option-value="id" placeholder="Pilih cabang" fluid />
    </div>
    <Message v-if="bedaPemilik" severity="warn" :closable="false">Cabang ini milik pihak lain: transfer dicatat sebagai jual-beli. Penerima menyetujui harga sebelum barang dikirim.</Message>

    <div class="field">
      <label for="brg">Tambah barang</label>
      <AutoComplete v-model="cari" input-id="brg" :suggestions="hasil" option-label="nama" :disabled="!tujuan" placeholder="Ketik nama, kode, atau scan barcode" fluid @complete="cariBarang" @option-select="pilih">
        <template #option="{ option }">
          <div>{{ option.nama }}<br /><small class="muted">{{ option.kode }} · di sini {{ qty(option.stok) }} · {{ lawan?.nama }} {{ qty(option.stok_lawan) }} {{ option.satuan }}</small></div>
        </template>
      </AutoComplete>
    </div>

    <DataTable v-if="items.length" :value="items" data-key="id" scrollable>
      <Column header="Barang" style="min-width: 12rem"><template #body="{ data }">{{ data.nama }}</template></Column>
      <Column header="Stok di sini"><template #body="{ data }">{{ qty(data.stok) }}</template></Column>
      <Column :header="`Stok ${lawan?.nama || ''}`"><template #body="{ data }">{{ qty(data.stok_lawan) }}</template></Column>
      <Column header="Jumlah" style="min-width: 9rem">
        <template #body="{ data }"><InputNumber v-model="data.qty" :min="0" :max-fraction-digits="2" :suffix="` ${data.satuan}`" fluid :aria-label="`Jumlah ${data.nama}`" /></template>
      </Column>
      <Column v-if="bedaPemilik && arah === 'kirim'" header="Harga per satuan" style="min-width: 11rem">
        <template #body="{ data }"><InputNumber v-model="data.harga" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" placeholder="Sesuai modal" fluid :aria-label="`Harga ${data.nama}`" /></template>
      </Column>
      <Column style="width: 4rem">
        <template #body="{ index }"><Button icon="pi pi-trash" text rounded severity="danger" aria-label="Hapus barang" @click="items.splice(index, 1)" /></template>
      </Column>
    </DataTable>

    <div class="field">
      <label for="cat">Catatan</label>
      <InputText id="cat" v-model="catatan" maxlength="255" fluid />
    </div>
    <div><Button :label="arah === 'minta' ? 'Kirim Permintaan' : 'Buat Pengiriman'" icon="pi pi-check" :disabled="!bisa" :loading="saving" @click="simpan" /></div>
  </div>
</template>

<style scoped>
.form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
</style>
