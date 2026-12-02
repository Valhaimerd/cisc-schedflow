<script setup lang="ts">
import { useScheduleFaculty } from "./schedule-directory";
import { computed, nextTick, onBeforeUnmount, shallowRef, useTemplateRef, watch } from "vue";
import { rooms } from "../../../lib/rooms";
import PremadeCardLibrary from "./PremadeCardLibrary.vue";
import ScheduleLock from "./ScheduleLock.vue";
import ScheduleScopeSwitch from "./ScheduleScopeSwitch.vue";
import ScheduleWeekGrid from "./ScheduleWeekGrid.vue";
import AssessmentWeekControls from "./AssessmentWeekControls.vue";
import type { TermDateBounds } from "./academic-terms";
import ExamProctorField from "./ExamProctorField.vue";
import { studentCount } from "./card-builder-catalog";
import { assessmentExternalVenue, examProctorAllowed, examProctorNames, examResourceNames, isCiscExamVenue } from "./exam-card-rules";
import { isMappedRoom } from "./class-schedule/external-resources";
import { blockStates, bookingDetails, describeConflict, describePlacementConflicts, entryVenue, matchesSection, sameResource, scheduleConflicts } from "./class-schedule/external-schedule";
import { clickedScheduleBackground, useScheduleMove, type PlacementIssue } from "./use-schedule-move";
import { placementShapeIssue, roomEntryForCard } from "./schedule-placement";
import {
  assessmentDate, assessmentDateLabel, assessmentWeekDates, duration, mondayOf, scheduleRoomName, scheduleStarts, shiftDate, timeLabel, timeRange, totalMinutes, weekDays,
  type CardSelection, type EditorScheduleScope, type EditorTimetableView, type PreviewCard, type PreviewEntry, type ScheduleDrop, type ScheduledEntry, type ScheduleSlot, type TimetableMode,
} from "./preview-schedule";

const scheduleFaculty = useScheduleFaculty();
const ciscFacultyNames = computed(() => scheduleFaculty.value.map(({ name }) => name));
const props = defineProps<{
  mode: TimetableMode;
  view: EditorTimetableView;
  target: string;
  floorLabels: string[];
  classSections: string[];
  cards: PreviewCard[];
  termEntries: ScheduledEntry[];
  term: number;
  termLabel: string;
  locked: boolean;
  externalSourcesLocked: boolean;
  externalSourceCardIds: ReadonlySet<string>;
  lockedCardIds: ReadonlySet<string>;
  duplicateCardIds: ReadonlySet<string>;
  termClosed: boolean;
  reviewPending?: boolean;
  examWeek: string;
  examDateBounds: TermDateBounds;
  calendar?: TermDateBounds & { confirmed: boolean };
  assessmentEligibilityIssue: (card: PreviewCard) => string;
  saveProctor: (term: number, entry: ScheduledEntry, card: PreviewCard) => string | Promise<string>;
  updateEntries: (entries: ScheduledEntry[]) => string;
}>();
const activeRoomId = defineModel<string>("roomId", { required: true });
const selection = shallowRef<CardSelection | null>(null);
const emit = defineEmits<{
  toggleLock: []; updateExamWeek: [week: string];
  toggleExternalLock: [];
  viewTimetable: [view: EditorTimetableView, target?: string];
  changeScope: [scope: EditorScheduleScope];
  saveCard: [card: PreviewCard];
}>();

const sections = [
  { id: "cards", label: "Cards" },
  { id: "schedule", label: "Schedule" },
  { id: "rooms", label: "Rooms" },
  { id: "details", label: "Details" },
] as const;
type Section = typeof sections[number]["id"];

const detailTitle = useTemplateRef<HTMLHeadingElement>("detailTitle");
const scheduleTitle = useTemplateRef<HTMLHeadingElement>("scheduleTitle");
const weekGrid = useTemplateRef<InstanceType<typeof ScheduleWeekGrid>>("weekGrid");
const activeSection = shallowRef<Section>(props.view === "room" ? "schedule" : "cards");
const isRoomView = computed(() => props.view === "room");
const directoryQuery = shallowRef("");
const venueFilter = shallowRef("");
const roomQuery = shallowRef("");
const roomLocation = shallowRef("");
const draggedCard = shallowRef<CardSelection | null>(null);
const pickedCard = shallowRef<CardSelection | null>(null);
const placementError = shallowRef<PlacementIssue | undefined>();
const proctorError = shallowRef("");
const externalEntryId = shallowRef("");
let pickTrigger: HTMLButtonElement | undefined;
let hoveredRoom = "";
let roomHoverTimer: ReturnType<typeof setTimeout> | undefined;

