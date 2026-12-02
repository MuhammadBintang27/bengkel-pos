<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { errMsg, fieldErrors, get } from '@/api/http'
import BIcon from '@/components/BIcon.vue'
import AppLogo from '@/components/AppLogo.vue'
import { applyTheme, loadCachedTampilan } from '@/composables/useAppTheme'
import { NAMA_APLIKASI, TAGLINE } from '@/utils/aplikasi'
import { useAuthStore } from '@/stores/auth'
import { kata } from '@/composables/useIstilah'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({ username: '', password: '' })
const errors = ref({})
const error = ref('')
const loading = ref(false)
const server = ref(null) // null: sedang dicek, true/false: hasil GET /tampilan
const tahun = new Date().getFullYear()
const fitur = [
  { ikon: 'motor', judul: 'Servis & kasir' },
  { ikon: 'stok', judul: 'Stok & pembelian' },
  { ikon: 'mekanik', judul: 'Mekanik & kas' },
]
// Contoh nota untuk ilustrasi panel merek; bukan data klien.
const nota = [
  ['Ganti oli mesin', '65.000'],
  ['Kampas rem depan', '85.000'],
  ['Jasa servis berkala', '35.000'],
]

const papan = [
  { plat: 'B 4821 KJT', kerja: 'Ganti oli', status: 'Dikerjakan', kelas: 'jalan' },
  { plat: 'B 1190 TRX', kerja: 'Servis berkala', status: 'Antre', kelas: 'antre' },
  { plat: 'B 7302 PLQ', kerja: 'Tune up', status: 'Selesai', kelas: 'selesai' },
]

// Halaman login selalu bertampilan merek SIMOTO (tidak disimpan); tema klien dipasang lagi oleh auth.set() setelah login.
// Dari pengaturan klien hanya jenis bengkel yang dipakai, untuk kata "motor/mobil" di judul.
const MEREK = { tema: 'aura', warna: '#FF5A1F', mode: 'light' }
const pasangMerek = (jenis_bengkel) => applyTheme({ ...MEREK, jenis_bengkel }, { persist: false })

onMounted(async () => {
  document.title = NAMA_APLIKASI
  pasangMerek(loadCachedTampilan().jenis_bengkel)
  try {
    const res = await get('/tampilan')
    pasangMerek(res.data.jenis_bengkel)
    server.value = true
  } catch {
    /* server belum bisa dihubungi: pakai tampilan tersimpan, error muncul saat login */
    server.value = false
  }
})

