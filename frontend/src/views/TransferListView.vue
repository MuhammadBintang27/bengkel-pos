<script setup>
import { onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import PageHeader from '@/components/PageHeader.vue'
import TableSkeleton from '@/components/TableSkeleton.vue'
import { usePagedList } from '@/composables/usePagedList'
import { useAuthStore } from '@/stores/auth'
import { rp, STATUS_TRANSFER, tglJam } from '@/utils/format'

const router = useRouter()
const auth = useAuthStore()
const list = usePagedList('/transfer', { status: 'terbuka' })
const status = ref('terbuka')
watch(status, (v) => {
  list.state.status = v === 'semua' ? '' : v
  list.reset()
})
onMounted(list.load)
</script>

<template>
  <PageHeader title="Transfer Stok" subtitle="Minta, kirim, dan terima barang antar cabang.">
    <Button v-if="auth.role !== 'pusat'" label="Transfer Baru" icon="pi pi-plus" @click="router.push('/transfer/baru')" />
  </PageHeader>

  <div class="panel">
    <div class="p-3">
      <SelectButton v-model="status" :options="[{ l: 'Perlu diproses', v: 'terbuka' }, { l: 'Selesai', v: 'diterima' }, { l: 'Semua', v: 'semua' }]" option-label="l" option-value="v" :allow-empty="false" aria-label="Saring status" />
    </div>
    <Message v-if="list.error.value" severity="error" :closable="false" class="m-3">{{ list.error.value }} <a href="#" class="underline" @click.prevent="list.load">Coba lagi</a></Message>
    <TableSkeleton v-if="list.loading.value && !list.rows.value.length" :cols="5" />
    <DataTable
      v-else
      :value="list.rows.value" lazy paginator :rows="list.state.per_page" :total-records="list.total.value" :loading="list.loading.value"
      data-key="id" row-hover scrollable @page="list.onPage" @row-click="router.push(`/transfer/${$event.data.id}`)"
    >
      <Column header="Nomor" style="min-width: 11rem">
        <template #body="{ data }"><strong>{{ data.nomor }}</strong><br /><small class="muted">{{ tglJam(data.created_at) }}</small></template>
      </Column>
      <Column header="Arah" style="min-width: 14rem">
        <template #body="{ data }">
          <Tag :value="data.peran === 'pengirim' ? 'Keluar' : 'Masuk'" :severity="data.peran === 'pengirim' ? 'warn' : 'info'" />
          {{ data.dari.nama }} <i class="pi pi-arrow-right muted" /> {{ data.ke.nama }}
        </template>
      </Column>
      <Column header="Barang" style="min-width: 12rem">
        <template #body="{ data }">{{ data.items[0]?.nama }}<small v-if="data.items.length > 1" class="muted"> +{{ data.items.length - 1 }} lainnya</small></template>
      </Column>
      <Column header="Status" style="min-width: 12rem">
        <template #body="{ data }">
          <Tag :value="STATUS_TRANSFER[data.status].label" :severity="STATUS_TRANSFER[data.status].severity" />
          <Tag v-if="data.status_bayar === 'belum'" :value="`Belum dibayar ${rp(data.total)}`" severity="danger" class="ml-1" />
          <Tag v-if="data.aksi.length" value="Giliran Anda" severity="contrast" class="ml-1" />
        </template>
      </Column>
      <template #empty><span v-if="!list.loading.value" class="muted pad">Tidak ada transfer.</span></template>
    </DataTable>
  </div>
</template>

<style scoped>
.pad {
  display: block;
  padding: 24px 16px;
  text-align: center;
}
:deep(tbody tr) {
  cursor: pointer;
}
</style>
