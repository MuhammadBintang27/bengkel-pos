<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'primevue/usetoast'
import { errMsg, fieldErrors, get, post } from '@/api/http'
import PageHeader from '@/components/PageHeader.vue'
import PriveDialog from '@/components/PriveDialog.vue'
import SaldoAwalDialog from '@/components/SaldoAwalDialog.vue'
import { rp, tgl, ymd } from '@/utils/format'

const dlgAwal = ref(false)
const dlgPrive = ref(false)

// Buku besar (owner): jurnal, neraca saldo, laba rugi, neraca. Jurnal otomatis dari transaksi; jurnal manual untuk saldo awal/penyesuaian.
const toast = useToast()
const TAB = [
  { v: 'jurnal', l: 'Jurnal' },
  { v: 'saldo', l: 'Neraca Saldo' },
  { v: 'labarugi', l: 'Laba Rugi' },
  { v: 'neraca', l: 'Neraca' },
]
const tab = ref('jurnal')
const awalBulan = () => new Date(new Date().getFullYear(), new Date().getMonth(), 1)
const rentang = ref([awalBulan(), new Date()])
const error = ref('')
const memuat = ref(false)

const jurnal = ref([])
const halaman = ref({ page: 1, last: 1 })
const saldo = ref(null)
const lr = ref(null)
const neraca = ref(null)

const param = () => ({ dari: ymd(rentang.value[0]), sampai: ymd(rentang.value[1]) })

async function muat(tambah = false) {
  if (!rentang.value?.[0] || !rentang.value?.[1]) return
  memuat.value = true
  error.value = ''
  try {
    if (tab.value === 'jurnal') {
      const page = tambah ? halaman.value.page + 1 : 1
      const r = await get('/akuntansi/jurnal', { ...param(), page })
      jurnal.value = tambah ? [...jurnal.value, ...r.data] : r.data
      halaman.value = { page: r.current_page, last: r.last_page }
    } else if (tab.value === 'saldo') saldo.value = (await get('/akuntansi/neraca-saldo', { sampai: param().sampai })).data
    else if (tab.value === 'labarugi') lr.value = (await get('/akuntansi/laba-rugi', param())).data
    else neraca.value = (await get('/akuntansi/neraca', { sampai: param().sampai })).data
  } catch (e) {
    error.value = errMsg(e)
  } finally {
    memuat.value = false
  }
}
onMounted(muat)
watch([tab, rentang], () => muat())

const seimbang = computed(() => saldo.value && saldo.value.total_debit === saldo.value.total_kredit)
const neracaSeimbang = computed(() => neraca.value && neraca.value.total_aset === neraca.value.total_kewajiban + neraca.value.total_ekuitas)

// ---------------------------------------------------------------- jurnal manual
const dlg = ref(false)
const akun = ref([])
const f = reactive({ tanggal: new Date(), keterangan: '', baris: [] })
const errors = ref({})
const saving = ref(false)
const kosong = () => ({ kode: null, debit: null, kredit: null })
const totD = computed(() => f.baris.reduce((s, b) => s + (b.debit || 0), 0))
const totK = computed(() => f.baris.reduce((s, b) => s + (b.kredit || 0), 0))
const bisaSimpan = computed(() => totD.value > 0 && totD.value === totK.value && f.keterangan.trim().length >= 3 && f.baris.every((b) => b.kode))

async function bukaManual() {
  Object.assign(f, { tanggal: new Date(), keterangan: '', baris: [kosong(), kosong()] })
  errors.value = {}
  dlg.value = true
  if (!akun.value.length) akun.value = (await get('/akuntansi/akun')).data.map((a) => ({ ...a, label: `${a.kode} · ${a.nama}` }))
}

