<script setup lang="ts">
defineProps<{ locked: boolean; externalSourcesLocked: boolean; termClosed: boolean; reviewPending?: boolean }>();
const emit = defineEmits<{ toggle: []; toggleExternal: [] }>();
</script>

<template>
  <div class="schedule-locks" role="group" aria-label="Schedule editing locks">
    <button
      type="button"
      :aria-pressed="externalSourcesLocked"
      :disabled="termClosed || reviewPending"
      @click="emit('toggleExternal')"
    >Lock external sources</button>
    <button
      type="button"
      aria-label="Schedule lock"
      :aria-pressed="locked"
      :disabled="termClosed || reviewPending"
      @click="emit('toggle')"
    >{{ termClosed ? "Term locked" : locked ? "Schedule locked" : "Lock schedule" }}</button>
  </div>
</template>

<style scoped>
.schedule-locks {
  display: flex;
  flex: none;
  gap: 6px;
}

.schedule-locks button {
  min-height: 44px;
  padding: 7px 10px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--app-surface);
  color: inherit;
  font: inherit;
  font-size: 12px;
  font-weight: 750;
  cursor: pointer;
}

.schedule-locks button:hover:enabled {
  background: var(--app-hover);
}

.schedule-locks button[aria-pressed="true"] {
  border-color: var(--app-warning-line);
  background: var(--app-warning-surface);
  color: var(--app-warning);
}

.schedule-locks button:disabled {
  color: var(--app-disabled-text);
  background: var(--app-disabled);
  cursor: default;
}

@media (max-width: 900px), (pointer: coarse) {
  .schedule-locks button { min-height: 52px; }
}
</style>
