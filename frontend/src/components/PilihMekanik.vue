<script setup>
// Satu atau beberapa mekanik untuk satu jasa. Lebih dari satu: tiap mekanik punya porsi (awalnya dibagi rata).
import { computed } from 'vue'
import { bagiRata, porsiSah, totalPorsi } from '@/utils/porsi'

const props = defineProps({ options: { type: Array, required: true }, inputId: String, size: String })
const model = defineModel({ type: Array, required: true }) // [{ mekanik_id, porsi }]
const emit = defineEmits(['commit'])

const ids = computed({
  get: () => model.value.map((x) => x.mekanik_id),
  set: (v) => (model.value = bagiRata(v)),
})
const nama = (id) => props.options.find((m) => m.id === id)?.nama
</script>

<template>
  <div class="pilih-mekanik">
    <MultiSelect v-model="ids" :options="options" option-label="nama" option-value="id" :input-id="inputId" :size="size" placeholder="Pilih" :show-toggle-all="false" :max-selected-labels="2" selected-items-label="{0} mekanik" fluid aria-label="Mekanik" @hide="emit('commit')" />
    <template v-if="model.length > 1">
      <label v-for="x in model" :key="x.mekanik_id" class="porsi">
        <span>{{ nama(x.mekanik_id) }}</span>
        <InputNumber v-model="x.porsi" suffix="%" :min="0" :max="100" :max-fraction-digits="2" :size="size" :aria-label="`Porsi ${nama(x.mekanik_id)}`" input-class="porsi-input" @blur="emit('commit')" @keydown.enter="$event.target.blur()" />
      </label>
      <small v-if="!porsiSah(model)" class="err" role="alert">Total porsi {{ totalPorsi(model) }}%, harus 100%.</small>
    </template>
  </div>
</template>

<style scoped>
.pilih-mekanik {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.porsi {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  font-size: 0.85rem;
}
.porsi :deep(.porsi-input) {
  width: 5.5rem;
  text-align: right;
}
.err {
  color: var(--p-red-500);
}
</style>