const room = computed(() => rooms.find(({ id }) => id === activeRoomId.value));
const hasTimetableWeek = computed(() => props.mode !== "exam" || !!props.examWeek);
const examDates = computed(() => props.mode === "exam" && props.examWeek ? assessmentWeekDates(props.examWeek) : undefined);
const proctors = computed(() => examProctorNames([...props.termEntries, ...props.cards], ciscFacultyNames.value));
const roomName = computed(() => displayRoomName(activeRoomId.value));
const canPlaceInView = computed(() => !props.locked && hasTimetableWeek.value && isRoomView.value
  && room.value !== undefined);
const moves = useScheduleMove({
  entries: () => props.termEntries,
  canMove,
  validate: placementProblem,
  update: (entries) => props.updateEntries(entries),
});
const { moving, dragMinutes: movingDragMinutes, pickMinutes: movingPickMinutes } = moves;
const timetableTitle = computed(() => isRoomView.value ? roomName.value : timetableTarget.value || timetableContext.value);
const timetableContext = computed(() => {
  if (props.view === "faculty") return "Faculty timetable";
  if (props.view === "section") return "Section timetable";
  return room.value ? props.floorLabels[room.value.floor] : "Other buildings";
});
const modeEntries = computed(() => props.termEntries.filter(({ mode }) => mode === props.mode));
const scheduleEntries = computed(() => modeEntries.value.filter((entry) => {
  if (entry.mode === "exam" && mondayOf(assessmentDate(entry)) !== props.examWeek) return false;
  return isRoomView.value ? entry.roomId === activeRoomId.value : matchesTimetable(entry);
}));
const referenceRooms = computed(() => rooms.filter(({ id }) => scheduleEntries.value.some(({ roomId }) => roomId === id)));
const hasOffMapBookings = computed(() => scheduleEntries.value.some(({ roomId }) => !isMappedRoom(roomId)));
const viewEntries = computed(() => scheduleEntries.value.filter(({ roomId }) => {
  if (isRoomView.value || !venueFilter.value) return true;
  return venueFilter.value === "external" ? !isMappedRoom(roomId) : roomId === venueFilter.value;
}));
const movingAcrossRooms = computed(() => isRoomView.value
  && !!moving.value && moving.value.roomId !== activeRoomId.value);
// Keep the native drag source mounted until the drag ends.
const retainedDrag = computed(() => movingAcrossRooms.value && movingDragMinutes.value ? moving.value : undefined);
const gridEntries = computed(() => retainedDrag.value ? [...viewEntries.value, retainedDrag.value] : viewEntries.value);
const modeCards = computed(() => props.cards.filter(({ mode, standardTemplate }) => mode === props.mode && !standardTemplate));
const libraryCards = computed(() => {
  if (!isRoomView.value) {
    const matchingBookings = new Set(modeEntries.value.filter(matchesTimetable).map(({ cardId }) => cardId));
    return modeCards.value.filter((card) => matchesTimetable(card) || matchingBookings.has(card.id));
  }
  return modeCards.value.filter((card) => !card.externalVenue && (!card.roomId || card.roomId === activeRoomId.value)
    && (card.mode !== "exam" || !assessmentExternalVenue(card)));
});
const resources = computed(() => [...modeCards.value, ...modeEntries.value]);
const directoryLabel = computed(() => props.view === "faculty" ? "Faculty" : "Sections");
const directory = computed(() => props.view === "faculty"
  ? examResourceNames(resources.value.flatMap(({ instructor, proctor }) => [instructor, proctor ?? ""]))
  : examResourceNames([...props.classSections, ...resources.value.flatMap(({ section, lab }) => [section, lab?.baseSection ?? ""])]));
const timetableTarget = computed(() => isRoomView.value ? "" : directory.value.find((name) => sameResource(name, props.target)) ?? directory.value[0] ?? "");
const shownDirectory = computed(() => directory.value.filter((name) => name.toLowerCase().includes(directoryQuery.value.trim().toLowerCase())));
const externalEntries = computed(() => props.termEntries.filter((entry) => entry.mode === props.mode && entry.externalStatus));
const states = computed(() => blockStates(props.termEntries));
const activeExternalEntry = computed(() => externalEntries.value.find(({ id }) => id === externalEntryId.value));
const roomDirectory = computed(() => props.floorLabels.map((label, floor) => ({
  id: String(floor),
  label,
  rooms: rooms.filter((room) => room.floor === floor),
})));
const roomGroups = computed(() => {
  const query = roomQuery.value.trim().toLowerCase();
  return roomDirectory.value
    .filter((group) => !roomLocation.value || group.id === roomLocation.value)
    .map((group) => ({ ...group, rooms: group.rooms.filter(({ name }) => name.toLowerCase().includes(query)) }))
    .filter((group) => group.rooms.length);
});
const activeCard = computed(() => modeCards.value.find(({ id }) => id === selection.value?.cardId));
const activePart = computed(() => activeCard.value ? selection.value?.part ?? null : null);
const placements = computed(() => props.termEntries.filter(({ cardId }) => cardId === activeCard.value?.id));
const highlightedEntry = computed(() => activeExternalEntry.value?.id ?? placements.value.find(({ part }) => part === (activePart.value ?? 0))?.id ?? null);
const canPlaceSelection = computed(() => activeCard.value
  && !props.duplicateCardIds.has(activeCard.value.id)
  && (activeCard.value.parts.length === 1 || activePart.value !== null)
  && !highlightedEntry.value);
