<script setup lang="ts">
import { useScheduleFaculty } from "../schedule-directory";
import { computed, nextTick, shallowRef, useTemplateRef, watch } from "vue";
import { studentCount } from "../card-builder-catalog";
import AssessmentWeekControls from "../AssessmentWeekControls.vue";
import type { TermDateBounds } from "../academic-terms";
import PremadeCardLibrary from "../PremadeCardLibrary.vue";
import { assessmentExternalVenue, examResourceNames } from "../exam-card-rules";
import ScheduleLock from "../ScheduleLock.vue";
import ScheduleScopeSwitch from "../ScheduleScopeSwitch.vue";
import ScheduleWeekGrid from "../ScheduleWeekGrid.vue";
import { assessmentDate, assessmentDateLabel, assessmentWeekDates, duration, mondayOf, shiftDate, timeLabel, timeRange, totalMinutes, weekDays, type CardSelection, type EditorScheduleScope, type PreviewCard, type PreviewEntry, type ScheduleDrop, type ScheduledEntry, type TimetableMode } from "../preview-schedule";
import { clickedScheduleBackground, useScheduleMove } from "../use-schedule-move";
import { placementShapeIssue } from "../schedule-placement";
import { externalCardMatches, externalResourcesFor, isMappedRoom, resourceTypes, type ExternalResource, type ExternalResourceKey, type ResourceType } from "./external-resources";
import { blockStates, describeConflict, entryVenue, externalEntryForCard, externalPlacementIssue, resourceKey, scheduleConflicts, type ScheduleConflictContext } from "./external-schedule";
import { venueName } from "./fixtures";

const scheduleFaculty = useScheduleFaculty();
const props = defineProps<{
  mode: TimetableMode; examWeek: string; entries: ScheduledEntry[]; cards: PreviewCard[]; term: number; termLabel: string;
  classSections: string[];
  locked: boolean; externalSourcesLocked: boolean; lockedCardIds: ReadonlySet<string>; termClosed: boolean;
  externalSourceCardIds: ReadonlySet<string>;
  duplicateCardIds: ReadonlySet<string>;
  conflictContext: ScheduleConflictContext;
  examDateBounds: TermDateBounds;
  assessmentEligibilityIssue: (card: PreviewCard) => string;
  updateEntries: (entries: ScheduledEntry[]) => string;
}>();
const resource = defineModel<ExternalResourceKey | null>("resource", { required: true });
const emit = defineEmits<{
  changeScope: [scope: EditorScheduleScope];
  toggleLock: [];
  toggleExternalLock: [];
  updateExamWeek: [week: string];
  saveCard: [card: PreviewCard];
  openBuilder: [cardId: string];
}>();
const weekGrid = useTemplateRef<InstanceType<typeof ScheduleWeekGrid>>("weekGrid");
const filter = shallowRef<ResourceType | "all">("all");
const query = shallowRef("");
const selection = shallowRef<CardSelection | null>(null);
const draggedCard = shallowRef<CardSelection | null>(null);
const pickedCard = shallowRef<CardSelection | null>(null);
const inspecting = shallowRef("");
const locatedId = shallowRef("");
const feedback = shallowRef("");
let pickTrigger: HTMLButtonElement | undefined;

const moves = useScheduleMove({
  entries: () => props.entries,
  canMove,
  validate: (entry, entries) => {
    const message = placementIssue(entry, entries);
    return message ? { message } : undefined;
  },
  update: (entries) => props.updateEntries(entries),
});
const { moving, dragMinutes: movingDragMinutes, pickMinutes: movingPickMinutes } = moves;
const isExam = computed(() => props.mode === "exam");
const editingLocked = computed(() => props.locked || props.externalSourcesLocked);
const hasTimetableWeek = computed(() => !isExam.value || !!props.examWeek);
const dates = computed(() => isExam.value && props.examWeek ? assessmentWeekDates(props.examWeek) : undefined);
const offMapResources = computed(() => [...props.cards, ...props.entries.filter(({ mode, roomId }) => mode === props.mode && !isMappedRoom(roomId))]);
const resources = computed<ExternalResource[]>(() => isExam.value
  ? examResourceNames(offMapResources.value.flatMap(({ section, lab }) => [lab?.baseSection ?? section]))
    .map((name) => ({ kind: "section", id: resourceKey(name), name }))
  : externalResourcesFor(offMapResources.value, props.classSections, scheduleFaculty.value.map(({ name }) => name)));
