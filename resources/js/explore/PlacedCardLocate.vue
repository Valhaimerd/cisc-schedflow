<script setup lang="ts">
import { computed } from "vue";
import type { PreviewCard, ScheduledEntry } from "./preview-schedule";

const props = defineProps<{ card: PreviewCard | undefined; entries: ScheduledEntry[] }>();
const emit = defineEmits<{ locate: [entry: ScheduledEntry, trigger: HTMLElement] }>();
const placements = computed(() => props.entries.filter(({ cardId }) => cardId === props.card?.id)
  .sort((a, b) => a.part - b.part));

function locatePart(event: Event) {
  const trigger = event.currentTarget as HTMLSelectElement;
  const entry = placements.value.find(({ id }) => id === trigger.value);
  trigger.value = "";
  if (entry) emit("locate", entry, trigger);
}
</script>

<template>
  <template v-if="placements.length">
    <select v-if="card && card.parts.length > 1" class="placement-locate" aria-label="Locate" @change="locatePart">
      <option value="" disabled selected>Locate</option>
      <option v-for="entry in placements" :key="entry.id" :value="entry.id">Part {{ entry.part + 1 }}</option>
    </select>
    <button v-else type="button" aria-haspopup="dialog" @click="emit('locate', placements[0], $event.currentTarget as HTMLButtonElement)">Locate</button>
  </template>
</template>

<style scoped>
.placement-locate {
  font-weight: 750;
}
</style>
