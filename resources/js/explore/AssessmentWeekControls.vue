<script setup lang="ts">
import { computed, shallowRef, watch } from "vue";
import { dayOfWeek, mondayOf, shiftDate, timeRange, type ScheduledEntry } from "./preview-schedule";
import { entryVenue, type ScheduleConflictContext } from "./class-schedule/external-schedule";

const week = defineModel<string>({ required: true });
const props = defineProps<{
  context?: ScheduleConflictContext;
  entries?: readonly ScheduledEntry[];
  locked?: boolean;
  changeSuspension?: (term: number, date: string, placementId: string, suspend: boolean) => string | Promise<string>;
}>();
const date = shallowRef("");
const meeting = shallowRef("");
const notice = shallowRef("");
const selectedDate = computed(() => date.value || week.value);
const meetings = computed(() => (props.entries ?? []).filter((entry) => entry.mode === "schedule" && entry.day === dayOfWeek(selectedDate.value)));
const suspended = computed(() => props.context?.suspensions.some((item) => item.date === selectedDate.value
  && item.placementIds.includes(meeting.value)) ?? false);
watch([week, () => props.context?.term], () => {
  date.value = "";
  meeting.value = "";
  notice.value = "";
});

async function change() {
  if (props.locked || !props.context || !meeting.value) return;
  notice.value = await props.changeSuspension?.(props.context.term, selectedDate.value, meeting.value, !suspended.value) ?? "";
}

function chooseDate(event: Event) {
  const input = event.currentTarget as HTMLInputElement;
  const selectedWeek = input.value ? mondayOf(input.value) : week.value;
  input.value = selectedWeek;
  week.value = selectedWeek;
}
</script>

<template>
  <div class="exam-week-controls" role="group" aria-label="Exam week navigation">
    <button type="button" aria-label="Previous exam week" :disabled="!week" @click="week = shiftDate(week, -7)">‹</button>
    <input type="date" aria-label="Exam week" :value="week" @change="chooseDate" />
    <button type="button" aria-label="Next exam week" :disabled="!week" @click="week = shiftDate(week, 7)">›</button>
    <details v-if="context" class="class-suspensions">
      <summary>Class suspensions</summary>
      <div class="class-suspension-panel">
        <p v-if="locked">Open an editable schedule to change suspensions.</p>
        <label>Suspension date<input type="date" :value="selectedDate" @input="date = ($event.target as HTMLInputElement).value; meeting = ''; notice = ''" /></label>
        <label>Class meeting<select v-model="meeting" aria-label="Class meeting" @change="notice = ''">
          <option value="">Choose a class meeting</option>
          <option v-for="entry in meetings" :key="entry.id" :value="entry.id">
            {{ entry.subject }} · {{ entry.section }} · {{ timeRange(entry) }} · {{ entryVenue(entry) }}{{ context.suspensions.some((item) => item.date === selectedDate && item.placementIds.includes(entry.id)) ? ' · Suspended' : '' }}
          </option>
        </select></label>
        <button type="button" :disabled="locked || !meeting" @click="change">{{ suspended ? 'Restore class meeting' : 'Suspend class meeting' }}</button>
        <p v-if="notice" role="alert">{{ notice }}</p>
      </div>
    </details>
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
  background: #fff;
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
  background: #eef3e9;
}
.class-suspensions { position: absolute; top: 100%; left: 0; z-index: 2; width: max-content; max-width: min(130px, 19vw); font-size: 12px; }
.class-suspensions summary { cursor: pointer; }
.class-suspension-panel { position: absolute; inset: 100% 0 auto auto; width: min(320px, 45vw); display: grid; gap: 6px; padding: 8px; border: 1px solid var(--line); border-radius: 8px; background: #fff; }
.class-suspensions label { display: grid; gap: 4px; min-width: 0; }
.class-suspensions :is(input, select) { max-width: 100%; min-height: 34px; }
</style>
