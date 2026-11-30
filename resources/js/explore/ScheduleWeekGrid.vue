<script setup lang="ts">
import { computed, nextTick, onMounted, shallowRef, useTemplateRef, watch } from "vue";
import type { ScheduleBlockState } from "./class-schedule/external-schedule";
import { isExternalSourceBooking } from "./schedule-sources";
import { revealWorkspaceContent } from "./workspace-motion";
import {
  scheduleEnd, scheduleRoomName, scheduleStart, scheduleStarts, timeLabel, timeRange, weekDays,
  type PreviewEntry, type ScheduleDrop, type ScheduleSlot,
} from "./preview-schedule";

const props = withDefaults(defineProps<{
  entries: PreviewEntry[];
  activeId: string | null;
  motionKey?: string;
  dates?: Date[];
  showMonth?: boolean;
  dropMinutes?: number;
  pickMinutes?: number;
  pickKey?: string;
  slotIssue?: (slot: ScheduleDrop) => string;
  canMove?: (entry: PreviewEntry) => boolean;
  keyboardMove?: boolean;
  movingId?: string;
  retainedDragId?: string;
  allowSwap?: boolean;
  showRooms?: boolean;
  showRoomReferences?: boolean;
  roomName?: (roomId: string) => string;
  states?: ReadonlyMap<string, ScheduleBlockState>;
  externalSourceCardIds?: ReadonlySet<string>;
  externalDrop?: boolean;
}>(), { roomName: scheduleRoomName, allowSwap: true });
const emit = defineEmits<{
  select: [entry: PreviewEntry, event: MouseEvent];
  dropOnSlot: [slot: ScheduleDrop];
  dragEntry: [entry: PreviewEntry | null];
  pickEntry: [entry: PreviewEntry, trigger: HTMLButtonElement];
  cancelPick: [];
}>();

const dayMonth = new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", timeZone: "UTC" });
const hours = scheduleStarts.filter(Number.isInteger);
const scroller = useTemplateRef<HTMLDivElement>("scroller");
function revealTimetable() {
  if (props.motionKey) revealWorkspaceContent(scroller.value, "workspace-timetable");
}
onMounted(revealTimetable);
watch(() => props.motionKey, revealTimetable, { flush: "post" });
const preview = useTemplateRef<HTMLDivElement>("preview");
function focusEntry(id: string) {
  scroller.value?.querySelector<HTMLButtonElement>(`[data-entry-id="${CSS.escape(id)}"]`)?.focus();
}
defineExpose({ focusEntry });
const firstSlot: ScheduleSlot = { day: 0, start: scheduleStart };
const placementOffsets: Record<string, { day: number; time: number } | undefined> = {
  ArrowLeft: { day: -1, time: 0 },
  ArrowRight: { day: 1, time: 0 },
  ArrowUp: { day: 0, time: -.5 },
  ArrowDown: { day: 0, time: .5 },
};
const hoverSlot = shallowRef<ScheduleDrop | null>(null);
const placementMinutes = computed(() => props.dropMinutes ?? props.pickMinutes);
const issue = computed(() => hoverSlot.value ? props.slotIssue?.(hoverSlot.value) : undefined);
const swapTarget = computed(() => props.entries.find(({ id }) => id === hoverSlot.value?.swapId));
function usesExternalSource(entry: PreviewEntry) {
  return (!!entry.cardId && props.externalSourceCardIds?.has(entry.cardId)) || isExternalSourceBooking(entry);
}
const lanes = computed(() => {
  const positions = new Map<string, { lane: number; count: number }>();
  if (!props.states?.size && !props.entries.some(({ lab }) => !!lab)) return positions;

  for (const day of weekDays.keys()) {
    const entries = props.entries.filter((entry) => entry.day === day && entry.id !== props.retainedDragId).sort((a, b) => a.start - b.start);
    let group: { id: string; lane: number }[] = [];
    let laneEnds: number[] = [];
    function finishGroup() {
      for (const { id, lane } of group) positions.set(id, { lane, count: laneEnds.length });
      group = [];
      laneEnds = [];
    }

    for (const entry of entries) {
      if (laneEnds.length && laneEnds.every((end) => end <= entry.start)) finishGroup();
      const freeLane = laneEnds.findIndex((end) => end <= entry.start);
      const lane = freeLane === -1 ? laneEnds.length : freeLane;
      laneEnds[lane] = entry.end;
      group.push({ id: entry.id, lane });
    }
    finishGroup();
  }
  return positions;
});

