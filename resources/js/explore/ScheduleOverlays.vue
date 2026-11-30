<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import type { Room } from "../../../lib/rooms";
import ScheduleWeekGrid from "./ScheduleWeekGrid.vue";
import { offMapVenues, venueGroups, venueName } from "./class-schedule/fixtures";
import { isMappedRoom } from "./class-schedule/external-resources";
import { studentCount } from "./card-builder-catalog";
import { entryVenue, matchesSection, resourceKey } from "./class-schedule/external-schedule";
import {
  assessmentDate, assessmentWeekDates, dayOfWeek, mondayOf, shiftDate, timeRange, weekDays,
  type PreviewEntry, type TimetableMode,
} from "./preview-schedule";

const props = defineProps<{
  open: boolean;
  mode: TimetableMode;
  floorLabel: string;
  floorRooms: Room[];
  roomId: string | null;
  termEntries: PreviewEntry[];
  termLabel: string;
  live?: boolean;
  scheduleStatus?: string;
}>();
const emit = defineEmits<{ selectVenue: [id: string | null]; close: [] }>();

const fullDate = new Intl.DateTimeFormat("en-US", { dateStyle: "full", timeZone: "UTC" });
const weekRangeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "long", timeZone: "UTC" });
const selectedDay = shallowRef("");
const activeId = shallowRef<string | null>(null);
const scope = shallowRef<"venue" | "section">("venue");
const section = shallowRef("BSIT 1A");
const weekPanel = useTemplateRef<HTMLElement>("weekPanel");
const detailsPanel = useTemplateRef<HTMLElement>("detailsPanel");
const detailsHeading = useTemplateRef<HTMLHeadingElement>("detailsHeading");
let activeBlock: HTMLButtonElement | undefined;

const isClassSchedule = computed(() => props.mode === "schedule");
const scheduleEntries = computed(() => props.termEntries.filter(({ mode }) => mode === props.mode));
const externalVenues = computed(() => [...new Map(scheduleEntries.value.filter(({ roomId }) => !isMappedRoom(roomId))
  .map((entry) => [entry.roomId, { id: entry.roomId, name: entryVenue(entry) }])).values()].sort((a, b) => a.name.localeCompare(b.name)));
const selectedVenue = computed(() => props.floorRooms.find(({ id }) => id === props.roomId)
  ?? externalVenues.value.find(({ id }) => id === props.roomId));
const needsRoom = computed(() => scope.value === "venue" && !selectedVenue.value);
const floorEntries = computed(() => scheduleEntries.value.filter(({ roomId }) => props.floorRooms.some(({ id }) => id === roomId)));
const sectionOptions = computed(() => [...new Set(scheduleEntries.value.flatMap(({ section, lab }) => [section, lab?.baseSection ?? ""])
  .filter((name) => name && !/^bs biology\b/.test(resourceKey(name))))].sort());
const activeSection = computed({
  get: () => sectionOptions.value.find((name) => name === section.value) ?? sectionOptions.value[0] ?? "",
  set: (name: string) => { section.value = name; },
});
const scopedEntries = computed(() => {
  const entries = scheduleEntries.value;
  if (scope.value === "section") return entries.filter((entry) => matchesSection(entry, activeSection.value));
  return selectedVenue.value ? entries.filter(({ roomId }) => roomId === selectedVenue.value?.id) : [];
});
const defaultExamWeek = computed(() => {
  if (isClassSchedule.value) return "";
  const exams = [scopedEntries.value, floorEntries.value, scheduleEntries.value].find((entries) => entries.length);
  const lastExam = exams?.map(assessmentDate).sort().at(-1);
  return lastExam ? mondayOf(lastExam) : "";
});
const contextLabel = computed(() => {
  if (scope.value === "section") return activeSection.value || "Section timetable";
  return selectedVenue.value?.name ?? props.floorLabel;
});
const weekStart = computed(() => !isClassSchedule.value && selectedDay.value ? mondayOf(selectedDay.value) : null);
const weekDates = computed(() => weekStart.value ? assessmentWeekDates(weekStart.value) : []);
const weekRange = computed(() => {
  const dates = weekDates.value;
  return dates.length ? weekRangeFormat.formatRange(dates[0], dates[dates.length - 1]) : "";
});
const entries = computed(() => {
  if (isClassSchedule.value) return scopedEntries.value;
  const week = weekStart.value;
  if (!week) return [];
  return scopedEntries.value.flatMap((entry) => {
    const date = assessmentDate(entry);
    return mondayOf(date) === week ? [{ ...entry, day: dayOfWeek(date) }] : [];
  });
});
const emptyWeekText = computed(() => {
  if (props.live) return props.scheduleStatus || (isClassSchedule.value ? "No published classes for this timetable." : "No published assessments for this week.");
  if (isClassSchedule.value) {
    return scope.value === "venue" ? "No sample classes here." : `No published classes for ${contextLabel.value}.`;
  }
  return "No sample schedules for this week.";
});
const activeEntry = computed(() => entries.value.find((entry) => entry.id === activeId.value));
const activeVenue = computed(() => offMapVenues.find(({ id }) => id === activeEntry.value?.roomId));
const entryDay = computed(() => {
  const entry = activeEntry.value;
  if (!entry) return "";
  return isClassSchedule.value ? weekDays[entry.day] : fullDate.format(weekDates.value[entry.day]);
});
onMounted(() => {
  document.addEventListener("click", dismissOutside, true);
  window.addEventListener("resize", positionDetails);
  window.addEventListener("scroll", positionOnScroll, { capture: true, passive: true });
});

