<script setup lang="ts">
import { nextTick, useId } from "vue";
import { useScheduleFaculty } from "./schedule-directory";
const scheduleFaculty = useScheduleFaculty();
import { isCiscExamVenue } from "./exam-card-rules";

defineProps<{ roomId: string; names: string[]; disabled: boolean }>();
const proctor = defineModel<string>({ required: true });
const listId = useId();

async function changeProctor(event: Event) {
  const input = event.currentTarget as HTMLInputElement | HTMLSelectElement;
  proctor.value = input.value.trim();
  await nextTick();
  input.value = proctor.value;
}
</script>

<template>
  <label class="exam-proctor">Proctor
    <select v-if="isCiscExamVenue(roomId)" :value="proctor" :disabled="disabled" @change="changeProctor">
      <option value="">Needs proctor</option>
      <option v-for="{ id, name } in scheduleFaculty" :key="id">{{ name }}</option>
    </select>
    <template v-else>
      <input :value="proctor" :list="listId" :disabled="disabled" maxlength="80" placeholder="Choose or type a proctor" @change="changeProctor" />
      <datalist :id="listId"><option v-for="name in names" :key="name" :value="name" /></datalist>
    </template>
  </label>
</template>

<style scoped>
.exam-proctor {
  display: grid;
  grid-column: 1 / -1;
  gap: 4px;
  font-size: 12px;
  font-weight: 750;
}

.exam-proctor :is(input, select) {
  width: 100%;
  min-width: 0;
  min-height: 40px;
  padding: 5px 8px;
  border: 1px solid var(--line);
  border-radius: 7px;
  background: var(--app-surface);
  color: inherit;
  font: inherit;
}
</style>