const draggedMinutes = computed(() => modeCards.value.find(({ id }) => id === draggedCard.value?.cardId)
  ?.parts[draggedCard.value?.part ?? 0]);
const pickedMinutes = computed(() => pickedCard.value === selection.value && canPlaceSelection.value && canPlaceInView.value
  && !cardLocked(pickedCard.value?.cardId)
  ? activeCard.value?.parts[activePart.value ?? 0]
  : undefined);
const pickKey = computed(() => {
  const id = moving.value?.id ?? (pickedCard.value ? `${pickedCard.value.cardId}:${pickedCard.value.part ?? 0}` : "");
  return id ? `${id}:${activeRoomId.value}` : undefined;
});
const externalDrop = computed(() => {
  const cardId = moving.value?.cardId ?? (draggedCard.value ?? pickedCard.value)?.cardId;
  return !!cardId && props.externalSourceCardIds.has(cardId);
});

onBeforeUnmount(cancelRoomHover);

watch(() => props.examWeek, () => { placementError.value = undefined; });

watch([() => props.view, timetableTarget], ([view], [previousView]) => {
  cancelRoomHover();
  moves.cancel();
  pickedCard.value = null;
  draggedCard.value = null;
  externalEntryId.value = "";
  placementError.value = undefined;
  proctorError.value = "";
  venueFilter.value = "";
  if (view !== previousView) {
    directoryQuery.value = "";
    activeSection.value = isRoomView.value ? "schedule" : "cards";
  }
  if (selection.value && !libraryCards.value.some(({ id }) => id === selection.value?.cardId)) selection.value = null;
});

watch([referenceRooms, hasOffMapBookings], ([bookedRooms, hasExternal]) => {
  const filter = venueFilter.value;
  if (filter && !(filter === "external" ? hasExternal : bookedRooms.some(({ id }) => id === filter))) venueFilter.value = "";
});

watch(selection, (card) => {
  if (card) externalEntryId.value = "";
  if (card !== pickedCard.value) pickedCard.value = null;
});

watch([() => props.locked, () => props.externalSourcesLocked], ([locked, sourcesLocked]) => {
  if (!locked && !sourcesLocked) return;
  cancelRoomHover();
  pickedCard.value = null;
  draggedCard.value = null;
  moves.cancel();
});

function cardLocked(id: string | undefined) {
  return id !== undefined && props.lockedCardIds.has(id);
}

function canMove(entry: PreviewEntry) {
  return isRoomView.value && !props.locked && !cardLocked(entry.cardId) && entry.mode === props.mode
    && (entry.source !== "partner" || isManagedRoomBooking(entry))
    && isCiscExamVenue(entry.roomId);
}

function matchesTimetable(item: PreviewEntry | PreviewCard) {
  if (props.view === "section") return matchesSection(item, timetableTarget.value);
  return sameResource(item.instructor, timetableTarget.value)
    || (props.mode === "exam" && sameResource(item.proctor ?? "", timetableTarget.value));
}

function isManagedRoomBooking(entry: PreviewEntry) {
  const card = modeCards.value.find(({ id }) => id === entry.cardId);
  return entry.mode === "schedule" && isMappedRoom(entry.roomId) && !!card?.components && !card.externalVenue
    && (!card.roomId || card.roomId === entry.roomId);
}

function displayRoomName(id: string) {
  return externalEntries.value.find(({ roomId }) => roomId === id)?.roomLabel
    ?? scheduleRoomName(id);
}

function externalConflicts(entry: ScheduledEntry) {
  return scheduleConflicts(entry, externalEntries.value);
}

function inspectPlacement(entry: PreviewEntry) {
  const scheduled = props.termEntries.find(({ id }) => id === entry.id);
  if (scheduled?.externalStatus) {
    selection.value = null;
    externalEntryId.value = entry.id;
    void showDetails();
    return;
  }
  const card = modeCards.value.find(({ id }) => id === scheduled?.cardId);
  if (!scheduled || !card) return;
  selection.value = { cardId: card.id, part: card.parts.length > 1 ? scheduled.part : null };
  void showDetails();
}

