<script setup lang="ts">
defineProps<{ locked: boolean; externalSourcesLocked: boolean; termClosed: boolean }>();
const emit = defineEmits<{ toggle: []; toggleExternal: [] }>();
</script>

<template>
  <div class="schedule-locks" role="group" aria-label="Schedule editing locks">
    <button
      type="button"
      :aria-pressed="externalSourcesLocked"
      :disabled="termClosed"
      @click="emit('toggleExternal')"
    >Lock external sources</button>
    <button
      type="button"
      aria-label="Schedule lock"
      :aria-pressed="locked"
      :disabled="termClosed"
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
  background: #fff;
  color: inherit;
  font: inherit;
  font-size: 12px;
  font-weight: 750;
  cursor: pointer;
}

.schedule-locks button:hover:enabled {
  background: #eef3e9;
}

.schedule-locks button[aria-pressed="true"] {
  border-color: #ac8034;
  background: #fff0c9;
  color: #493006;
}

.schedule-locks button:disabled {
  color: #607268;
  background: #f4f6f2;
  cursor: default;
}

@media (max-width: 900px), (pointer: coarse) {
  .schedule-locks button { min-height: 52px; }
}
</style>