watch([() => props.dropMinutes, () => props.pickMinutes, () => props.pickKey, () => props.dates], async ([drag, pick]) => {
  const current = props.entries.find(({ id }) => id === props.movingId);
  hoverSlot.value = !drag && pick ? current ?? firstSlot : null;
  if (!drag && pick) {
    await nextTick();
    scroller.value?.focus();
  }
});

function gridRow(hour: number) {
  return 2 + (hour - scheduleStart) * 2;
}

function blockPosition(entry: PreviewEntry) {
  const position = lanes.value.get(entry.id);
  return {
    gridColumn: String(entry.day + 2),
    gridRow: `${gridRow(entry.start)} / ${gridRow(entry.end)}`,
    ...(position && position.count > 1 ? {
      width: `calc(${100 / position.count}% - 4px)`,
      marginInlineStart: `calc(${position.lane * 100 / position.count}% + 2px)`,
    } : {}),
  };
}

function slotAt(event: MouseEvent, day: number): ScheduleDrop {
  const { top, height } = (event.currentTarget as HTMLElement).getBoundingClientRect();
  const row = Math.floor((event.clientY - top) * scheduleStarts.length / height);
  const start = scheduleStarts[Math.max(0, Math.min(row, scheduleStarts.length - 1))];
  if (!props.movingId || !props.allowSwap) return { day, start };
  const block = document.elementsFromPoint(event.clientX, event.clientY).find((element) =>
    element instanceof HTMLElement && !!element.dataset.entryId && scroller.value?.contains(element),
  ) as HTMLElement | undefined;
  const id = block?.dataset.entryId;
  return { day, start, swapId: id === props.movingId ? undefined : id };
}

function startEntryDrag(entry: PreviewEntry, event: DragEvent) {
  if (!props.canMove?.(entry) || !event.dataTransfer) {
    event.preventDefault();
    return;
  }
  event.dataTransfer.effectAllowed = "move";
  event.dataTransfer.setData("text/plain", entry.subject);
  emit("dragEntry", entry);
}

function startEntryPick(entry: PreviewEntry, event: KeyboardEvent) {
  if (!props.keyboardMove || !props.canMove?.(entry)) return;
  event.preventDefault();
  emit("pickEntry", entry, event.currentTarget as HTMLButtonElement);
}

function trackDrop(event: DragEvent, day: number) {
  if (!props.dropMinutes) return;
  if (event.dataTransfer) event.dataTransfer.dropEffect = props.movingId ? "move" : "copy";
  hoverSlot.value = slotAt(event, day);
}

function dropCard(event: DragEvent, day: number) {
  if (!props.dropMinutes) return;
  emit("dropOnSlot", slotAt(event, day));
  hoverSlot.value = null;
}

function pointToSlot(event: MouseEvent, day: number) {
  if (props.pickMinutes) hoverSlot.value = slotAt(event, day);
}

function pickSlot(event: MouseEvent, day: number) {
  if (props.pickMinutes) emit("dropOnSlot", slotAt(event, day));
}

async function navigatePlacement(event: KeyboardEvent) {
  if (!props.pickMinutes || event.target !== scroller.value) return;
  const slot = hoverSlot.value ?? firstSlot;
  const offset = placementOffsets[event.key];
  if (offset) {
    event.preventDefault();
    const day = Math.min(weekDays.length - 1, Math.max(0, slot.day + offset.day));
    const start = Math.min(scheduleEnd - .5, Math.max(scheduleStart, slot.start + offset.time));
    const target = props.movingId && props.allowSwap && props.entries.find((entry) =>
      entry.id !== props.movingId && entry.day === day && entry.start <= start && entry.end > start,
    );
    hoverSlot.value = { day, start, swapId: target ? target.id : undefined };
    await nextTick();
    preview.value?.scrollIntoView({ block: "nearest", inline: "nearest" });
  } else if (event.key === "Enter" || event.key === " ") {
    event.preventDefault();
    emit("dropOnSlot", slot);
  } else if (event.key === "Escape") {
    event.preventDefault();
    event.stopPropagation();
    emit("cancelPick");
  }
}
</script>