async function submit() {
  errors.value = {}
  error.value = ''
  loading.value = true
  try {
    await auth.login(form.username.trim(), form.password)
    const next = typeof route.query.next === 'string' && route.query.next.startsWith('/') ? route.query.next : auth.home
    router.replace(next)
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) error.value = errMsg(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="login">
    <section class="hero" aria-hidden="true">
      <div class="hero-brand">
        <AppLogo :size="44" />
        <div>
          <span class="wordmark">{{ NAMA_APLIKASI }}</span>
          <small>{{ TAGLINE }}</small>
        </div>
      </div>

      <div class="hero-main">
        <h2>Kelola bengkel {{ kata }} dalam <em>satu tempat.</em></h2>
        <p class="lead">Dari meja kasir sampai HP mekanik: servis, stok, dan kas tercatat rapi setiap hari.</p>

        <!-- Potongan tampilan aplikasi untuk ilustrasi; isinya contoh, bukan data klien. -->
        <div class="stage">
          <div class="papan">
            <div class="papan-head"><b>PAPAN SERVIS</b><span>3 aktif</span></div>
            <div v-for="r in papan" :key="r.plat" class="papan-baris">
              <span class="plat">{{ r.plat }}</span>
              <span class="kerja">{{ r.kerja }}</span>
              <span class="pil" :class="r.kelas">{{ r.status }}</span>
            </div>
          </div>

          <div class="kas">
            <small>Kas hari ini</small>
            <b>Rp 4.250.000</b>
            <div class="batang"><i v-for="(t, i) in [38, 55, 46, 72, 64, 90]" :key="i" :style="{ height: t + '%' }" /></div>
          </div>

          <div class="nota-wrap">
            <div class="nota">
              <div class="nota-head">
                <b>NOTA SERVIS</b>
                <span>#SRV-0241</span>
              </div>
              <div class="nota-meta">
                <span>B 4821 KJT</span>
                <span>Mekanik: Andi</span>
              </div>
              <div v-for="[n, h] in nota" :key="n" class="nota-baris">
                <span>{{ n }}</span><span>{{ h }}</span>
              </div>
              <div class="nota-total">
                <span>TOTAL</span><span>Rp 185.000</span>
              </div>
            </div>
            <div class="cap">LUNAS</div>
          </div>
        </div>
      </div>

      <div class="raksasa">{{ NAMA_APLIKASI }}</div>

      <div class="hero-foot">
        <ul>
          <li v-for="f in fitur" :key="f.judul"><BIcon :name="f.ikon" :size="18" /> {{ f.judul }}</li>
        </ul>
        <span>© {{ tahun }} {{ NAMA_APLIKASI }}</span>
      </div>
    </section>

    <section class="form-side">
      <div class="card">
        <div class="head">
          <span class="eyebrow">Selamat datang</span>
          <h1>Masuk ke akun Anda</h1>
        </div>

        <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>

        <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
          <div class="field">
            <label for="username">Username</label>
            <IconField>
              <InputIcon class="pi pi-user" />
              <InputText
                id="username"
                v-model="form.username"
                autocomplete="username"
                autofocus
                fluid
                size="large"
                :invalid="!!errors.username"
                placeholder="Masukkan username"
              />
            </IconField>
            <small v-if="errors.username" class="err">{{ errors.username }}</small>
          </div>

          <div class="field">
            <label for="password">Password</label>
            <Password
              v-model="form.password"
              input-id="password"
              :feedback="false"
              toggle-mask
              fluid
              size="large"
              :invalid="!!errors.password"
              autocomplete="current-password"
              placeholder="Masukkan password"
            />
            <small v-if="errors.password" class="err">{{ errors.password }}</small>
          </div>

          <Button type="submit" label="Masuk" icon="pi pi-arrow-right" icon-pos="right" :loading="loading" class="mt-2 masuk" fluid size="large" />
        </form>

        <div class="bawah">
          <span class="status" :class="{ ok: server === true, mati: server === false }">
            <i />{{ server === null ? 'Memeriksa server…' : server ? 'Terhubung ke server bengkel' : 'Server belum terhubung' }}
          </span>
          <span class="muted">Lupa password? Hubungi pemilik bengkel.</span>
        </div>
      </div>
      <p class="hp-foot">© {{ tahun }} {{ NAMA_APLIKASI }}</p>
    </section>
  </div>
</template>

<style scoped>
.login {
  --ink: #12161c;
  --oranye: #ff5a1f;
  --kertas: #f4f1ec;
  --p-button-primary-color: #fff;
  --p-button-primary-hover-color: #fff;
  --p-button-primary-active-color: #fff;
  min-height: 100dvh;
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
}

/* Panel merek: warna SIMOTO tetap. Latar kisi seperti kertas gambar teknik, dengan garis kecepatan di pojok. */
.hero {
  position: relative;
  overflow: hidden;
  background-color: var(--ink);
  background-image:
    linear-gradient(rgb(255 255 255 / 0.035) 1px, transparent 1px),
    linear-gradient(90deg, rgb(255 255 255 / 0.035) 1px, transparent 1px);
  background-size: 40px 40px;
  color: var(--kertas);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 40px;
  padding: 44px 56px 36px;
}
.hero::after {
  content: '';
  position: absolute;
  right: 0;
  top: 96px;
  width: 38%;
  height: 34px;
  background: linear-gradient(var(--oranye) 0 0) right 0 top 0 / 100% 6px no-repeat,
    linear-gradient(var(--oranye) 0 0) right 0 top 14px / 70% 6px no-repeat,
    linear-gradient(var(--oranye) 0 0) right 0 top 28px / 45% 6px no-repeat;
  opacity: 0.9;
  transform-origin: right;
  animation: garis 0.9s 0.1s both cubic-bezier(0.2, 0.7, 0.2, 1);
}
.wordmark {
  display: block;
  font-family: Archivo, Inter, sans-serif;
  font-stretch: 125%;
  font-weight: 900;
  font-size: 1.45rem;
  line-height: 1;
  letter-spacing: 0.03em;
}
.hero-brand {
  display: flex;
  align-items: center;
  gap: 14px;
}
.hero-brand small {
  display: block;
  margin-top: 6px;
  font-size: 0.66rem;
  font-weight: 600;
  letter-spacing: 0.16em;
  text-transform: uppercase;
  opacity: 0.6;
}
.hero-main {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  gap: 0 32px;
}
.hero h2 {
  grid-column: 1 / -1;
  max-width: 15ch;
  font-family: Archivo, Inter, sans-serif;
  font-stretch: 112%;
  font-weight: 900;
  font-size: clamp(2.2rem, 3.6vw, 3.4rem);
  line-height: 1.02;
  letter-spacing: -0.01em;
  margin: 0;
  animation: naik 0.7s 0.05s both cubic-bezier(0.2, 0.7, 0.2, 1);
}
.hero h2 em {
  font-style: normal;
  color: var(--oranye);
}
.lead {
  margin: 16px 0 0;
  max-width: 30ch;
  font-size: 1.02rem;
  line-height: 1.55;
  opacity: 0.7;
  animation: naik 0.7s 0.15s both cubic-bezier(0.2, 0.7, 0.2, 1);
}

/* Panggung ilustrasi 400x380; di layar lebih kecil diperkecil dengan zoom (WebView2/Chromium). */
.stage {
  position: relative;
  width: 400px;
  height: 380px;
  margin-top: -36px;
}
.stage > * {
  position: absolute;
  animation: naik 0.8s both cubic-bezier(0.2, 0.7, 0.2, 1);
}
.papan {
  top: 0;
  right: 0;
  width: 300px;
  padding: 14px 16px 8px;
  border-radius: 14px;
  background: #1b212a;
  border: 1px solid rgb(255 255 255 / 0.08);
  box-shadow: 0 20px 40px rgb(0 0 0 / 0.35);
  font-size: 0.8rem;
  animation-delay: 0.25s;
}
.papan-head {
  display: flex;
  justify-content: space-between;
  padding-bottom: 10px;
  font-size: 0.68rem;
  letter-spacing: 0.12em;
}
.papan-head span {
  color: var(--oranye);
  letter-spacing: 0.04em;
}
.papan-baris {
  display: grid;
  grid-template-columns: 82px 1fr auto;
  align-items: center;
  gap: 10px;
  padding: 9px 0;
  border-top: 1px solid rgb(255 255 255 / 0.07);
}
.plat {
  font: 600 0.72rem/1 ui-monospace, 'Cascadia Mono', Consolas, monospace;
  padding: 4px 5px;
  border-radius: 4px;
  background: rgb(255 255 255 / 0.06);
  text-align: center;
}
.kerja {
  opacity: 0.75;
  white-space: nowrap;
}
.pil {
  font-size: 0.68rem;
  font-weight: 600;
  padding: 3px 8px;
  border-radius: 99px;
}
.pil.jalan {
  color: var(--oranye);
  background: rgb(255 90 31 / 0.14);
}
.pil.antre {
  color: #a8a29e;
  background: rgb(255 255 255 / 0.07);
}
.pil.selesai {
  color: #4ade80;
  background: rgb(74 222 128 / 0.12);
}
.kas {
  z-index: 2;
  right: -8px;
  bottom: -40px;
  width: 168px;
  padding: 14px 16px;
  border-radius: 14px;
  background: var(--oranye);
  color: #fff;
  box-shadow: 0 20px 40px rgb(0 0 0 / 0.4);
  animation-delay: 0.55s;
}
.kas small {
  display: block;
  font-size: 0.7rem;
  font-weight: 600;
  opacity: 0.85;
}
.kas b {
  display: block;
  font-family: Archivo, Inter, sans-serif;
  font-stretch: 105%;
  font-size: 1.15rem;
  margin: 2px 0 10px;
}
.batang {
  display: flex;
  align-items: end;
  gap: 5px;
  height: 30px;
}
.batang i {
  flex: 1;
  border-radius: 2px;
  background: rgb(255 255 255 / 0.45);
}
.batang i:last-child {
  background: #fff;
}

/* Nota contoh: kertas struk dengan tepi bawah bergerigi dan cap LUNAS. */
.nota-wrap {
  left: 0;
  top: 130px;
  rotate: -4deg;
  filter: drop-shadow(0 24px 32px rgb(0 0 0 / 0.5));
  animation-delay: 0.4s;
}
.nota {
  width: 270px;
  padding: 16px 18px 28px;
  background: var(--kertas);
  color: var(--ink);
  font: 500 0.78rem/1.6 ui-monospace, 'Cascadia Mono', Consolas, monospace;
  --gerigi: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 10px 100%;
  -webkit-mask: var(--gerigi);
  mask: var(--gerigi);
}
.nota-head {
  display: flex;
  justify-content: space-between;
  padding-bottom: 8px;
  margin-bottom: 8px;
  border-bottom: 1.5px solid var(--ink);
}
.nota-head b {
  letter-spacing: 0.08em;
}
.nota-meta {
  display: flex;
  justify-content: space-between;
  margin-bottom: 8px;
  opacity: 0.6;
}
.nota-baris,
.nota-total {
  display: flex;
  justify-content: space-between;
}
.nota-total {
  margin-top: 8px;
  padding-top: 8px;
  border-top: 1.5px dashed var(--ink);
  font-weight: 800;
  font-size: 0.88rem;
}
.cap {
  position: absolute;
  left: 18px;
  bottom: -14px;
  padding: 2px 10px;
  background: var(--ink);
  border: 2.5px solid var(--oranye);
  border-radius: 4px;
  color: var(--oranye);
  font: 900 1.1rem/1.2 Archivo, Inter, sans-serif;
  font-stretch: 125%;
  letter-spacing: 0.08em;
  rotate: -8deg;
}

/* Nama besar bergaris tepi di dasar panel, terpotong. */
.raksasa {
  position: absolute;
  left: 40px;
  bottom: -0.2em;
  font-family: Archivo, Inter, sans-serif;
  font-stretch: 125%;
  font-weight: 900;
  font-size: 10.5vw;
  line-height: 1;
  letter-spacing: 0.02em;
  color: transparent;
  -webkit-text-stroke: 1px rgb(255 255 255 / 0.07);
  pointer-events: none;
  white-space: nowrap;
}

@keyframes naik {
  from {
    opacity: 0;
    translate: 0 18px;
  }
}
@keyframes garis {
  from {
    scale: 0 1;
  }
}

.hero-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
  padding-top: 20px;
  border-top: 1px solid rgb(255 255 255 / 0.1);
  font-size: 0.8rem;
}
.hero-foot ul {
  display: flex;
  gap: 22px;
  list-style: none;
  margin: 0;
  padding: 0;
}
.hero-foot li {
  display: flex;
  align-items: center;
  gap: 8px;
  font-weight: 500;
  opacity: 0.85;
}
.hero-foot li :deep(svg) {
  color: var(--oranye);
}
.hero-foot > span {
  opacity: 0.4;
}

.form-side {
  display: grid;
  place-items: center;
  padding: 32px 16px;
  background: #fff;
  color: var(--ink);
}
.card {
  width: 100%;
  max-width: 380px;
  display: flex;
  flex-direction: column;
  gap: 22px;
}
.eyebrow {
  display: block;
  margin-bottom: 6px;
  color: var(--oranye);
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.16em;
  text-transform: uppercase;
}
.head h1 {
  margin: 0;
  font-family: Archivo, Inter, sans-serif;
  font-stretch: 105%;
  font-weight: 800;
  font-size: 1.85rem;
  line-height: 1.1;
}
.masuk {
  font-weight: 700;
}
.bawah {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-top: 18px;
  border-top: 1px solid #ebe7e0;
  font-size: 0.84rem;
}
.hp-foot {
  display: none;
  margin: 0;
  color: #f4f1ec;
  font-size: 0.78rem;
  text-align: center;
  opacity: 0.4;
}
.status {
  display: flex;
  align-items: center;
  gap: 8px;
  font-weight: 500;
  color: #6b6760;
}
.status i {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #b8b2a8;
}
.status.ok i {
  background: #16a34a;
  box-shadow: 0 0 0 3px rgb(22 163 74 / 0.18);
}
.status.mati i {
  background: #dc2626;
  box-shadow: 0 0 0 3px rgb(220 38 38 / 0.18);
}

@media (max-width: 1560px) {
  .stage {
    zoom: 0.78;
  }
}
@media (max-width: 1180px) {
  .hero-main {
    grid-template-columns: 1fr;
  }
  .stage {
    display: none;
  }
}
@media (prefers-reduced-motion: reduce) {
  .login * {
    animation: none !important;
  }
}
@media (max-width: 900px) {
  .login {
    grid-template-columns: 1fr;
  }
  /* HP: logo, judul, kartu formulir, dan © ditumpuk di tengah layar; garis kecepatan pindah ke pojok kanan atas. */
  .hero {
    flex: none;
    gap: 28px;
    justify-content: flex-start;
    padding: 0 20px 64px;
  }
  .hero::after {
    display: none;
  }
  .login::after {
    content: '';
    position: absolute;
    right: 0;
    top: 18px;
    width: 40%;
    height: 26px;
    background:
      linear-gradient(var(--oranye) 0 0) right 0 top 0 / 100% 4px no-repeat,
      linear-gradient(var(--oranye) 0 0) right 0 top 11px / 70% 4px no-repeat,
      linear-gradient(var(--oranye) 0 0) right 0 top 22px / 45% 4px no-repeat;
    opacity: 0.9;
  }
  .hero h2 {
    font-size: 2rem;
    max-width: none;
  }
  .hero-brand small {
    letter-spacing: 0.08em;
  }
  .lead,
  .hero-foot {
    display: none;
  }
  .raksasa {
    left: -6px;
    bottom: 0.05em;
    font-size: 30vw;
  }
  /* Seluruh halaman berlatar hitam; formulir jadi kartu putih yang mengambang di tengah. */
  .login {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 56px 0 40px;
    background-color: var(--ink);
    background-image:
      linear-gradient(rgb(255 255 255 / 0.035) 1px, transparent 1px),
      linear-gradient(90deg, rgb(255 255 255 / 0.035) 1px, transparent 1px);
    background-size: 40px 40px;
  }
  .hero {
    background: none;
  }
  .form-side {
    flex: none;
    position: relative;
    align-content: start;
    gap: 24px;
    margin-top: -36px;
    padding: 0 16px 28px;
    background: none;
  }
  .card {
    padding: 28px 20px 22px;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 24px 48px rgb(0 0 0 / 0.45);
  }
  .head h1 {
    font-size: 1.6rem;
  }
  .hp-foot {
    display: block;
  }
}
</style>
