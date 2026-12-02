<script setup>
// Logo SIMOTO: huruf S teknik di atas pelat mesin (baut, garis tengah, garis kecepatan).
// Warna merek tetap (tidak ikut tema klien); salinan statis ada di public/favicon.svg dan ikon Tauri.
import { NAMA_APLIKASI } from '@/utils/aplikasi'

defineProps({ size: { type: Number, default: 40 } })
</script>

<template>
  <svg :width="size" :height="size" viewBox="0 0 64 64" role="img" :aria-label="NAMA_APLIKASI" class="app-logo">
    <rect width="64" height="64" rx="15" fill="#12161C" />
    <rect x="3.5" y="3.5" width="57" height="57" rx="12" fill="none" stroke="#fff" stroke-opacity=".14" />
    <g fill="#fff" fill-opacity=".22"><circle cx="9" cy="9" r="2" /><circle cx="55" cy="9" r="2" /><circle cx="55" cy="55" r="2" /></g>
    <path d="M7.6 10.4L10.4 7.6M53.6 10.4L56.4 7.6M53.6 56.4L56.4 53.6" stroke="#12161C" stroke-width=".9" />
    <path d="M47 16H26A8 8 0 0 0 26 32H33" fill="none" stroke="#fff" stroke-width="9" />
    <path d="M31 32H38A8 8 0 0 1 38 48H25" fill="none" stroke="#FF5A1F" stroke-width="9" />
    <path d="M47 16H26A8 8 0 0 0 26 32H38A8 8 0 0 1 38 48H25.5" fill="none" stroke="#12161C" stroke-width="1.5" />
    <g fill="#FF5A1F"><rect x="15" y="43.5" width="10.5" height="2.4" /><rect x="10" y="46.8" width="15.5" height="2.4" /><rect x="18" y="50.1" width="7.5" height="2.4" /></g>
  </svg>
</template>

<style scoped>
.app-logo {
  flex: none;
  display: block;
}
</style>
