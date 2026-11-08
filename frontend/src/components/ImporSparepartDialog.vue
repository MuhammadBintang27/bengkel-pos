<script setup>
import { computed, ref, watch } from 'vue'
import { useToast } from 'primevue/usetoast'
import { errMsg, http, post } from '@/api/http'
import { qty, rp } from '@/utils/format'

// Impor barang + stok awal dari Excel: pilih file → periksa (pratinjau, tidak menyimpan) → simpan. Semua baris harus valid.
const visible = defineModel('visible', { default: false })
const emit = defineEmits(['saved'])
const toast = useToast()

const file = ref(null)
const hasil = ref(null)
const error = ref('')
const memuat = ref(false)
const input = ref()

watch(visible, (v) => {
  if (v) {
    file.value = null
    hasil.value = null
    error.value = ''
  }
})

const bisaSimpan = computed(() => hasil.value && hasil.value.valid > 0 && hasil.value.galat === 0)

function pilih(e) {
  file.value = e.target.files[0] ?? null
  hasil.value = null
  error.value = ''
}

async function unduhTemplate() {
  try {
    const res = await http.get('/impor-sparepart/template', { responseType: 'blob' })
    const a = document.createElement('a')
    a.href = URL.createObjectURL(res.data)
    a.download = 'template-stok-awal-bengkel.xlsx'
    a.click()
    URL.revokeObjectURL(a.href)
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Gagal mengunduh template', detail: errMsg(e), life: 4000 })
  }
}

async function kirim(simpan) {
  if (!file.value) return
  memuat.value = true
  error.value = ''
  try {
    const body = new FormData()
    body.append('file', file.value)
    body.append('simpan', simpan ? '1' : '0')
    const res = await post('/impor-sparepart', body)
    hasil.value = res.data
    if (simpan) {
      toast.add({ severity: 'success', summary: 'Impor selesai', detail: res.message, life: 4000 })
      visible.value = false
      emit('saved')
    }
  } catch (e) {
    // 422 saat simpan: baris bermasalah tetap ditampilkan agar bisa diperbaiki.
    if (e.response?.data?.data) hasil.value = e.response.data.data
    error.value = e.response?.data?.errors?.file?.[0] || errMsg(e)
  } finally {
    memuat.value = false
  }
}
</script>

<template>
  <Dialog v-model:visible="visible" modal header="Impor Stok Awal dari Excel" :style="{ width: '60rem' }" :breakpoints="{ '1000px': '96vw' }" :closable="!memuat">
    <div class="isi">
      <ol class="langkah muted">
        <li>Unduh template lalu baca sheet <strong>Petunjuk Pengisian</strong>. Isi sheet <strong>Barang</strong>: satu baris satu barang, sudah termasuk stok hari ini. Baris kuning adalah contoh.</li>
        <li>Pilih file lalu klik <strong>Periksa</strong>. Belum ada yang tersimpan.</li>
        <li>Kalau semua baris valid, klik <strong>Simpan</strong>. Satu saja baris salah, tidak ada yang disimpan.</li>
      </ol>

      <div class="atas">
        <Button label="Unduh Template" icon="pi pi-download" severity="secondary" outlined @click="unduhTemplate" />
        <input ref="input" type="file" accept=".xlsx" class="berkas" aria-label="File Excel" @change="pilih" />
        <Button label="Periksa" icon="pi pi-search" :disabled="!file" :loading="memuat && !hasil" @click="kirim(false)" />
      </div>

      <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>

      <template v-if="hasil">
        <Message :severity="hasil.galat ? 'warn' : 'success'" :closable="false">
          {{ hasil.valid }} baris valid<template v-if="hasil.galat">, <strong>{{ hasil.galat }} bermasalah</strong>. Perbaiki di Excel lalu periksa lagi.</template><template v-else>. Siap disimpan.</template>
          <template v-if="hasil.dilewati"> {{ hasil.dilewati }} baris contoh dilewati.</template>
        </Message>
        <div class="tabel">
          <table>
            <thead>
              <tr><th>Baris</th><th>Nama</th><th>Kategori</th><th>Satuan</th><th>Satuan besar</th><th class="r">Stok</th><th class="r">Harga beli</th><th class="r">Harga jual</th><th>Status</th></tr>
            </thead>
            <tbody>
              <tr v-for="b in hasil.baris" :key="b.no" :class="{ salah: b.galat.length }">
                <td>{{ b.no }}</td>
                <td>{{ b.nama }}<small v-if="b.kode" class="muted"> · {{ b.kode }}</small></td>
                <td>{{ b.kategori }}</td>
                <td>{{ b.satuan }}</td>
                <td>{{ b.satuan_besar || '-' }}</td>
                <td class="r num">{{ b.stok === '' ? '-' : qty(Number(b.stok)) }}</td>
                <td class="r num">{{ b.harga_beli === '' ? '-' : rp(Number(b.harga_beli)) }}</td>
                <td class="r num">{{ b.harga_jual === '' ? '-' : rp(Number(b.harga_jual)) }}</td>
                <td>
                  <span v-if="!b.galat.length" class="ok"><i class="pi pi-check" /> Valid</span>
                  <ul v-else class="galat"><li v-for="g in b.galat" :key="g">{{ g }}</li></ul>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <div class="aksi">
        <Button label="Tutup" severity="secondary" outlined :disabled="memuat" @click="visible = false" />
        <Button :label="`Simpan ${hasil?.valid ?? 0} Barang`" icon="pi pi-check" :disabled="!bisaSimpan" :loading="memuat && !!hasil" @click="kirim(true)" />
      </div>
    </div>
  </Dialog>
</template>

<style scoped>
.isi {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.langkah {
  margin: 0;
  padding-left: 20px;
  display: grid;
  gap: 4px;
}
.atas {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}
.berkas {
  flex: 1;
  min-width: 14rem;
}
.tabel {
  max-height: 20rem;
  overflow: auto;
  border: 1px solid var(--p-content-border-color);
  border-radius: 10px;
}
table {
  width: 100%;
  border-collapse: collapse;
}
th,
td {
  padding: 7px 10px;
  text-align: left;
  vertical-align: top;
}
thead th {
  position: sticky;
  top: 0;
  background: var(--p-content-background);
  border-bottom: 1px solid var(--p-content-border-color);
}
.r {
  text-align: right;
  white-space: nowrap;
}
.salah {
  background: color-mix(in srgb, var(--p-red-500) 8%, transparent);
}
.ok {
  color: var(--p-green-600);
}
.galat {
  margin: 0;
  padding-left: 16px;
  color: var(--p-red-500);
}
.aksi {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
