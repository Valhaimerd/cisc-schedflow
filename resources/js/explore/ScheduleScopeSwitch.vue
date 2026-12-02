<script setup lang="ts">
import type { EditorScheduleScope } from "./preview-schedule";

defineProps<{ scope: EditorScheduleScope }>();
const emit = defineEmits<{ changeScope: [scope: EditorScheduleScope] }>();
const choices = [
  { scope: "room", label: "Internal" },
  { scope: "external", label: "External" },
  { scope: "section", label: "Section" },
  { scope: "faculty", label: "Faculty" },
] as const;
</script>

<template>
  <div class="scope-switch" role="group" aria-label="Schedule scope">
    <button v-for="choice in choices" :key="choice.scope" type="button" :aria-pressed="scope === choice.scope" @click="emit('changeScope', choice.scope)">{{ choice.label }}</button>
  </div>
</template>

<style scoped>
.scope-switch {
  display: inline-grid;
  grid-auto-flow: column;
  grid-auto-columns: 1fr;
  gap: 2px;
  max-width: 100%;
  padding: 3px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: var(--app-surface);
}

.scope-switch button {
  min-height: 36px;
  padding: 6px 14px;
  border: 1px solid transparent;
  border-radius: 7px;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 12px;
  font-weight: 750;
  cursor: pointer;
}

.scope-switch button:hover {
  background: var(--app-selected);
}

.scope-switch button[aria-pressed="true"] {
  background: var(--app-action);
  color: var(--app-on-action);
}

.scope-switch button:focus-visible {
  outline: 2px solid var(--app-focus);
  outline-offset: 2px;
}

@media (max-width: 1050px) {
  .scope-switch button {
    padding-inline: 8px;
  }
}

@media (max-width: 900px), (pointer: coarse) {
  .scope-switch button {
    min-height: 44px;
  }
}
</style>
