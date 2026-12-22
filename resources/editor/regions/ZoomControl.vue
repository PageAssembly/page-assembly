<script setup lang="ts">
const zoom = defineModel<number | 'fit'>({ required: true })
</script>

<template>
  <label class="zoom-label"><select v-model="zoom" aria-label="Canvas zoom">
    <option value="fit">Fit</option><option v-for="percent in [50, 75, 100, 125]" :key="percent" :value="percent">{{ percent }}%</option>
  </select></label>
</template>
