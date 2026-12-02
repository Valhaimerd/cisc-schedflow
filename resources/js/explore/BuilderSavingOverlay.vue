<script setup lang="ts">
withDefaults(defineProps<{ message?: string }>(), { message: "Saving…" });
</script>

<template>
  <div class="builder-saving-overlay">
    <div class="builder-saving-card" role="status">
      <span class="card-save-spinner" aria-hidden="true"></span>
      <span>{{ message }}</span>
    </div>
  </div>
</template>

<style scoped>
.builder-saving-overlay {
  position: absolute;
  z-index: 10;
  inset: 0;
  display: grid;
  place-items: center;
  background: #0d241b69;
  backdrop-filter: blur(4px);
}

.builder-saving-card {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  min-width: 140px;
  padding: 16px 20px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: var(--app-surface);
  color: var(--ink);
  font-size: 14px;
  font-weight: 750;
  box-shadow: 0 8px 24px #071d1733;
}
</style>
