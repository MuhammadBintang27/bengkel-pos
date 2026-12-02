import { computed, ref, watch } from 'vue'
import { defineStore } from 'pinia'
import { get, post } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

/** Status shift kasir di cabang ini. Dipakai untuk memberi tahu kasir sebelum transaksi ditolak server. */
export const useShiftStore = defineStore('shift', () => {
  const auth = useAuthStore()
  const aktif = ref(null)
  const loaded = ref(false)

  // hanya owner dan kasir yang bertransaksi; akun pusat dan mekanik tidak terpengaruh
  const dipakai = computed(() => ['owner', 'kasir'].includes(auth.role))
  const bisa = computed(() => !dipakai.value || !loaded.value || !!aktif.value)
  const perluBuka = computed(() => dipakai.value && loaded.value && !aktif.value)

  async function muat() {
    if (!dipakai.value) return
    try {
      aktif.value = (await get('/shift')).data.aktif
      loaded.value = true
    } catch {
      /* status terakhir yang diketahui tetap dipakai; server tetap memeriksa saat transaksi */
    }
  }
  const buka = (modal) => post('/shift', { modal_awal: modal })

  // server menolak transaksi karena shift tertutup (mis. ditutup kasir lain): perbarui status
  window.addEventListener('shift:perlu-muat', muat)
  watch(() => auth.user?.id, () => {
    aktif.value = null
    loaded.value = false
  })

  return { aktif, loaded, dipakai, bisa, perluBuka, muat, buka }
})
