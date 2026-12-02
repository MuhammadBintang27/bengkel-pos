<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { errMsg, get } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import PelunasanDialog from '@/components/PelunasanDialog.vue'
import StatCard from '@/components/StatCard.vue'
import { useAuthStore } from '@/stores/auth'
import { rp, tgl } from '@/utils/format'
import { waLink } from '@/utils/wa'

const router = useRouter()
const auth = useAuthStore()
const d = ref(null)
const error = ref('')
const dipilih = ref(null)
const dlg = ref(false)

async function load() {
  error.value = ''
  try {
    d.value = await get('/piutang')
  } catch (e) {
    error.value = errMsg(e)
  }
}
onMounted(load)

const umur = (x) => Math.floor((Date.now() - new Date(x.lunas_at).getTime()) / 864e5)
const tagih = (x) =>
  waLink(
    x.pelanggan?.telepon,
    `Halo ${x.pelanggan?.nama}, kami dari ${auth.pengaturan.nama_bengkel || 'bengkel'}. Mengingatkan tagihan nota ${x.nomor} tanggal ${tgl(x.lunas_at)}` +
      `${x.kendaraan ? ` (${x.kendaraan.plat})` : ''}, sisa yang belum dibayar ${rp(x.sisa_bon)}. Terima kasih.`,
  )
function bayar(x) {
  dipilih.value = x
  dlg.value = true
}
</script>

<template>
  <PageHeader title="Piutang Pelanggan" subtitle="Bon yang belum dibayar, dari yang paling lama." />

  <Message v-if="error" severity="error" :closable="false">{{ error }} <a href="#" class="underline" @click.prevent="load">Coba lagi</a></Message>
  <Skeleton v-else-if="!d" height="200px" border-radius="12px" />

  <template v-else>
    <section class="stats">
      <StatCard icon="kas" label="Total belum dibayar" :value="rp(d.total)" :hint="`${d.data.length} nota`" tone="orange" />
    </section>

    <div class="panel">
      <DataTable :value="d.data" data-key="id" row-hover scrollable @row-click="router.push(`/transaksi/${$event.data.id}`)">
        <template #empty>Tidak ada bon yang belum dibayar.</template>
        <Column header="Pelanggan" style="min-width: 11rem">
          <template #body="{ data }"><strong>{{ data.pelanggan?.nama }}</strong><small class="muted blok">{{ data.pelanggan?.telepon || 'tanpa telepon' }}</small></template>
        </Column>
        <Column header="Nota" style="min-width: 11rem">
          <template #body="{ data }">{{ data.nomor }}<small class="muted blok">{{ tgl(data.lunas_at) }}<template v-if="data.kendaraan"> · {{ data.kendaraan.plat }}</template></small></template>
        </Column>
        <Column header="Umur"><template #body="{ data }"><Tag :value="`${umur(data)} hari`" :severity="umur(data) > 30 ? 'danger' : umur(data) > 7 ? 'warn' : 'secondary'" /></template></Column>
        <Column header="Total" body-class="kanan" header-class="kanan"><template #body="{ data }">{{ rp(data.total) }}</template></Column>
        <Column header="Sisa" body-class="kanan" header-class="kanan"><template #body="{ data }"><strong class="num">{{ rp(data.sisa_bon) }}</strong></template></Column>
        <Column style="min-width: 15rem">
          <template #body="{ data }">
            <div class="aksi" @click.stop>
              <Button v-if="auth.role !== 'pusat'" label="Terima bayar" icon="pi pi-wallet" size="small" @click="bayar(data)" />
              <Button v-if="tagih(data)" icon="pi pi-whatsapp" size="small" severity="success" outlined as="a" :href="tagih(data)" target="_blank" rel="noopener" aria-label="Tagih lewat WhatsApp" title="Tagih lewat WhatsApp" />
            </div>
          </template>
        </Column>
      </DataTable>
    </div>
  </template>

  <PelunasanDialog v-model:visible="dlg" :transaksi="dipilih" @lunas="load" />
</template>

<style scoped>
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}
.blok {
  display: block;
}
.aksi {
  display: flex;
  gap: 6px;
  justify-content: flex-end;
}
</style>