const selected = computed(() => {
  const key = resource.value;
  return key ? resources.value.find(({ id, kind }) => id === key.id && kind === key.kind) : undefined;
});
const choices = computed(() => resources.value.filter(({ kind, name }) =>
  (filter.value === "all" || filter.value === kind) && resourceKey(name).includes(resourceKey(query.value)),
));
const locatedEntry = computed(() => locatedId.value ? props.entries.find(({ id }) => id === locatedId.value) : undefined);
const entries = computed(() => {
  const resource = selected.value;
  if (!resource && !locatedEntry.value) return [];
  return props.entries.filter((entry) => entry.mode === props.mode
    && (!isExam.value || mondayOf(assessmentDate(entry)) === props.examWeek)
    && (resource ? externalCardMatches(entry, resource) : entry.id === locatedId.value));
});
const scopedCards = computed(() => {
  const resource = selected.value;
  return props.cards.filter((card) => resource ? externalCardMatches(card, resource) : card.id === locatedEntry.value?.cardId);
});
const states = computed(() => blockStates(props.entries));
const activeEntry = computed(() => entries.value.find(({ id }) => id === inspecting.value));
const activeCard = computed(() => activeEntry.value?.source === "partner" ? scopedCards.value.find(({ id }) => id === activeEntry.value?.cardId) : undefined);
const activeConflicts = computed(() => activeEntry.value ? scheduleConflicts(activeEntry.value, props.entries, props.conflictContext) : []);
const selectedCard = computed(() => scopedCards.value.find(({ id }) => id === selection.value?.cardId));
const detailsItem = computed(() => selectedCard.value ?? activeEntry.value);
const placements = computed(() => selectedCard.value
  ? entries.value.filter(({ cardId }) => cardId === selectedCard.value?.id)
  : activeEntry.value ? [activeEntry.value] : []);
const dragMinutes = computed(() => availablePart(draggedCard.value)?.minutes);
const pickMinutes = computed(() => availablePart(pickedCard.value)?.minutes);

watch(selected, (item) => {
  if (item || !resource.value) return;
  resource.value = null;
  clearSelection();
}, { immediate: true });

watch(selection, (card) => {
  if (card !== pickedCard.value) pickedCard.value = null;
});

watch(() => props.examWeek, () => { if (isExam.value) clearSelection(); });

watch(editingLocked, (locked) => {
  if (locked) cancelPlacement();
});

function availablePart(choice: CardSelection | null) {
  if (!choice || editingLocked.value || props.lockedCardIds.has(choice.cardId)
    || props.duplicateCardIds.has(choice.cardId) || !hasTimetableWeek.value) return;
  const card = scopedCards.value.find(({ id }) => id === choice.cardId);
  if (!card || (card.parts.length > 1 && choice.part === null)) return;
  const part = choice.part ?? 0;
  if (props.entries.some(({ cardId, part: index }) => cardId === card.id && index === part)) return;
  return { card, part, minutes: card.parts[part] };
}

function cancelPlacement() {
  moves.cancel();
  draggedCard.value = null;
  pickedCard.value = null;
}

function clearSelection() {
  cancelPlacement();
  selection.value = null;
  inspecting.value = "";
  feedback.value = "";
}

function selectResource(item: ExternalResource) {
  if (item === selected.value) return;
  locatedId.value = "";
  resource.value = { kind: item.kind, id: item.id };
  clearSelection();
}

function selectLibraryCard(trigger?: HTMLButtonElement) {
  cancelPlacement();
  const choice = selection.value;
  inspecting.value = props.entries.find(({ cardId, part }) => cardId === choice?.cardId && part === (choice.part ?? 0))?.id ?? "";
  feedback.value = "";
  if (trigger && availablePart(choice)) {
    pickTrigger = trigger;
    pickedCard.value = choice;
  }
}

function dragLibraryCard(choice: CardSelection | null) {
  if (choice) {
    moves.cancel();
    pickedCard.value = null;
    feedback.value = "";
  }
  draggedCard.value = choice;
}

function datedSlot(slot: ScheduleDrop): ScheduleDrop {
  return isExam.value ? { ...slot, date: shiftDate(props.examWeek, slot.day) } : slot;
}

