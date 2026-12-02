<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { errMsg, get } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { METODE, qty, rp, tgl, tglJam } from '@/utils/format'
import { Kata } from '@/composables/useIstilah'

// Halaman cetak: tanpa menu aplikasi. Ukuran kertas dari Pengaturan (58 mm, 80 mm, atau A5).
const route = useRoute()
const auth = useAuthStore()
const t = ref(null)
const error = ref('')
const ukuran = ref(auth.pengaturan.ukuran_nota || '58')

const PAGE = {
  58: '@page { size: 58mm auto; margin: 2mm }',
  80: '@page { size: 80mm auto; margin: 3mm }',
  A5: '@page { size: A5; margin: 12mm }',
}
let styleEl

const p = computed(() => auth.pengaturan)
const lunas = computed(() => t.value?.status === 'lunas')
const pemilik = computed(() => t.value?.pelanggan || t.value?.kendaraan?.pelanggan)
const waktu = computed(() => tglJam(t.value?.lunas_at || t.value?.created_at))

onMounted(async () => {
  styleEl = document.createElement('style')
  styleEl.textContent = PAGE[ukuran.value] || PAGE[58]
  document.head.appendChild(styleEl)
  document.title = 'Nota'
  try {
    t.value = (await get(`/transaksi/${route.params.id}`)).data
    document.title = `Nota ${t.value.nomor}`
    // ?print=1 dari tombol Cetak Nota: langsung buka dialog cetak.
    if (route.query.print) setTimeout(() => window.print(), 400)
  } catch (e) {
    error.value = e.response?.status === 404 ? 'Transaksi tidak ditemukan.' : errMsg(e)
  }
})
onBeforeUnmount(() => styleEl?.remove())

const cetakNota = () => window.print()
const tutup = () => window.close()

function gantiUkuran(u) {
  ukuran.value = u
  styleEl.textContent = PAGE[u]
}
</script>

<template>
  <div class="screen">
    <div class="bar no-print">
      <div class="ukuran" role="group" aria-label="Ukuran kertas">
        <button v-for="u in ['58', '80', 'A5']" :key="u" type="button" :class="{ on: ukuran === u }" @click="gantiUkuran(u)">{{ u === 'A5' ? 'A5' : `${u} mm` }}</button>
      </div>
      <button type="button" class="cetak" :disabled="!t" @click="cetakNota"><i class="pi pi-print" /> Cetak</button>
      <button type="button" class="tutup" @click="tutup">Tutup</button>
    </div>

    <p v-if="error" class="galat">{{ error }}</p>

    <article v-else-if="t" class="paper" :class="`u${ukuran}`">
      <header class="kop">
        <img v-if="p.logo" :src="p.logo" alt="" class="logo" />
        <strong class="nama">{{ p.nama_bengkel }}</strong>
        <span v-if="p.cabang">Cabang {{ p.cabang }}</span>
        <span v-if="p.alamat">{{ p.alamat }}</span>
        <span v-if="p.telepon">Telp {{ p.telepon }}</span>
      </header>

      <div v-if="t.status === 'batal'" class="cap batal">DIBATALKAN</div>
      <div v-else-if="!lunas" class="cap">BELUM LUNAS</div>

      <hr />
      <dl class="meta">
        <div><dt>No</dt><dd>{{ t.nomor }}</dd></div>
        <div><dt>Tanggal</dt><dd>{{ waktu }}</dd></div>
        <div><dt>Kasir</dt><dd>{{ t.user?.nama }}</dd></div>
        <template v-if="t.kendaraan">
          <div><dt>{{ Kata }}</dt><dd>{{ [t.kendaraan.plat, [t.kendaraan.merk, t.kendaraan.tipe].filter(Boolean).join(' ')].filter(Boolean).join(' · ') }}</dd></div>
          <div v-if="t.km != null"><dt>KM</dt><dd>{{ qty(t.km) }}</dd></div>
        </template>
        <div v-if="pemilik"><dt>Pelanggan</dt><dd>{{ pemilik.nama }}</dd></div>
      </dl>
      <hr />

      <section v-if="t.jasas.length">
        <h4>Jasa</h4>
        <div v-for="j in t.jasas" :key="j.id" class="item">
          <div class="rw"><span class="nm">{{ j.nama }}</span><span class="num">{{ rp(j.harga) }}</span></div>
          <div v-if="j.diskon" class="rw dis"><span>Diskon</span><span class="num">-{{ rp(j.diskon) }}</span></div>
        </div>
      </section>

      <section v-if="t.spareparts.length">
        <h4>Sparepart</h4>
        <div v-for="s in t.spareparts" :key="s.id" class="item">
          <div class="nm">{{ s.nama }}</div>
          <div class="rw"><span>{{ qty(s.qty) }} {{ s.satuan }} x {{ rp(s.harga) }}</span><span class="num">{{ rp(Math.round(s.qty * s.harga)) }}</span></div>
          <div v-if="s.diskon" class="rw dis"><span>Diskon</span><span class="num">-{{ rp(s.diskon) }}</span></div>
        </div>
      </section>

      <hr />
      <div class="rw total"><span>TOTAL</span><span class="num">{{ rp(t.total) }}</span></div>
      <template v-if="lunas">
        <div class="rw"><span>Bayar ({{ METODE[t.metode_bayar].label }})</span><span class="num">{{ rp(t.dibayar) }}</span></div>
        <div v-if="t.metode_bayar === 'tunai' && !t.bon" class="rw"><span>Kembali</span><span class="num">{{ rp(t.kembalian) }}</span></div>
        <template v-if="t.bon">
          <div v-for="p in t.pelunasans" :key="p.id" class="rw"><span>Bayar {{ tgl(p.created_at) }}</span><span class="num">{{ rp(p.jumlah) }}</span></div>
          <div class="rw total"><span>{{ t.sisa_bon ? 'SISA BON' : 'BON LUNAS' }}</span><span class="num">{{ t.sisa_bon ? rp(t.sisa_bon) : '' }}</span></div>
        </template>
      </template>

      <hr />
      <footer class="kaki">{{ p.footer_nota }}</footer>
    </article>
  </div>
</template>

<style scoped src="@/assets/cetak.css"></style>
