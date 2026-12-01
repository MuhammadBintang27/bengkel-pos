<script setup>
// Stok satu barang di semua cabang (tanpa modal), dengan jalan pintas meminta transfer.
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { errMsg, get } from '@/api/http'
import { qty } from '@/utils/format'

const props = defineProps({ sparepart: Object })
const visible = defineModel('visible', { default: false })
const router = useRouter()
const rows = ref(null)
const error = ref('')

watch(visible, async (v) => {
  if (!v || !props.sparepart) return
  rows.value = null
  error.value = ''
  try {
    rows.value = (await get('/cabang/stok', { sparepart_id: props.sparepart.id })).data
  } catch (e) {
    error.value = errMsg(e)
  }
})
</script>

<template>
  <Dialog v-model:visible="visible" modal :header="`Stok per cabang: ${sparepart?.nama || ''}`" :style="{ width: '30rem' }" :breakpoints="{ '600px': '94vw' }">
    <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>
    <Skeleton v-else-if="!rows" height="120px" />
    <ul v-else class="daftar">
      <li v-for="r in rows" :key="r.cabang_id">
        <span>{{ r.nama }} <Tag v-if="r.saya" value="Cabang ini" severity="secondary" /></span>
        <strong class="num">{{ qty(r.stok) }} {{ sparepart?.satuan_dasar?.nama }}</strong>
        <Button v-if="!r.saya && r.stok > 0" label="Minta" size="small" outlined @click="router.push(`/transfer/baru?cabang=${r.cabang_id}`)" />
        <span v-else />
      </li>
    </ul>
  </Dialog>
</template>

<style scoped>
.daftar {
  list-style: none;
  margin: 0;
  padding: 0;
}
.daftar li {
  display: grid;
  grid-template-columns: 1fr auto 5rem;
  gap: 12px;
  align-items: center;
  padding: 8px 0;
}
</style>