function assessmentPlacementProblem(card: PreviewCard, entry: ScheduledEntry) {
  const eligibility = props.assessmentEligibilityIssue(card);
  if (eligibility) return eligibility;
  const venue = assessmentExternalVenue(card);
  if (!venue || venue.id !== entry.roomId) return "Use the external venue entered on this assessment card.";
  return "";
}

function entryAt(target: ScheduleDrop) {
  const available = availablePart(draggedCard.value ?? pickedCard.value);
  if (!available) return;
  const card = available.card;
  const venue = isExam.value ? assessmentExternalVenue(card) : card.externalVenue;
  return venue ? externalEntryForCard(card, available.part, datedSlot(target), venue) : undefined;
}

function placementIssue(entry: ScheduledEntry, otherEntries: readonly ScheduledEntry[] = props.entries) {
  const card = scopedCards.value.find(({ id }) => id === entry.cardId);
  return placementShapeIssue(entry, card, props.term, props.conflictContext.calendar)
    || (isExam.value && card && assessmentPlacementProblem(card, entry)) || externalPlacementIssue(entry, otherEntries, props.conflictContext);
}

function slotIssue(target: ScheduleDrop) {
  if (moving.value) return moves.issueAt(datedSlot(target));
  const entry = entryAt(target);
  return entry ? placementIssue(entry) : "";
}

function dropCard(target: ScheduleDrop) {
  if (editingLocked.value || !hasTimetableWeek.value) return;
  if (moving.value) {
    const result = moves.place(datedSlot(target));
    feedback.value = result?.issue?.message ?? (result?.swapped ? "Bookings swapped." : result?.updated ? "Booking moved." : "");
    return;
  }
  const entry = entryAt(target);
  if (!entry) return;
  dragLibraryCard(null);
  const issue = placementIssue(entry);
  if (issue) {
    feedback.value = issue;
    return;
  }
  const message = props.updateEntries([...props.entries, entry]);
  if (message) {
    feedback.value = message;
    return;
  }
  cancelPlacement();
  selection.value = { cardId: entry.cardId, part: scopedCards.value.find(({ id }) => id === entry.cardId)?.parts.length === 1 ? null : entry.part };
  inspecting.value = entry.id;
  feedback.value = "External card placed.";
}

function inspect(entry: PreviewEntry) {
  cancelPlacement();
  inspecting.value = entry.id;
  feedback.value = "";
  const booking = entries.value.find(({ id }) => id === entry.id);
  const card = scopedCards.value.find(({ id }) => id === booking?.cardId);
  selection.value = card && booking ? { cardId: card.id, part: card.parts.length === 1 ? null : booking.part } : null;
}

function canMove(entry: PreviewEntry) {
  return !editingLocked.value && !!entry.externalStatus && !!entry.cardId && !props.lockedCardIds.has(entry.cardId)
    && props.cards.some(({ id }) => id === entry.cardId);
}

function dragBooking(entry: PreviewEntry | null) {
  if (entry) {
    pickedCard.value = null;
    draggedCard.value = null;
    feedback.value = "";
  }
  moves.drag(entry);
}

function pickBooking(entry: PreviewEntry, trigger: HTMLButtonElement) {
  inspect(entry);
  pickTrigger = trigger;
  moves.pick(entry);
}

async function locatePlacement(entry: ScheduledEntry) {
  if (!entries.value.some(({ id }) => id === entry.id)) {
    const item = resources.value.find((resource) => externalCardMatches(entry, resource));
    if (item) selectResource(item);
    else locatedId.value = entry.id;
    await nextTick();
  }
  inspect(entry);
  weekGrid.value?.focusEntry(entry.id);
}

defineExpose({ locatePlacement });

function cancelPick() {
  cancelPlacement();
  pickTrigger?.focus();
}

function removeBooking(entry: ScheduledEntry) {
  if (!canMove(entry)) return;
  const message = props.updateEntries(props.entries.filter(({ id }) => id !== entry.id));
  if (message) feedback.value = message;
  else returnToLibrary();
}

function unplaceBooking(event: DragEvent) {
  const result = moves.unplace(event);
  if (!result) return;
  if (result.issue) feedback.value = result.issue.message;
  else returnToLibrary();
}

function returnToLibrary() {
  clearSelection();
  feedback.value = "Piece returned to the card.";
}
</script>

