<script setup>
import { computed } from 'vue'
import { rp } from '@/utils/format'

// Donat dengan keterangan berisi angka, supaya terbaca tanpa mengandalkan warna.
const props = defineProps({ data: { type: Array, required: true }, warna: { type: Array, required: true }, latar: { type: String, required: true }, label: { type: String, required: true } })

const total = computed(() => props.data.reduce((a, x) => a + x.nilai, 0))
const persen = (n) => Math.round((n / total.value) * 100)
const chart = computed(() => ({
  labels: props.data.map((x) => x.nama),
  datasets: [{ data: props.data.map((x) => x.nilai), backgroundColor: props.data.map((x) => props.warna[x.warna]), borderColor: props.latar, borderWidth: 2 }],
}))
const opsi = { maintainAspectRatio: false, cutout: '65%', plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => ` ${rp(c.raw)}` } } } }
</script>

<template>
  <p v-if="!total" class="kosong muted">Belum ada transaksi lunas pada periode ini.</p>
  <div v-else class="donat">
    <Chart type="doughnut" :data="chart" :options="opsi" class="gambar" role="img" :aria-label="label" />
    <ul>
      <li v-for="x in data" :key="x.nama">
        <i :style="{ background: warna[x.warna] }" />
        <span>{{ x.nama }}<small class="muted">{{ persen(x.nilai) }}%</small></span>
        <strong class="num">{{ rp(x.nilai) }}</strong>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.donat {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 20px;
}
.gambar {
  width: 160px;
  height: 160px;
  margin: 0 auto;
}
ul {
  flex: 1;
  min-width: 14rem;
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}
li {
  display: flex;
  align-items: center;
  gap: 10px;
}
li i {
  width: 12px;
  height: 12px;
  flex: none;
  border-radius: 3px;
}
li span {
  flex: 1;
}
li small {
  display: block;
}
.kosong {
  margin: 0;
  padding: 16px 0;
  text-align: center;
}
</style>
