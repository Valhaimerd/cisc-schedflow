<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import type { Room } from "../../../lib/rooms";
import type { TermDateBounds } from "./academic-terms";
import { adjacentExamWeek, dateWithinTerm } from "./assessment-weeks";
import ScheduleWeekGrid from "./ScheduleWeekGrid.vue";
import WorkspacePanelStatus from "./WorkspacePanelStatus.vue";
import type { TransferSelection } from "./transfer-files";
import { offMapVenues, venueGroups, venueName } from "./class-schedule/fixtures";
import { isMappedRoom } from "./class-schedule/external-resources";
import { studentCount } from "./card-builder-catalog";
import { entryVenue, matchesSection, resourceKey } from "./class-schedule/external-schedule";
import {
  assessmentDate, assessmentWeekDates, dayOfWeek, mondayOf, timeRange, weekDays,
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
  examDateBounds: TermDateBounds;
  suggestedExamWeek: string;
  live?: boolean;
  loading?: boolean;
  issue?: string;
  refreshing?: boolean;
  blocked?: boolean;
  unpublished?: boolean;
  facultyId?: string;
}>();
const emit = defineEmits<{ selectVenue: [id: string | null]; selectEntry: [entry: PreviewEntry]; close: []; retry: [] }>();

const fullDate = new Intl.DateTimeFormat("en-US", { dateStyle: "full", timeZone: "UTC" });
const weekRangeFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "long", timeZone: "UTC" });
const selectedDay = shallowRef("");
const preferredExamDays = new Map<string, string>();
const activeId = shallowRef<string | null>(null);
const scope = shallowRef<"venue" | "section" | "faculty">("venue");
const facultyChoice = shallowRef("");
const section = shallowRef("BSIT 1A");
const weekPanel = useTemplateRef<HTMLElement>("weekPanel");
const detailsPanel = useTemplateRef<HTMLElement>("detailsPanel");
const detailsHeading = useTemplateRef<HTMLHeadingElement>("detailsHeading");
let activeBlock: HTMLButtonElement | undefined;

const isClassSchedule = computed(() => props.mode === "schedule");
const scheduleEntries = computed(() => props.termEntries.filter(({ mode }) => mode === props.mode));
const facultyOptions = computed(() => {
  const people = new Map<string, string>();
  for (const entry of props.termEntries) {
    if (entry.instructorId && entry.instructor) people.set(entry.instructorId, entry.instructor);
    if (entry.proctorId && entry.proctor) people.set(entry.proctorId, entry.proctor);
  }
  return [...people].filter(([id]) => id !== props.facultyId).sort((a, b) => a[1].localeCompare(b[1]));
});
const activeFaculty = computed({
  get: () => facultyOptions.value.some(([id]) => id === facultyChoice.value) ? facultyChoice.value : "",
  set: (id: string) => { facultyChoice.value = id; },
});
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
  if (scope.value === "faculty") {
    const id = activeFaculty.value || props.facultyId;
    return entries.filter((entry) => !!id && (entry.instructorId === id || entry.proctorId === id));
  }
  return selectedVenue.value ? entries.filter(({ roomId }) => roomId === selectedVenue.value?.id) : [];
});
const defaultExamDay = computed(() => {
  if (isClassSchedule.value) return "";
  const exams = [scopedEntries.value, floorEntries.value, scheduleEntries.value].find((entries) => entries.length);
  const lastExam = exams?.map(assessmentDate).sort().at(-1);
  return dateWithinTerm(lastExam ? mondayOf(lastExam) : props.suggestedExamWeek, props.examDateBounds);
});
const contextLabel = computed(() => {
  if (scope.value === "section") return activeSection.value || "Section timetable";
  if (scope.value === "faculty") return facultyOptions.value.find(([id]) => id === activeFaculty.value)?.[1] ?? "My schedule";
  return selectedVenue.value?.name ?? props.floorLabel;
});
const weekStart = computed(() => !isClassSchedule.value && selectedDay.value ? mondayOf(selectedDay.value) : null);
const previousWeek = computed(() => adjacentExamWeek(weekStart.value, -1, props.examDateBounds));
const nextWeek = computed(() => adjacentExamWeek(weekStart.value, 1, props.examDateBounds));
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
  if (props.unpublished) return "No published schedule for this term.";
  if (!isClassSchedule.value) {
    if (!scheduleEntries.value.length) return props.live ? "No published assessments for this term." : "No assessments for this term.";
    if (!weekStart.value) return "Choose a date to view assessments.";
    return props.live ? "No published assessments for this week." : "No sample schedules for this week.";
  }
  if (props.live) return "No published classes for this timetable.";
  return scope.value === "venue" ? "No sample classes here." : `No published classes for ${contextLabel.value}.`;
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

watch(() => props.facultyId, () => {
  facultyChoice.value = "";
  if (scope.value === "faculty") scope.value = "venue";
}, { flush: "sync" });

watch([isClassSchedule, () => props.termLabel, scope, () => props.roomId, activeSection, activeFaculty], () => {
  if (!isClassSchedule.value) selectedDay.value = preferredExamDays.get(props.termLabel) ?? defaultExamDay.value;
}, { immediate: true });