function deselectOnBackground(event: MouseEvent) {
  if (!clickedScheduleBackground(event)) return;
  selection.value = null;
  externalEntryId.value = "";
  pickedCard.value = null;
  placementError.value = undefined;
  proctorError.value = "";
  moves.cancel();
}

async function showDetails() {
  moves.cancel();
  pickedCard.value = null;
  placementError.value = undefined;
  proctorError.value = "";
  activeSection.value = "details";
  await nextTick();
  detailTitle.value?.focus({ preventScroll: true });
}

function selectLibraryCard(trigger?: HTMLButtonElement) {
  moves.cancel();
  externalEntryId.value = "";
  if (!trigger || !selection.value || !canPlaceSelection.value || !canPlaceInView.value || cardLocked(selection.value.cardId)) {
    void showDetails();
    return;
  }
  pickTrigger = trigger;
  pickedCard.value = selection.value;
  placementError.value = undefined;
  activeSection.value = "schedule";
}

async function cancelPick() {
  const fromBooking = !!movingPickMinutes.value;
  moves.cancel();
  pickedCard.value = null;
  placementError.value = undefined;
  activeSection.value = fromBooking ? "details" : "cards";
  await nextTick();
  pickTrigger?.focus({ preventScroll: true });
}

function startDrag(card: CardSelection | null) {
  if (card) {
    pickedCard.value = null;
    moves.cancel();
    if (props.mode === "schedule") selection.value = card;
  } else {
    cancelRoomHover();
  }
  draggedCard.value = card;
}

function dragBooking(entry: PreviewEntry | null) {
  if (entry) {
    pickedCard.value = null;
    draggedCard.value = null;
  } else {
    cancelRoomHover();
  }
  moves.drag(entry);
}

function pickBooking(entry: PreviewEntry, trigger: HTMLButtonElement) {
  pickedCard.value = null;
  pickTrigger = trigger;
  moves.pick(entry);
  activeSection.value = "schedule";
}

function unplaceBooking(event: DragEvent) {
  const result = moves.unplace(event);
  if (result) placementError.value = result.issue;
}

function selectRoom(id: string, dragging = false) {
  const pending = moving.value ?? draggedCard.value ?? pickedCard.value;
  if (pending && canCarryToRoom(pending.cardId, id)) {
    activeRoomId.value = id;
    activeSection.value = "schedule";
    placementError.value = undefined;
    return;
  }
  if (dragging) return;
  activeRoomId.value = id;
  void openTimetable("room");
}

function canCarryToRoom(cardId: string, roomId: string) {
  if (props.locked || cardLocked(cardId) || props.duplicateCardIds.has(cardId) || !isMappedRoom(roomId)) return false;
  const card = modeCards.value.find(({ id }) => id === cardId);
  return !!card && !card.externalVenue && !assessmentExternalVenue(card) && (!card.roomId || card.roomId === roomId);
}

function cancelRoomHover() {
  clearTimeout(roomHoverTimer);
  hoveredRoom = "";
}

function hoverRoom(event: DragEvent, id: string) {
  const pending = draggedCard.value ?? (movingDragMinutes.value ? moving.value : undefined);
  if (!pending) return;
  event.stopPropagation();
  if (!canCarryToRoom(pending.cardId, id)) return;
  event.preventDefault();
  if (event.dataTransfer) event.dataTransfer.dropEffect = movingDragMinutes.value ? "move" : "copy";
  if (activeRoomId.value === id || hoveredRoom === id) return;
  cancelRoomHover();
  hoveredRoom = id;
  roomHoverTimer = setTimeout(() => selectRoom(id, true), 350);
}

function dropOnRoom(event: DragEvent) {
  event.preventDefault();
  event.stopPropagation();
  cancelRoomHover();
}

async function openTimetable(view: EditorTimetableView, target?: string) {
  moves.cancel();
  emit("viewTimetable", view, target);
  pickedCard.value = null;
  externalEntryId.value = "";
  if (props.mode === "exam") selection.value = null;
  placementError.value = undefined;
  await nextTick();
  activeSection.value = "schedule";
  await nextTick();
  scheduleTitle.value?.focus({ preventScroll: true });
}

function selectTimetableTarget(name: string) {
  emit("viewTimetable", props.view, name);
  filterVenue("");
}

function showResourceTimetable(view: "faculty" | "section", name: string) {
  void openTimetable(view, name);
}

function filterVenue(id: string) {
  moves.cancel();
  venueFilter.value = id;
  showSchedule();
}

function showSchedule() {
  const previousFocus = document.activeElement;
  activeSection.value = "schedule";
  void nextTick(() => {
    if (!previousFocus?.getClientRects().length) scheduleTitle.value?.focus({ preventScroll: true });
  });
}

