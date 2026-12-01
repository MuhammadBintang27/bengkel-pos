<script setup>
// Logo KunciPas: kunci pas kombinasi (ujung terbuka dan ujung ring) miring. Warna mengikuti warna utama tema.
import { NAMA_APLIKASI } from '@/utils/aplikasi'

defineProps({ size: { type: Number, default: 40 } })
</script>

<template>
  <svg :width="size" :height="size" viewBox="0 0 64 64" role="img" :aria-label="NAMA_APLIKASI" class="app-logo">
    <rect width="64" height="64" rx="16" class="bg" />
    <g transform="rotate(45 32 32)">
      <rect x="28" y="22" width="8" height="22" class="fg" />
      <circle cx="32" cy="17" r="11" class="fg" />
      <path d="M26.500 5H37.500V17a5.500 5.500 0 0 1-11 0Z" class="bg" />
      <circle cx="32" cy="47" r="9.500" class="fg" />
      <path d="M36.500 47L34.250 50.900H29.750L27.500 47L29.750 43.100H34.250Z" class="bg" />
    </g>
  </svg>
</template>

<style scoped>
.app-logo {
  flex: none;
  display: block;
}
.bg {
  fill: var(--p-primary-color);
}
.fg {
  fill: var(--p-primary-contrast-color);
}
</style>