watch(defaultExamDay, (date, previous) => {
  if (!preferredExamDays.has(props.termLabel) && date && (!selectedDay.value || selectedDay.value === previous)) selectedDay.value = date;
});

watch(() => props.open, (open) => {
  if (!open) closeDetails();
});

watch([entries, () => props.mode, () => props.floorLabel, () => props.roomId, () => props.termLabel, weekStart], () => closeDetails());

function selectDay(event: Event) {
  const input = event.currentTarget as HTMLInputElement;
  if (input.value && input.validity.valid) {
    selectedDay.value = input.value;
    preferredExamDays.set(props.termLabel, input.value);
  }
  else input.value = selectedDay.value;
}

function selectWeek(week: string) {
  if (week) {
    selectedDay.value = dateWithinTerm(week, props.examDateBounds);
    preferredExamDays.set(props.termLabel, selectedDay.value);
  }
}

function showRoomSchedule() {
  scope.value = "venue";
}

const transferSelection = computed<TransferSelection>(() => ({
  scope: scope.value,
  key: scope.value === "section" ? activeSection.value
    : scope.value === "faculty" ? activeFaculty.value || props.facultyId || "" : selectedVenue.value?.id ?? "",
  week: weekStart.value ?? props.suggestedExamWeek,
}));
defineExpose({ showRoomSchedule, transferSelection });

async function openDetails(entry: PreviewEntry, event: MouseEvent) {
  if (entry.id === activeId.value) return closeDetails(true);
  const block = event.currentTarget as HTMLButtonElement;
  activeId.value = entry.id;
  emit("selectEntry", entry);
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

function disableLeavingDetails(panel: Element) {
  (panel as HTMLElement).inert = true;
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
  <div class="map-overlays">
    <Transition name="workspace-panel">
    <aside
      v-show="open"
      id="weekly-schedule-panel"
      ref="weekPanel"
      class="schedule-panel week-panel"
      aria-labelledby="weekly-schedule-toggle"
      :aria-busy="loading || undefined"
      :inert="!open"
      @keydown.esc.stop="activeId ? closeDetails(true) : emit('close')"
    >
      <header class="week-heading">
        <div class="week-title-row">
          <h2 aria-live="polite">{{ contextLabel }}</h2>
          <button v-if="blocked" type="button" class="overlay-toggle" @click="emit('close')">Close</button>
        </div>
        <WorkspacePanelStatus v-if="open && (loading || issue || refreshing)"
          :message="issue || (loading ? 'Loading schedule…' : 'Refreshing schedule…')"
          :loading="loading || refreshing" :retry="!!issue" :announce="false" @retry="emit('retry')" />
        <div v-if="!blocked" class="viewing-controls">
          <div class="viewing-scope-row">
            <div class="viewing-options" role="group" aria-label="Timetable view">
              <button type="button" :aria-pressed="scope === 'venue'" @click="scope = 'venue'">Room / Venue</button>
              <button type="button" :aria-pressed="scope === 'section'" @click="scope = 'section'">Section</button>
              <button v-if="facultyId" type="button" :aria-pressed="scope === 'faculty'" @click="scope = 'faculty'">Faculty</button>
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
            <select v-else-if="facultyId" v-model="activeFaculty" aria-label="Find a faculty member">
              <option value="">My schedule</option>
              <option v-for="[id, name] in facultyOptions" :key="id" :value="id">{{ name }}</option>
            </select>
          </div>
          <div v-if="!isClassSchedule" class="week-date-row">
            <div class="week-controls" role="group" aria-label="Week navigation">
              <button type="button" aria-label="Previous week" :disabled="!previousWeek" @click="selectWeek(previousWeek)">‹</button>
              <input type="date" aria-label="Choose a date" :value="selectedDay" :min="examDateBounds.startsOn" :max="examDateBounds.endsOn" @change="selectDay" />
              <button type="button" aria-label="Next week" :disabled="!nextWeek" @click="selectWeek(nextWeek)">›</button>
            </div>
            <span v-show="weekRange" class="week-range" role="status">{{ weekRange }}</span>
          </div>
        </div>
        <p v-if="!blocked && !live && isClassSchedule && !needsRoom && !scheduleEntries.length" class="week-empty">No sample schedules for this term.</p>
        <p v-else-if="!blocked && (unpublished || (!needsRoom && !entries.length))" class="week-empty">{{ emptyWeekText }}</p>
      </header>
      <div v-if="loading && blocked" class="week-placeholder" aria-hidden="true"></div>
      <ScheduleWeekGrid
        v-if="!blocked && (!isClassSchedule || (!needsRoom && scheduleEntries.length))"
        :motion-key="[mode, scope, contextLabel, termLabel, weekStart].join(':')"
        :entries="entries"
        :active-id="activeId"
        :dates="weekDates.length ? weekDates : undefined"
        :room-name="venueName"
        :show-rooms="scope !== 'venue'"
        @select="openDetails"
      />
    </aside>
    </Transition>

    <Transition name="schedule-details" @before-leave="disableLeavingDetails">
      <aside
        v-if="activeEntry"
        :key="activeEntry.id"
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
    </Transition>
  </div>
</template>

<style scoped src="../../css/schedule-overlays.css"></style>