function showConflictingSection() {
  if (placementError.value?.section) showResourceTimetable("section", placementError.value.section);
}

function makePlacement(cardSelection: CardSelection, slot: ScheduleSlot): ScheduledEntry | undefined {
  const card = modeCards.value.find(({ id }) => id === cardSelection.cardId);
  const part = cardSelection.part ?? 0;
  if (!canPlaceInView.value || !card || !scheduleStarts.includes(slot.start) || !weekDays[slot.day]) return;
  if (!canCarryToRoom(card.id, activeRoomId.value)) return;
  return roomEntryForCard(card, part, slot, activeRoomId.value);
}

function placementProblem(entry: ScheduledEntry, entries: readonly ScheduledEntry[] = props.termEntries): PlacementIssue | undefined {
  const card = modeCards.value.find(({ id }) => id === entry.cardId);
  const problem = placementShapeIssue(entry, card, props.term, props.calendar);
  if (problem) return { message: problem };
  if (card?.externalVenue && card.externalVenue.id !== entry.roomId) return { message: `Place this card at ${card.externalVenue.name}.` };
  if (card?.roomId && card.roomId !== entry.roomId) return { message: `Place this card in ${scheduleRoomName(card.roomId)}.` };
  if (card?.mode === "exam") {
    const eligibility = props.assessmentEligibilityIssue(card);
    if (eligibility) return { message: eligibility };
    if (!isCiscExamVenue(entry.roomId) || assessmentExternalVenue(card)) {
      return { message: "Use External Schedule for off-map assessments." };
    }
    if (!examProctorAllowed(entry.roomId, entry.proctor ?? "", ciscFacultyNames.value)) return { message: "Choose a CISC proctor for this room." };
  }
  const existing = entries.find(({ cardId, part }) => cardId === entry.cardId && part === entry.part);
  if (existing) {
    return { message: `This card or piece already has a placement. ${bookingDetails(existing)}.` };
  }

  const conflicts = scheduleConflicts(entry, entries);
  if (conflicts.length) {
    return { message: describePlacementConflicts(conflicts), section: conflicts.find(({ resource }) => resource === "section")?.entry.section };
  }
}

function onExamDate(slot: ScheduleDrop): ScheduleDrop {
  return props.mode === "exam" ? { ...slot, date: shiftDate(props.examWeek, slot.day) } : slot;
}

async function assignProctor(entry: ScheduledEntry, value: string) {
  if (!isRoomView.value || props.locked || cardLocked(entry.cardId) || entry.mode !== "exam" || !examProctorAllowed(entry.roomId, value, ciscFacultyNames.value)) return;
  const proctor = proctors.value.find((name) => sameResource(name, value)) ?? value;
  const card = modeCards.value.find(({ id }) => id === entry.cardId);
  const updated = { ...entry, proctor };
  const conflict = scheduleConflicts(updated, props.termEntries).find(({ resource, label }) => resource === "proctor" && sameResource(label, proctor));
  proctorError.value = conflict ? `Proctor already assigned. ${describeConflict(conflict)}.` : "";
  if (conflict) return;
  if (card) {
    const assessmentCatalogFields = sameResource(card.proctor ?? "", proctor)
      ? card.assessmentCatalogFields : card.assessmentCatalogFields?.filter((field) => field !== "proctor");
    proctorError.value = await props.saveProctor(props.term, updated, { ...card, proctor, assessmentCatalogFields });
  }
}

function placementCandidate(slot: ScheduleSlot) {
  const cardSelection = draggedCard.value ?? (pickedMinutes.value ? pickedCard.value : null);
  const entry = cardSelection && makePlacement(cardSelection, slot);
  return cardSelection && entry ? { cardSelection, entry } : undefined;
}

function slotIssue(target: ScheduleDrop) {
  const slot = onExamDate(target);
  if (moving.value) return moves.issueAt(moveTarget(slot));
  const candidate = placementCandidate(slot);
  return candidate ? placementProblem(candidate.entry)?.message ?? "" : "";
}

function moveTarget(slot: ScheduleDrop): ScheduleDrop {
  return movingAcrossRooms.value && room.value ? { ...slot, swapId: undefined, venue: room.value } : slot;
}

function dropCard(target: ScheduleDrop) {
  if (!canPlaceInView.value) return;
  const slot = onExamDate(target);
  if (moving.value) {
    placementError.value = moves.place(moveTarget(slot))?.issue;
    return;
  }
  const candidate = placementCandidate(slot);
  draggedCard.value = null;
  if (!candidate) return;
  placementError.value = placementProblem(candidate.entry);
  if (placementError.value) return;

  const message = props.updateEntries([...props.termEntries, candidate.entry]);
  if (message) {
    placementError.value = { message };
    return;
  }
  pickedCard.value = null;
  selection.value = candidate.cardSelection;
}

