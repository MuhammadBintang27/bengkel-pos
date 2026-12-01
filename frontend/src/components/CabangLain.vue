<script setup>
// Barang yang habis (atau belum dijual) di cabang ini tetapi ada stoknya di cabang lain, dengan jalan pintas memintanya.
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { qty } from '@/utils/format'

const props = defineProps({ sparepart: { type: Object, required: true } })
const router = useRouter()
const auth = useAuthStore()
const minta = (c) => router.push({ path: '/transfer/baru', query: { cabang: c.cabang_id, kode: props.sparepart.kode } })
</script>

<template>
  <ul v-if="sparepart.cabang_lain?.length" class="lain">
    <li v-for="c in sparepart.cabang_lain" :key="c.cabang_id">
      <span><i class="pi pi-sitemap" /> {{ c.nama }} punya <strong>{{ qty(c.stok) }}</strong> {{ sparepart.satuan_dasar }}</span>
      <Button v-if="auth.role !== 'pusat'" label="Minta" size="small" text :aria-label="`Minta ${sparepart.nama} dari ${c.nama}`" @click.stop="minta(c)" />
    </li>
  </ul>
</template>

<style scoped>
.lain {
  list-style: none;
  margin: 0;
  padding: 0;
  font-size: 0.82rem;
}
.lain li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 4px;
}
</style>