onUnmounted(() => {
  document.removeEventListener("click", dismissOutside, true);
  window.removeEventListener("resize", positionDetails);
  window.removeEventListener("scroll", positionOnScroll, true);
});

watch([isClassSchedule, () => props.termLabel, scope, () => props.roomId, activeSection], () => {
  if (!isClassSchedule.value) selectedDay.value = defaultExamWeek.value;
}, { immediate: true });

watch(defaultExamWeek, (week) => {
  if (!selectedDay.value && week) selectedDay.value = week;
});

watch(() => props.open, (open) => {
  if (!open) closeDetails();
  else if (!isClassSchedule.value) selectedDay.value = defaultExamWeek.value;
});

watch([entries, () => props.mode, () => props.floorLabel, () => props.roomId, () => props.termLabel, weekStart], () => closeDetails());

function selectDay(event: Event) {
  selectedDay.value = (event.currentTarget as HTMLInputElement).value;
}

function shiftWeek(direction: -1 | 1) {
  if (selectedDay.value) selectedDay.value = shiftDate(selectedDay.value, direction * weekDays.length);
}

function showRoomSchedule() {
  scope.value = "venue";
}

defineExpose({ showRoomSchedule });

async function openDetails(entry: PreviewEntry, event: MouseEvent) {
  if (entry.id === activeId.value) return closeDetails(true);
  const block = event.currentTarget as HTMLButtonElement;
  activeId.value = entry.id;
  activeBlock = block;
  await nextTick();
  if (activeBlock === block) {
    positionDetails();
    detailsHeading.value?.focus({ preventScroll: true });
  }
}

function closeDetails(restoreFocus = false) {
  const block = activeBlock;
  activeId.value = null;
  activeBlock = undefined;
  if (restoreFocus) block?.focus({ preventScroll: true });
}

function dismissOutside(event: MouseEvent) {
  if (!activeBlock || !(event.target instanceof Node)) return;
  if (!activeBlock.contains(event.target) && !detailsPanel.value?.contains(event.target)) closeDetails();
}

function positionOnScroll(event: Event) {
  if (!(event.target instanceof Node) || !detailsPanel.value?.contains(event.target)) positionDetails();
}

function positionDetails() {
  const panel = detailsPanel.value;
  const week = weekPanel.value?.getBoundingClientRect();
  const grid = activeBlock?.closest(".week-scroll")?.getBoundingClientRect();
  if (!activeBlock || !panel || !week || !grid) return;

  const block = activeBlock.getBoundingClientRect();
  const { clientWidth: width, clientHeight: height } = document.documentElement;
  const left = Math.max(block.left, week.left, grid.left, 0);
  const right = Math.min(block.right, week.right, grid.right, width);
  const top = Math.max(block.top, week.top, grid.top, 0);
  const bottom = Math.min(block.bottom, week.bottom, grid.bottom, height);
  if (left >= right || top >= bottom) return closeDetails();

  const inset = 12;
  const gap = 8;
  const rightSpace = width - right - gap - inset;
  const leftSpace = left - gap - inset;
  const side = rightSpace >= 240 ? "right" : leftSpace >= 240 ? "left" : null;
  const panelWidth = Math.min(330, side === "right" ? rightSpace : side === "left" ? leftSpace : width - 2 * inset);
  panel.style.width = `${panelWidth}px`;
  const naturalHeight = panel.scrollHeight + panel.offsetHeight - panel.clientHeight;
  const above = top - gap - inset;
  const below = height - bottom - gap - inset;
  const opensBelow = below >= naturalHeight || below >= above;
  const maxHeight = side ? height - 2 * inset : Math.max(96, above, below);
  const panelHeight = Math.min(naturalHeight, maxHeight);
  const x = side === "right" ? right + gap : side === "left" ? left - gap - panelWidth : left;
  const y = side ? top : opensBelow ? bottom + gap : top - gap - panelHeight;

  Object.assign(panel.style, {
    left: `${Math.max(inset, Math.min(x, width - inset - panelWidth))}px`,
    top: `${Math.max(inset, Math.min(y, height - inset - panelHeight))}px`,
    maxHeight: `${maxHeight}px`,
    visibility: "visible",
  });
}

