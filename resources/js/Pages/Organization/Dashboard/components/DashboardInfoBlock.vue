<template>
  <div class="stat-tiles">
    <div v-for="(info, idx) in blocks" :key="idx" class="stat-tile">
      <span class="stat-tile__value">{{ info.value }}</span>
      <span class="stat-tile__label">{{ info.label }}</span>
    </div>
  </div>
</template>

<script>
export default {
  props: {
    blocks: Object
  }
}
</script>