<template>
  <div
    class="room-editor external-editor"
    @dragover="moves.allowUnplace"
    @drop="unplaceBooking"
  >
    <div class="editor-workspace external-workspace" @click="clickedScheduleBackground($event) && clearSelection()">
      <aside class="editor-pane room-picker external-directory" :aria-label="isExam ? 'Assessment sections' : 'CISC resources'">
        <h2 tabindex="-1" autofocus>External Schedule</h2>
        <div :class="{ 'external-entry-filters': !isExam }">
          <select v-if="!isExam" v-model="filter" aria-label="Filter by entry type">
            <option value="all">All types</option>
            <option v-for="(label, kind) in resourceTypes" :key="kind" :value="kind">{{ label }}</option>
          </select>
          <input v-model="query" aria-label="Search entries" placeholder="Search" type="search" />
        </div>
        <div class="room-results">
          <div class="room-group external-entry-list">
            <button v-for="item in choices" :key="item.kind + ':' + item.id" type="button" :aria-description="resourceTypes[item.kind]" :aria-pressed="selected === item" @click="selectResource(item)">
              <strong>{{ item.name }}</strong>
              <span aria-hidden="true">{{ resourceTypes[item.kind] }}</span>
            </button>
          </div>
          <p v-if="!choices.length && !locatedEntry">{{ resources.length ? "No entries match your filters." : (isExam ? "No external assessment cards yet." : "Build a card in Faculty Loading Cards and enter an off-site venue.") }}</p>
        </div>
      </aside>

      <section class="editor-pane editor-calendar" aria-labelledby="external-timetable">
        <header>
          <div class="editor-context-row">
            <p>{{ selected ? resourceTypes[selected.kind] + " timetable · " : "" }}{{ termLabel }}</p>
            <AssessmentWeekControls v-if="isExam" :model-value="examWeek" :bounds="examDateBounds"
              @update:model-value="emit('updateExamWeek', $event)" />
            <ScheduleLock :locked="locked" :external-sources-locked="externalSourcesLocked" :term-closed="termClosed"
              @toggle="emit('toggleLock')" @toggle-external="emit('toggleExternalLock')" />
          </div>
          <div class="editor-title-row">
            <h3 id="external-timetable" class="editor-timetable-title">{{ selected?.name ?? (locatedEntry ? entryVenue(locatedEntry) : "Choose an entry") }}</h3>
            <ScheduleScopeSwitch scope="external" @change-scope="emit('changeScope', $event)" />
          </div>
          <p v-if="!hasTimetableWeek" class="editor-empty">Choose an exam week to schedule assessments.</p>
          <p v-else-if="(selected || locatedEntry) && !entries.length" class="editor-empty">No placements for this entry.</p>
        </header>
        <ScheduleWeekGrid
          v-if="isExam || selected || locatedEntry"
          ref="weekGrid"
          :motion-key="[mode, selected?.id, locatedEntry?.id, examWeek].join(':')"
          :entries="entries"
          :dates="dates"
          :show-month="isExam"
          :active-id="inspecting || null"
          :states="states"
          :external-source-card-ids="externalSourceCardIds"
          external-drop
          show-room-references
          show-rooms
          :room-name="venueName"
          :drop-minutes="hasTimetableWeek ? movingDragMinutes ?? dragMinutes : undefined"
          :pick-minutes="hasTimetableWeek ? movingPickMinutes ?? pickMinutes : undefined"
          :pick-key="moving?.id ?? (pickedCard ? pickedCard.cardId + ':' + pickedCard.part : undefined)"
          :can-move="canMove"
          keyboard-move
          :moving-id="moving?.id"
          :slot-issue="slotIssue"
          @select="inspect"
          @drop-on-slot="dropCard"
          @drag-entry="dragBooking"
          @pick-entry="pickBooking"
          @cancel-pick="cancelPick"
        />
      </section>

      <div :class="isExam ? 'external-assessment-sidebar' : 'editor-sidebar external-class-sidebar'">
        <aside class="editor-pane editor-details external-library" :aria-label="isExam ? 'External cards and booking details' : 'External cards'">
          <PremadeCardLibrary
            v-model:selection="selection"
            :mode="mode"
            :cards="scopedCards"
            :term-entries="$props.entries"
            :placement-enabled="!!selected && !editingLocked && hasTimetableWeek"
            :external-source-card-ids="externalSourceCardIds"
            :locked-card-ids="lockedCardIds"
            :duplicate-card-ids="duplicateCardIds"
            :empty-message="selected ? undefined : isExam ? 'Choose a section to see its premade cards.' : 'Choose a CISC entry to see its premade cards.'"
            external
            @inspect="selectLibraryCard"
            @drag-card="dragLibraryCard"
            @save-card="emit('saveCard', $event)"
          />
          <section v-if="isExam && activeEntry" class="external-booking-details" aria-labelledby="external-booking-details">
            <h3 id="external-booking-details">Booking details</h3>
            <h4>{{ activeEntry.subject }}</h4>
            <dl>
              <div><dt>Time</dt><dd>{{ assessmentDateLabel(activeEntry) }} · {{ timeRange(activeEntry) }}</dd></div>
              <div><dt>Venue</dt><dd>{{ entryVenue(activeEntry) }}</dd></div>
              <div v-if="activeEntry.instructor"><dt>Instructor</dt><dd>{{ activeEntry.instructor }}</dd></div>
              <div v-if="activeEntry.proctor"><dt>Proctor</dt><dd>{{ activeEntry.proctor }}</dd></div>
              <div v-if="activeEntry.section"><dt>Section</dt><dd>{{ activeEntry.section }}</dd></div>
            </dl>
            <p>{{ activeCard && !activeCard.fixed ? states.get(activeEntry.id) : activeEntry.source === 'partner' ? 'Partner timetable · Read-only' : 'Room editor booking · Read-only' }}</p>
            <ul v-if="activeConflicts.length" class="external-conflicts">
              <li v-for="conflict in activeConflicts" :key="conflict.entry.id + conflict.resource">{{ describeConflict(conflict) }}</li>
            </ul>
            <div v-if="activeCard" class="external-buttons">
              <button type="button" :disabled="!canMove(activeEntry)" @click="removeBooking(activeEntry)">Unplace booking</button>
            </div>
          </section>
          <p class="external-feedback" role="status">{{ feedback }}</p>
        </aside>

        <section v-if="!isExam" class="editor-pane editor-details external-card-details compact-active" aria-labelledby="external-card-details">
          <h3 id="external-card-details">Card details</h3>
          <p v-if="!detailsItem">Select a premade card or a block on the schedule.</p>
          <template v-else>
            <h4>{{ detailsItem.subject }}</h4>
            <dl>
              <div><dt>Instructor</dt><dd>{{ detailsItem.instructor || 'To confirm' }}</dd></div>
              <div><dt>Students</dt><dd>{{ detailsItem.section || 'To confirm' }} · {{ studentCount(detailsItem.students) }}</dd></div>
              <div><dt>Duration</dt><dd>{{ duration('parts' in detailsItem ? totalMinutes(detailsItem) : (detailsItem.end - detailsItem.start) * 60) }}</dd></div>
            </dl>
            <h4 id="external-placements" class="placements-heading">Scheduled placements</h4>
            <ul v-if="placements.length" class="placements" aria-labelledby="external-placements">
              <li v-for="entry in placements" :key="entry.id">
                <div>
                  <strong>{{ entryVenue(entry) }}</strong>
                  <span>{{ weekDays[entry.day] }} · {{ timeRange(entry) }}</span>
                  <span v-if="!selectedCard || selectedCard.fixed">{{ entry.source === 'partner' ? 'Partner timetable · Read-only' : 'Room editor booking · Read-only' }}</span>
                </div>
                <button
                  type="button"
                  :aria-label="`Locate placement in ${entryVenue(entry)} on ${weekDays[entry.day]} at ${timeLabel(entry.start)}`"
                  @click="locatePlacement(entry)"
                >Locate</button>
              </li>
            </ul>
            <p v-else>No scheduled placements</p>
            <div v-if="activeEntry && activeCard" class="external-buttons" role="group" aria-label="Selected booking actions">
              <button type="button" :disabled="!canMove(activeEntry)" @click="emit('openBuilder', activeCard.id)">Edit card</button>
              <button type="button" :disabled="!canMove(activeEntry)" @click="removeBooking(activeEntry)">Unplace booking</button>
            </div>
          </template>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped src="../../../css/room-editor.css"></style>
<style scoped src="../../../css/external-schedule.css"></style>