<template>
  <div ref="scroller" class="week-scroll" role="region" aria-label="Monday to Sunday timetable" :aria-describedby="pickMinutes ? 'week-placement-instructions' : undefined" tabindex="0" @keydown="navigatePlacement">
    <span v-if="pickMinutes" id="week-placement-instructions" class="visually-hidden">Use arrow keys to choose a start time. Press Enter to place or Escape to cancel.</span>
    <span v-if="pickMinutes && hoverSlot" class="visually-hidden" aria-live="polite">{{ weekDays[hoverSlot.day] }} {{ timeLabel(swapTarget?.start ?? hoverSlot.start) }}. {{ issue || (swapTarget ? `Swap with ${swapTarget.subject}` : "Available") }}</span>
    <div class="week-grid">
      <div class="week-corner">Time</div>
      <div v-for="(day, index) in weekDays" :key="day" class="week-day" :style="{ gridColumn: index + 2 }">
        <span class="visually-hidden">{{ day }}</span>
        <span aria-hidden="true">{{ day.slice(0, 3) }}</span>
        <time v-if="dates" :datetime="dates[index].toISOString().slice(0, 10)">{{ showMonth ? dayMonth.format(dates[index]) : dates[index].getUTCDate() }}</time>
      </div>
      <div
        v-for="(_, index) in weekDays"
        :key="index"
        class="week-column"
        :class="{ weekend: index > 4 }"
        :style="{ gridColumn: index + 2 }"
        aria-hidden="true"
      ></div>
      <span
        v-for="hour in hours"
        :key="hour"
        class="week-hour"
        :style="{ gridRow: gridRow(hour) }"
      >{{ timeLabel(hour) }}</span>
      <button
        v-for="entry in entries"
        :key="entry.id"
        type="button"
        class="schedule-block"
        :class="{ 'external-source': usesExternalSource(entry), 'with-location': showRooms, 'room-reference': showRoomReferences && entry.source !== 'partner' }"
        :data-schedule-state="states?.get(entry.id)"
        :data-entry-id="entry.id"
        :draggable="canMove?.(entry) ?? false"
        :aria-hidden="entry.id === retainedDragId || undefined"
        :tabindex="entry.id === retainedDragId ? -1 : undefined"
        :aria-keyshortcuts="keyboardMove && canMove?.(entry) ? 'Space' : undefined"
        :aria-label="`${entry.label}, ${entry.subject}, ${weekDays[entry.day]} ${timeRange(entry)}, ${entry.roomLabel ?? roomName(entry.roomId)}${states?.has(entry.id) ? ', ' + states.get(entry.id) : ''}${showRoomReferences && entry.source !== 'partner' ? ', Room editor booking' : ''}`"
        :aria-pressed="activeId === entry.id"
        :style="entry.id === retainedDragId ? { ...blockPosition(entry), opacity: 0, pointerEvents: 'none' } : blockPosition(entry)"
        @click="emit('select', entry, $event)"
        @keydown.space="startEntryPick(entry, $event)"
        @dragstart="startEntryDrag(entry, $event)"
        @dragend="emit('dragEntry', null)"
      >
        <strong>{{ entry.label }}</strong>
        <span v-if="states?.has(entry.id)" class="schedule-state">{{ states.get(entry.id) }}</span>
        <span v-else-if="showRooms" class="schedule-room">{{ entry.roomLabel ?? roomName(entry.roomId) }}</span>
        <span v-else>{{ timeLabel(entry.start) }}</span>
      </button>
      <template v-if="placementMinutes">
        <div
          v-for="(day, index) in weekDays"
          :key="day"
          class="week-drop-column"
          :style="{ gridColumn: index + 2 }"
          aria-hidden="true"
          @pointermove="pointToSlot($event, index)"
          @click="pickSlot($event, index)"
          @dragover.prevent="trackDrop($event, index)"
          @dragleave="hoverSlot = null"
          @drop.prevent="dropCard($event, index)"
        ></div>
        <div
          v-if="hoverSlot"
          ref="preview"
          class="week-drop-preview"
          :class="{ 'external-source': externalDrop, 'week-slot-blocked': issue }"
          :style="{
            gridColumn: hoverSlot.day + 2,
            gridRow: `${gridRow(swapTarget?.start ?? hoverSlot.start)} / ${Math.min(gridRow(swapTarget?.start ?? hoverSlot.start) + placementMinutes / 30, gridRow(scheduleEnd))}`,
          }"
          aria-hidden="true"
        >{{ issue ? "Blocked" : swapTarget ? "Swap" : timeLabel(hoverSlot.start) }}</div>
      </template>
    </div>
    <div class="week-end">{{ timeLabel(scheduleEnd) }}</div>
  </div>
</template>

<style scoped src="../../css/schedule-week-grid.css"></style>