async function locatePlacement(entry: ScheduledEntry) {
  if (entry.mode === "exam") emit("updateExamWeek", mondayOf(assessmentDate(entry)));
  if (!isMappedRoom(entry.roomId)) {
    filterVenue("external");
    await nextTick();
    weekGrid.value?.focusEntry(entry.id);
    return;
  }
  roomQuery.value = "";
  roomLocation.value = "";
  activeRoomId.value = entry.roomId;
  await openTimetable("room");
  const card = modeCards.value.find(({ id }) => id === entry.cardId);
  if (card) selection.value = { cardId: card.id, part: card.parts.length > 1 ? entry.part : null };
  await nextTick();
  weekGrid.value?.focusEntry(entry.id);
}

defineExpose({ locatePlacement });
</script>

<template>
  <div
    class="room-editor"
    @dragover="moves.allowUnplace"
    @drop="unplaceBooking"
  >
    <div class="editor-navigation" role="group" aria-label="Editor panels">
      <button
        v-for="section in sections"
        :key="section.id"
        type="button"
        :aria-pressed="activeSection === section.id"
        @click="activeSection = section.id"
      >{{ section.id === 'cards' && !isRoomView ? directoryLabel : section.label }}</button>
    </div>

    <div class="editor-workspace" @click="deselectOnBackground">
      <div class="editor-cards" :class="{ 'compact-active': activeSection === 'cards', 'editor-cards-with-directory': !isRoomView }">
        <section v-if="!isRoomView" :key="view" class="editor-pane room-picker compact-active" aria-labelledby="editor-directory">
          <h3 id="editor-directory">{{ directoryLabel }}</h3>
          <input v-model="directoryQuery" type="search" :aria-label="`Search ${directoryLabel.toLowerCase()}`" placeholder="Search" />
          <div class="room-results room-group">
            <button v-for="name in shownDirectory" :key="name" type="button" :aria-pressed="timetableTarget === name" @click="selectTimetableTarget(name)">{{ name }}</button>
            <p v-if="!shownDirectory.length">{{ directory.length ? 'No matches.' : 'No entries for this term.' }}</p>
          </div>
        </section>
        <PremadeCardLibrary
          v-model:selection="selection"
          class="editor-pane compact-active"
          :mode="mode"
          :cards="libraryCards"
          :term-entries="termEntries"
          :placement-enabled="canPlaceInView"
          :read-only="!isRoomView"
          :internal="isRoomView"
          :external-source-card-ids="externalSourceCardIds"
          :locked-card-ids="lockedCardIds"
          :duplicate-card-ids="duplicateCardIds"
          @save-card="emit('saveCard', $event)"
          @inspect="selectLibraryCard"
          @drag-card="startDrag"
        />
      </div>

      <section
        class="editor-pane editor-calendar"
        :class="{ 'compact-active': activeSection === 'schedule' }"
        aria-labelledby="editor-room-title"
      >
        <header>
          <div class="editor-context-row">
            <p>{{ timetableContext }} · {{ termLabel }}</p>
            <AssessmentWeekControls v-if="mode === 'exam'" :model-value="examWeek" :bounds="examDateBounds"
              @update:model-value="emit('updateExamWeek', $event)" />
            <ScheduleLock v-if="isRoomView" :locked="locked" :external-sources-locked="externalSourcesLocked" :term-closed="termClosed" :review-pending="reviewPending"
              @toggle="emit('toggleLock')" @toggle-external="emit('toggleExternalLock')" />
          </div>
          <div class="editor-title-row">
            <h3 id="editor-room-title" ref="scheduleTitle" class="editor-timetable-title" tabindex="-1">{{ timetableTitle }}</h3>
            <ScheduleScopeSwitch :scope="view" @change-scope="emit('changeScope', $event)" />
          </div>
          <p v-if="!hasTimetableWeek && isRoomView" class="editor-empty">Choose an exam week to schedule assessments.</p>
          <p v-else-if="!hasTimetableWeek" class="editor-empty">Choose an exam week to view assessments.</p>
          <p v-else-if="!viewEntries.length" class="editor-empty">
            {{ isRoomView ? "No sample entries for this room." : "No bookings for this timetable." }}
          </p>
          <p class="placement-error" role="status">{{ placementError?.message }}</p>
          <button
            v-if="placementError?.section"
            type="button"
            class="show-conflict"
            @click="showConflictingSection"
          >View section schedule</button>
        </header>
        <ScheduleWeekGrid
          ref="weekGrid"
          :motion-key="[mode, view, timetableTitle, venueFilter, examWeek].join(':')"
          :dates="examDates"
          :show-month="mode === 'exam'"
          :entries="gridEntries"
          :active-id="highlightedEntry"
          :states="states"
          :external-source-card-ids="externalSourceCardIds"
          :external-drop="externalDrop"
          :room-name="displayRoomName"
          :drop-minutes="canPlaceInView ? movingDragMinutes ?? draggedMinutes : undefined"
          :pick-minutes="canPlaceInView ? movingPickMinutes ?? pickedMinutes : undefined"
          :pick-key="pickKey"
          :can-move="canMove"
          :keyboard-move="isRoomView && mode === 'schedule'"
          :moving-id="moving?.id"
          :retained-drag-id="retainedDrag?.id"
          :allow-swap="!movingAcrossRooms"
          :slot-issue="slotIssue"
          :show-rooms="!isRoomView"
          @select="inspectPlacement"
          @drop-on-slot="dropCard"
          @drag-entry="dragBooking"
          @pick-entry="pickBooking"
          @cancel-pick="cancelPick"
        />
      </section>

      <div class="editor-sidebar">
        <section v-if="isRoomView" class="editor-pane room-picker" :class="{ 'compact-active': activeSection === 'rooms' }" aria-labelledby="editor-rooms">
          <h3 id="editor-rooms">Rooms</h3>
          <div class="room-picker-filters">
            <input v-model="roomQuery" type="search" aria-label="Search rooms" placeholder="Search" />
            <select v-model="roomLocation" aria-label="Filter rooms by location">
              <option value="">All locations</option>
              <option v-for="group in roomDirectory" :key="group.id" :value="group.id">{{ group.label }}</option>
            </select>
          </div>
          <div class="room-results">
            <p v-if="!roomGroups.length">No rooms match your search.</p>
            <div v-for="group in roomGroups" :key="group.id" class="room-group">
              <h4>{{ group.label }}</h4>
              <button
                v-for="item in group.rooms"
                :key="item.id"
                type="button"
                :aria-pressed="activeRoomId === item.id"
                @click="selectRoom(item.id)"
                @dragenter="hoverRoom($event, item.id)"
                @dragover="hoverRoom($event, item.id)"
                @dragleave="cancelRoomHover"
                @drop="dropOnRoom"
              >{{ item.name }}</button>
            </div>
          </div>
        </section>
        <section v-else class="editor-pane room-picker" :class="{ 'compact-active': activeSection === 'rooms' }" aria-label="Filter by venue">
          <h3>Rooms</h3>
          <div class="room-results room-group">
            <button type="button" :aria-pressed="!venueFilter" @click="filterVenue('')">All venues</button>
            <button v-for="item in referenceRooms" :key="item.id" type="button" :aria-pressed="venueFilter === item.id" @click="filterVenue(item.id)">{{ item.name }}</button>
            <button type="button" :disabled="!hasOffMapBookings" :aria-pressed="venueFilter === 'external'" @click="filterVenue('external')">External</button>
          </div>
        </section>

        <section class="editor-pane editor-details" :class="{ 'compact-active': activeSection === 'details' }" aria-labelledby="editor-details">
          <h3 id="editor-details">Card details</h3>
          <template v-if="activeExternalEntry">
            <h4 ref="detailTitle" tabindex="-1">{{ activeExternalEntry.subject }}</h4>
            <dl>
              <div><dt>Venue</dt><dd>{{ entryVenue(activeExternalEntry) }}</dd></div>
              <div>
                <dt>Instructor</dt>
                <dd>
                  <button v-if="activeExternalEntry.instructor" type="button" class="detail-timetable-link" :aria-label="`View faculty schedule for ${activeExternalEntry.instructor}`" @click="showResourceTimetable('faculty', activeExternalEntry.instructor)">{{ activeExternalEntry.instructor }}</button>
                  <template v-else>Unknown</template>
                </dd>
              </div>
              <div>
                <dt>Section</dt>
                <dd>
                  <button v-if="activeExternalEntry.section" type="button" class="detail-timetable-link" :aria-label="`View section schedule for ${activeExternalEntry.section}`" @click="showResourceTimetable('section', activeExternalEntry.section)">{{ activeExternalEntry.section }}</button>
                  <template v-else>Unknown</template>
                </dd>
              </div>
              <div><dt>Time</dt><dd>{{ mode === 'exam' ? assessmentDateLabel(activeExternalEntry) : weekDays[activeExternalEntry.day] }} · {{ timeRange(activeExternalEntry) }}</dd></div>
              <div><dt>Status</dt><dd>{{ states.get(activeExternalEntry.id) }}</dd></div>
              <div v-if="mode === 'exam' && activeExternalEntry.proctor">
                <dt>Proctor</dt>
                <dd><button type="button" class="detail-timetable-link" :aria-label="`View proctor schedule for ${activeExternalEntry.proctor}`" @click="showResourceTimetable('faculty', activeExternalEntry.proctor)">{{ activeExternalEntry.proctor }}</button></dd>
              </div>
            </dl>
            <template v-if="isRoomView">
              <button v-if="mode === 'schedule' && isManagedRoomBooking(activeExternalEntry)" type="button" :disabled="!canMove(activeExternalEntry)" @click="pickBooking(activeExternalEntry, $event.currentTarget as HTMLButtonElement)">Move</button>
              <p v-else-if="mode === 'schedule'">Manage this booking in External Schedule.</p>
              <ExamProctorField v-else :room-id="activeExternalEntry.roomId" :names="proctors" :model-value="activeExternalEntry.proctor ?? ''" :disabled="locked || cardLocked(activeExternalEntry.cardId)" @update:model-value="assignProctor(activeExternalEntry, $event)" />
            </template>
          </template>
          <p v-else-if="!activeCard">Select a premade card or a block on the schedule.</p>
          <template v-else>
            <h4 ref="detailTitle" tabindex="-1">{{ activeCard.subject }}</h4>
            <p v-if="activePart !== null">
              Part {{ activePart + 1 }} of {{ activeCard.parts.length }} · {{ duration(activeCard.parts[activePart]) }}
            </p>
            <dl>
              <div>
                <dt>Instructor</dt>
                <dd>
                  <button v-if="activeCard.instructor" type="button" class="detail-timetable-link" :aria-label="`View faculty schedule for ${activeCard.instructor}`" @click="showResourceTimetable('faculty', activeCard.instructor)">{{ activeCard.instructor }}</button>
                  <template v-else>To confirm</template>
                </dd>
              </div>
              <div>
                <dt>Students</dt>
                <dd>
                  <button type="button" class="detail-timetable-link" :aria-label="`View section schedule for ${activeCard.section}`" @click="showResourceTimetable('section', activeCard.section)">{{ activeCard.section }}</button> · {{ studentCount(activeCard.students) }}
                </dd>
              </div>
              <div><dt>Duration</dt><dd>{{ duration(totalMinutes(activeCard)) }}</dd></div>
            </dl>
            <h4 class="placements-heading">Scheduled placements</h4>
            <ul v-if="placements.length" class="placements">
              <li v-for="entry in placements" :key="entry.id">
                <div>
                  <strong>{{ entryVenue(entry) }}</strong>
                  <span>{{ mode === 'exam' ? assessmentDateLabel(entry) : weekDays[entry.day] }} · {{ timeRange(entry) }}</span>
                  <span v-if="entry.source === 'partner'">Partner timetable</span>
                  <button v-if="mode === 'exam' && entry.proctor" type="button" class="detail-timetable-link" :aria-label="`View proctor schedule for ${entry.proctor}`" @click="showResourceTimetable('faculty', entry.proctor)">{{ entry.proctor }}</button>
                  <span v-if="states.has(entry.id)" class="editor-overlap">
                    <strong>{{ states.get(entry.id) }}</strong>
                    <span v-for="conflict in externalConflicts(entry)" :key="conflict.entry.id + conflict.resource">{{ describeConflict(conflict) }}</span>
                  </span>
                </div>
                <button
                  type="button"
                  :aria-label="`Locate placement in ${entryVenue(entry)} on ${weekDays[entry.day]} at ${timeLabel(entry.start)}`"
                  @click="locatePlacement(entry)"
                >Locate</button>
                <ExamProctorField v-if="isRoomView && mode === 'exam'" :room-id="entry.roomId" :names="proctors" :model-value="entry.proctor ?? ''" :disabled="locked || cardLocked(entry.cardId)" @update:model-value="assignProctor(entry, $event)" />
              </li>
            </ul>
            <p v-else>No scheduled placements</p>
            <template v-if="isRoomView">
              <p v-if="pickedMinutes || movingPickMinutes" class="placement-hint">Choose a slot on the timetable.</p>
              <p v-else-if="locked" class="placement-hint">{{ termClosed ? 'This term is locked.' : 'Unlock the schedule to make changes.' }}</p>
              <p v-else-if="cardLocked(activeCard.id)" class="placement-hint">External sources are locked.</p>
              <p v-else-if="canPlaceSelection && hasTimetableWeek && !canPlaceInView" class="placement-hint">Choose a CISC room to place this card.</p>
            </template>
          </template>
          <p v-if="proctorError" class="placement-error" role="status">{{ proctorError }}</p>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped src="../../css/room-editor.css"></style>
