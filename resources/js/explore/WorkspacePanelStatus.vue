<script setup lang="ts">
defineProps<{ message: string; loading?: boolean; retry?: boolean; announce?: boolean }>();
const emit = defineEmits<{ retry: [] }>();
</script>

<template>
  <div class="workspace-panel-status">
    <p :role="announce === false ? undefined : 'status'">
      <span v-if="loading" class="workspace-loading-meter" aria-hidden="true"></span>
      {{ message }}
    </p>
    <button v-if="retry" type="button" @click="emit('retry')">Retry</button>
  </div>
</template>

<style scoped>
.workspace-panel-status {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--ink);
  font-size: 12px;
}

.workspace-panel-status p {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
}

.workspace-panel-status button {
  min-height: 32px;
  padding-inline: 10px;
  border: 1px solid var(--line);
  border-radius: 6px;
  background: var(--app-surface);
  color: inherit;
  font: inherit;
  font-weight: 700;
  cursor: pointer;
}

.workspace-loading-meter {
  flex: 0 0 12px;
  width: 12px;
  height: 12px;
  border: 2px solid var(--app-line);
  border-inline-start-color: var(--ink);
  border-radius: 50%;
  animation: workspace-loading-turn .8s linear infinite;
}

@keyframes workspace-loading-turn {
  to { transform: rotate(1turn); }
}

@media (prefers-reduced-motion: reduce) {
  .workspace-loading-meter { animation: none; }
}
</style>