async function simpan() {
  saving.value = true
  errors.value = {}
  try {
    await post('/akuntansi/jurnal', { tanggal: ymd(f.tanggal), keterangan: f.keterangan, baris: f.baris.map((b) => ({ kode: b.kode, debit: b.debit || 0, kredit: b.kredit || 0 })) })
    toast.add({ severity: 'success', summary: 'Jurnal tercatat', life: 3000 })
    dlg.value = false
    tab.value = 'jurnal'
    muat()
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) toast.add({ severity: 'error', summary: 'Gagal menyimpan', detail: errMsg(e), life: 5000 })
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <PageHeader title="Buku Besar" subtitle="Jurnal otomatis dari transaksi, neraca saldo, laba rugi, dan neraca.">
    <div class="aksi-atas">
      <Button label="Saldo Awal" icon="pi pi-flag" severity="secondary" outlined @click="dlgAwal = true" />
      <Button label="Prive" icon="pi pi-wallet" severity="secondary" outlined @click="dlgPrive = true" />
      <Button label="Jurnal Manual" icon="pi pi-plus" @click="bukaManual" />
    </div>
  </PageHeader>

  <SaldoAwalDialog v-model:visible="dlgAwal" @saved="muat()" />
  <PriveDialog v-model:visible="dlgPrive" @saved="muat()" />

  <div class="panel filter">
    <SelectButton v-model="tab" :options="TAB" option-label="l" option-value="v" :allow-empty="false" aria-label="Laporan" />
    <DatePicker v-model="rentang" selection-mode="range" date-format="dd/mm/yy" show-icon :manual-input="false" :max-date="new Date()" class="tgl" aria-label="Rentang tanggal" />
    <small v-if="tab === 'saldo' || tab === 'neraca'" class="muted">Dihitung sampai tanggal akhir rentang.</small>
  </div>

  <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>

  <div :class="{ pudar: memuat }">
    <!-- jurnal -->
    <template v-if="tab === 'jurnal'">
      <p v-if="!jurnal.length && !memuat" class="panel kosong muted">Belum ada jurnal pada periode ini.</p>
      <section v-for="j in jurnal" :key="j.id" class="panel jr">
        <header>
          <strong>{{ j.keterangan }}</strong>
          <span class="muted">{{ tgl(j.tanggal) }}<template v-if="j.user"> · {{ j.user.nama }}</template></span>
          <Tag v-if="j.balik_dari" value="Pembalik" severity="warn" />
        </header>
        <table class="tbl">
          <tbody>
            <tr v-for="b in j.baris" :key="b.id">
              <td :class="{ inden: b.kredit > 0 }">{{ b.akun.kode }} · {{ b.akun.nama }}</td>
              <td class="r num">{{ b.debit ? rp(b.debit) : '' }}</td>
              <td class="r num">{{ b.kredit ? rp(b.kredit) : '' }}</td>
            </tr>
          </tbody>
        </table>
      </section>
      <div v-if="halaman.page < halaman.last" class="lagi"><Button label="Muat lebih banyak" severity="secondary" outlined :loading="memuat" @click="muat(true)" /></div>
    </template>

    <!-- neraca saldo -->
    <section v-else-if="tab === 'saldo' && saldo" class="panel kotak">
      <table class="tbl">
        <thead><tr><th>Akun</th><th class="r">Debit</th><th class="r">Kredit</th></tr></thead>
        <tbody>
          <tr v-for="a in saldo.akun" :key="a.id">
            <td>{{ a.kode }} · {{ a.nama }}</td>
            <td class="r num">{{ a.debit_saldo ? rp(a.debit_saldo) : '' }}</td>
            <td class="r num">{{ a.kredit_saldo ? rp(a.kredit_saldo) : '' }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr><th>Total</th><th class="r num">{{ rp(saldo.total_debit) }}</th><th class="r num">{{ rp(saldo.total_kredit) }}</th></tr>
        </tfoot>
      </table>
      <Message :severity="seimbang ? 'success' : 'error'" :closable="false" class="cek">{{ seimbang ? 'Seimbang: total debit sama dengan total kredit.' : 'TIDAK seimbang. Ada jurnal yang salah, hubungi pengembang.' }}</Message>
    </section>

    <!-- laba rugi -->
    <section v-else-if="tab === 'labarugi' && lr" class="panel kotak">
      <table class="tbl">
        <tbody>
          <tr class="grup"><td colspan="2">Pendapatan</td></tr>
          <tr v-for="a in lr.pendapatan" :key="a.id"><td class="inden">{{ a.nama }}</td><td class="r num">{{ rp(a.nilai) }}</td></tr>
          <tr class="sub"><td>Total pendapatan</td><td class="r num">{{ rp(lr.total_pendapatan) }}</td></tr>
          <tr class="grup"><td colspan="2">Beban</td></tr>
          <tr v-for="a in lr.beban" :key="a.id"><td class="inden">{{ a.nama }}</td><td class="r num">{{ rp(a.nilai) }}</td></tr>
          <tr class="sub"><td>Total beban</td><td class="r num">{{ rp(lr.total_beban) }}</td></tr>
        </tbody>
        <tfoot>
          <tr><th>Laba kotor (pendapatan − HPP)</th><th class="r num">{{ rp(lr.laba_kotor) }}</th></tr>
          <tr><th>Laba bersih</th><th class="r num" :class="lr.laba_bersih < 0 ? 'rugi' : 'untung'">{{ rp(lr.laba_bersih) }}</th></tr>
        </tfoot>
      </table>
    </section>

    <!-- neraca -->
    <section v-else-if="tab === 'neraca' && neraca" class="panel kotak">
      <table class="tbl">
        <tbody>
          <tr class="grup"><td colspan="2">Aset</td></tr>
          <tr v-for="a in neraca.aset" :key="a.id"><td class="inden">{{ a.nama }}</td><td class="r num">{{ rp(a.nilai) }}</td></tr>
          <tr class="sub"><td>Total aset</td><td class="r num">{{ rp(neraca.total_aset) }}</td></tr>
          <tr class="grup"><td colspan="2">Kewajiban</td></tr>
          <tr v-for="a in neraca.kewajiban" :key="a.id"><td class="inden">{{ a.nama }}</td><td class="r num">{{ rp(a.nilai) }}</td></tr>
          <tr class="sub"><td>Total kewajiban</td><td class="r num">{{ rp(neraca.total_kewajiban) }}</td></tr>
          <tr class="grup"><td colspan="2">Ekuitas</td></tr>
          <tr v-for="a in neraca.ekuitas" :key="a.id"><td class="inden">{{ a.nama }}</td><td class="r num">{{ rp(a.nilai) }}</td></tr>
          <tr><td class="inden">Laba berjalan</td><td class="r num">{{ rp(neraca.laba_berjalan) }}</td></tr>
          <tr class="sub"><td>Total ekuitas</td><td class="r num">{{ rp(neraca.total_ekuitas) }}</td></tr>
        </tbody>
        <tfoot>
          <tr><th>Kewajiban + ekuitas</th><th class="r num">{{ rp(neraca.total_kewajiban + neraca.total_ekuitas) }}</th></tr>
        </tfoot>
      </table>
      <Message :severity="neracaSeimbang ? 'success' : 'error'" :closable="false" class="cek">{{ neracaSeimbang ? 'Seimbang: aset sama dengan kewajiban ditambah ekuitas.' : 'TIDAK seimbang.' }}</Message>
      <Message v-if="neraca.cek_persediaan.selisih !== 0" severity="warn" :closable="false" class="cek">
        Persediaan di buku besar {{ rp(neraca.cek_persediaan.buku_besar) }}, sedangkan stok × HPP di master {{ rp(neraca.cek_persediaan.stok_x_hpp) }} (selisih {{ rp(neraca.cek_persediaan.selisih) }}).
        Biasanya karena pembulatan atau data sebelum buku besar dipasang; bereskan dengan jurnal manual bila perlu.
      </Message>
    </section>
  </div>

  <Dialog v-model:visible="dlg" modal header="Jurnal Manual" :style="{ width: '40rem' }" :breakpoints="{ '700px': '96vw' }" :closable="!saving">
    <form class="form" @submit.prevent="simpan">
      <div class="dua">
        <div class="field"><label for="jm-tgl">Tanggal</label><DatePicker v-model="f.tanggal" input-id="jm-tgl" date-format="dd/mm/yy" :max-date="new Date()" fluid /></div>
        <div class="field"><label for="jm-ket">Keterangan</label><InputText id="jm-ket" v-model="f.keterangan" maxlength="200" fluid placeholder="Mis. Saldo awal kas" :invalid="!!errors.keterangan" /></div>
      </div>
      <div v-for="(b, i) in f.baris" :key="i" class="brs">
        <Select v-model="b.kode" :options="akun" option-label="label" option-value="kode" placeholder="Pilih akun" fluid size="small" filter aria-label="Akun" />
        <InputNumber v-model="b.debit" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" placeholder="Debit" fluid size="small" :disabled="!!b.kredit" aria-label="Debit" />
        <InputNumber v-model="b.kredit" mode="currency" currency="IDR" locale="id-ID" :max-fraction-digits="0" :min="0" placeholder="Kredit" fluid size="small" :disabled="!!b.debit" aria-label="Kredit" />
        <Button icon="pi pi-trash" text rounded severity="danger" size="small" aria-label="Hapus baris" :disabled="f.baris.length <= 2" @click="f.baris.splice(i, 1)" />
      </div>
      <Button type="button" label="Tambah baris" icon="pi pi-plus" size="small" text @click="f.baris.push(kosong())" />
      <small v-if="errors.baris" class="err">{{ errors.baris }}</small>
      <div class="tot">
        <span>Debit <strong class="num">{{ rp(totD) }}</strong></span>
        <span>Kredit <strong class="num">{{ rp(totK) }}</strong></span>
        <Tag :value="totD === totK && totD > 0 ? 'Seimbang' : 'Belum seimbang'" :severity="totD === totK && totD > 0 ? 'success' : 'warn'" />
      </div>
      <div class="aksi">
        <Button type="button" label="Batal" severity="secondary" outlined :disabled="saving" @click="dlg = false" />
        <Button type="submit" label="Simpan Jurnal" icon="pi pi-check" :loading="saving" :disabled="!bisaSimpan" />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.aksi-atas {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.filter {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  margin-bottom: 16px;
}
.tgl {
  min-width: 16rem;
}
.mb {
  margin-bottom: 16px;
}
.pudar {
  opacity: 0.55;
  transition: opacity 0.15s;
}
.kosong {
  padding: 24px;
  text-align: center;
}
.kotak {
  padding: 8px 20px 20px;
  overflow-x: auto;
}
.jr {
  padding: 14px 16px;
  margin-bottom: 12px;
}
.jr header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin-bottom: 8px;
}
.tbl {
  width: 100%;
  border-collapse: collapse;
}
.tbl th,
.tbl td {
  padding: 7px 8px;
  text-align: left;
}
.tbl thead th,
.tbl tfoot th {
  font-weight: 600;
  border-bottom: 1px solid var(--p-content-border-color);
}
.tbl tfoot th {
  border-top: 1px solid var(--p-content-border-color);
  border-bottom: 0;
}
.r {
  text-align: right !important;
  white-space: nowrap;
}
.inden {
  padding-left: 24px !important;
}
.grup td {
  font-weight: 600;
  padding-top: 14px;
}
.sub td {
  font-weight: 600;
  border-top: 1px solid var(--p-content-border-color);
}
.untung {
  color: var(--p-green-600);
}
.rugi {
  color: var(--p-red-500);
}
.cek {
  margin-top: 14px;
}
.lagi {
  display: flex;
  justify-content: center;
  margin-top: 8px;
}
.form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.dua {
  display: grid;
  grid-template-columns: 1fr 2fr;
  gap: 12px;
}
.brs {
  display: grid;
  grid-template-columns: 1.6fr 1fr 1fr auto;
  gap: 8px;
  align-items: center;
}
.tot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
}
.aksi {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
@media (max-width: 700px) {
  .dua {
    grid-template-columns: 1fr;
  }
  .brs {
    grid-template-columns: 1fr 1fr auto;
  }
  .brs > :first-child {
    grid-column: 1 / -1;
  }
}
</style>
