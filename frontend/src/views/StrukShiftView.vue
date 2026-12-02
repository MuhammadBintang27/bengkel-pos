<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { errMsg, get } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { METODE, rp, selisih, tglJam, uang } from '@/utils/format'

// Struk penutupan shift. Ukuran kertas mengikuti Pengaturan, sama dengan nota.
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const s = ref(null)
const error = ref('')
const ukuran = auth.pengaturan.ukuran_nota || '58'
const p = computed(() => auth.pengaturan)

const PAGE = {
  58: '@page { size: 58mm auto; margin: 2mm }',
  80: '@page { size: 80mm auto; margin: 3mm }',
  A5: '@page { size: A5; margin: 12mm }',
}
let styleEl

onMounted(async () => {
  styleEl = document.createElement('style')
  styleEl.textContent = PAGE[ukuran] || PAGE[58]
  document.head.appendChild(styleEl)
  document.title = 'Struk Shift'
  try {
    s.value = (await get(`/shift/${route.params.id}`)).data
    // ?print=1 setelah tutup shift: langsung buka dialog cetak.
    if (route.query.print) setTimeout(() => window.print(), 400)
  } catch (e) {
    error.value = e.response?.status === 404 ? 'Shift tidak ditemukan.' : errMsg(e)
  }
})
onBeforeUnmount(() => styleEl?.remove())

const cetak = () => window.print()
</script>

<template>
  <div class="screen">
    <div class="bar no-print">
      <button type="button" class="cetak" :disabled="!s" @click="cetak"><i class="pi pi-print" /> Cetak</button>
      <button type="button" class="tutup" @click="router.push('/shift')">Kembali</button>
    </div>

    <p v-if="error" class="galat">{{ error }}</p>

    <article v-else-if="s" class="paper" :class="`u${ukuran}`">
      <header class="kop">
        <img v-if="p.logo" :src="p.logo" alt="" class="logo" />
        <strong class="nama">{{ p.nama_bengkel }}</strong>
        <span v-if="p.cabang">Cabang {{ p.cabang }}</span>
        <span v-if="p.alamat">{{ p.alamat }}</span>
      </header>
      <div class="cap">TUTUP SHIFT</div>

      <hr />
      <dl class="meta">
        <div><dt>Buka</dt><dd>{{ tglJam(s.dibuka_at) }}<br />{{ s.dibuka_oleh?.nama }}</dd></div>
        <div><dt>Tutup</dt><dd>{{ tglJam(s.ditutup_at) }}<br />{{ s.ditutup_oleh?.nama }}</dd></div>
      </dl>
      <hr />

      <section>
        <h4>Uang masuk</h4>
        <div v-for="m in s.rincian.masuk" :key="m.metode" class="rw">
          <span>{{ METODE[m.metode]?.label || m.metode }} ({{ m.jumlah }}x)</span><span class="num">{{ rp(m.total) }}</span>
        </div>
        <div class="rw"><strong>Total masuk</strong><strong class="num">{{ rp(s.rincian.total_masuk) }}</strong></div>
      </section>

      <section v-if="s.rincian.keluar.length">
        <h4>Keluar dari laci</h4>
        <div v-for="(k, i) in s.rincian.keluar" :key="i" class="rw"><span>{{ k.keterangan }}</span><span class="num">{{ uang(k.jumlah) }}</span></div>
        <div class="rw"><strong>Total keluar</strong><strong class="num">{{ uang(s.rincian.total_keluar) }}</strong></div>
      </section>

      <hr />
      <div class="rw"><span>Modal awal</span><span class="num">{{ rp(s.modal_awal) }}</span></div>
      <div class="rw"><span>Tunai masuk</span><span class="num">{{ rp(s.rincian.tunai_masuk) }}</span></div>
      <div class="rw"><span>Keluar dari laci</span><span class="num">{{ uang(-s.rincian.total_keluar) }}</span></div>
      <div class="rw"><span>Seharusnya</span><span class="num">{{ uang(s.seharusnya) }}</span></div>
      <div class="rw"><span>Uang fisik</span><span class="num">{{ rp(s.uang_fisik) }}</span></div>
      <div class="rw total"><span>Selisih</span><span class="num">{{ selisih(s.uang_fisik - s.seharusnya) }}</span></div>
      <p v-if="s.catatan">Catatan: {{ s.catatan }}</p>

      <hr />
      <div class="ttd"><span>Kasir</span><span>Penerima</span></div>
    </article>
  </div>
</template>

<style scoped src="@/assets/cetak.css"></style>
<style scoped>
.ttd {
  display: flex;
  justify-content: space-around;
  padding-bottom: 16mm;
}
</style>