function selectVenue(event: Event) {
  emit("selectVenue", (event.currentTarget as HTMLSelectElement).value || null);
}
</script>

<template>
  <div class="map-overlays" :class="{ 'with-schedule-details': activeEntry }">
    <aside
      v-show="open"
      id="weekly-schedule-panel"
      ref="weekPanel"
      class="schedule-panel week-panel"
      aria-labelledby="weekly-schedule-toggle"
      @keydown.esc.stop="activeId ? closeDetails(true) : emit('close')"
    >
      <header class="week-heading">
        <h2 aria-live="polite">{{ contextLabel }}</h2>
        <div class="viewing-controls">
          <div class="viewing-scope-row">
            <div class="viewing-options" role="group" aria-label="Timetable view">
              <button type="button" :aria-pressed="scope === 'venue'" @click="scope = 'venue'">Room / Venue</button>
              <button type="button" :aria-pressed="scope === 'section'" @click="scope = 'section'">Section</button>
            </div>
            <select v-if="scope === 'venue'" aria-label="Find a venue" :value="selectedVenue?.id ?? ''" @change="selectVenue">
              <option value="" disabled>Choose a room</option>
              <optgroup v-for="group in venueGroups" :key="group.label" :label="group.label">
                <option v-for="venue in group.venues" :key="venue.id" :value="venue.id">{{ venue.name }}</option>
              </optgroup>
              <optgroup v-if="externalVenues.length" label="External venues">
                <option v-for="venue in externalVenues" :key="venue.id" :value="venue.id">{{ venue.name }}</option>
              </optgroup>
            </select>
            <select v-else-if="scope === 'section'" v-model="activeSection" aria-label="Find a section" :disabled="!sectionOptions.length">
              <option v-if="!sectionOptions.length" value="">No sections for this term</option>
              <option v-for="option in sectionOptions" :key="option">{{ option }}</option>
            </select>
          </div>
          <div v-if="!isClassSchedule" class="week-date-row">
            <div class="week-controls" role="group" aria-label="Week navigation">
              <button type="button" aria-label="Previous week" :disabled="weekStart === null" @click="shiftWeek(-1)">‹</button>
              <input type="date" aria-label="Choose a date" :value="selectedDay" @change="selectDay" />
              <button type="button" aria-label="Next week" :disabled="weekStart === null" @click="shiftWeek(1)">›</button>
            </div>
            <span v-show="weekRange" class="week-range" role="status">{{ weekRange }}</span>
          </div>
        </div>
        <p v-if="!needsRoom && !scheduleEntries.length" class="week-empty">No sample schedules for this term.</p>
        <p v-else-if="!needsRoom && (isClassSchedule || weekStart !== null) && !entries.length" class="week-empty">{{ emptyWeekText }}</p>
      </header>
      <ScheduleWeekGrid
        v-if="!needsRoom && (isClassSchedule ? scheduleEntries.length : weekDates.length)"
        :entries="entries"
        :active-id="activeId"
        :dates="isClassSchedule ? undefined : weekDates"
        :room-name="venueName"
        :show-rooms="scope !== 'venue'"
        @select="openDetails"
      />
    </aside>

    <aside
      v-if="activeEntry"
      ref="detailsPanel"
      class="schedule-panel details-panel"
      aria-label="Schedule details"
      @keydown.esc.stop="closeDetails(true)"
    >
      <p class="sample-label">{{ activeEntry.label }}</p>
      <h2 ref="detailsHeading" tabindex="-1">{{ activeEntry.subject }}</h2>
      <p class="entry-date">{{ entryDay }}</p>
      <p class="entry-time">{{ timeRange(activeEntry) }}</p>
      <dl>
        <div><dt>{{ isMappedRoom(activeEntry.roomId) ? "Room" : "Venue" }}</dt><dd>{{ entryVenue(activeEntry) }}</dd></div>
        <div v-if="activeEntry.instructor"><dt>Instructor</dt><dd>{{ activeEntry.instructor }}</dd></div>
        <div v-if="activeEntry.proctor"><dt>Proctor</dt><dd>{{ activeEntry.proctor }}</dd></div>
        <div v-if="activeEntry.section"><dt>{{ live ? "Section" : "Students" }}</dt><dd>{{ activeEntry.section }}<template v-if="!live"> · {{ studentCount(activeEntry.students) }}</template></dd></div>
      </dl>
      <p v-if="activeVenue" class="entry-date">{{ activeVenue.location }}</p>
    </aside>
  </div>
</template>

<style scoped src="../../css/schedule-overlays.css"></style>
