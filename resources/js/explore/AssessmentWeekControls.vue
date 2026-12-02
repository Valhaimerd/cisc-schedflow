<script setup lang="ts">
import { computed } from "vue";
import type { TermDateBounds } from "./academic-terms";
import { adjacentExamWeek, dateWithinTerm } from "./assessment-weeks";
import { mondayOf } from "./preview-schedule";

const week = defineModel<string>({ required: true });
const props = defineProps<{ bounds: TermDateBounds }>();
const date = computed(() => week.value ? dateWithinTerm(week.value, props.bounds) : "");
const previousWeek = computed(() => adjacentExamWeek(week.value, -1, props.bounds));
const nextWeek = computed(() => adjacentExamWeek(week.value, 1, props.bounds));

function chooseDate(event: Event) {
  const input = event.currentTarget as HTMLInputElement;
  if (!input.value || !input.validity.valid) {
    input.value = date.value;
    return;
  }
  const selectedWeek = mondayOf(input.value);
  input.value = dateWithinTerm(selectedWeek, props.bounds);
  week.value = selectedWeek;
}
</script>

<template>
  <div class="exam-week-controls" role="group" aria-label="Exam week navigation">
    <button type="button" aria-label="Previous exam week" :disabled="!previousWeek" @click="week = previousWeek">‹</button>
    <input type="date" aria-label="Exam week" :value="date" :min="bounds.startsOn" :max="bounds.endsOn" @change="chooseDate" />
    <button type="button" aria-label="Next exam week" :disabled="!nextWeek" @click="week = nextWeek">›</button>
  </div>
</template>

<style scoped>
.exam-week-controls {
  display: grid;
  position: relative;
  grid-template-columns: auto minmax(0, 10rem) auto;
  justify-content: start;
  gap: 5px;
}

.exam-week-controls :is(button, input) {
  min-width: 0;
  min-height: 34px;
  padding: 4px 8px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--app-surface);
  color: inherit;
  font: inherit;
  font-size: 13px;
}

.exam-week-controls button {
  cursor: pointer;
}

.exam-week-controls button:disabled {
  cursor: default;
  opacity: .55;
}

.exam-week-controls button:hover:enabled {
  background: var(--app-hover);
}
</style>
