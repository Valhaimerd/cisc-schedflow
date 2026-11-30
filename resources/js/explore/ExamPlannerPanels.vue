<script setup lang="ts">
import { computed, nextTick, reactive, shallowRef, useTemplateRef, watch } from "vue";
import type { AssessmentCatalog } from "./assessment-catalog";
import type { AssessmentRequest } from "./assessment-requests";
import BuiltCardTile from "./BuiltCardTile.vue";
import { builtCardFilterLabels, cardMatchesFilter, indexPlacedParts, type CardFilter } from "./card-placement";
import type { ClassCatalog } from "./class-builder";
import ExamCardBuilder from "./ExamCardBuilder.vue";
import FacultyAssessmentRequests from "./FacultyAssessmentRequests.vue";
import PlacedCardLocate from "./PlacedCardLocate.vue";
import { assessmentExternalVenue, examResourceNames } from "./exam-card-rules";
import { resourceKey, sameResource } from "./class-schedule/external-schedule";
import { assessmentTypes, type CardSaveResult, type PreviewCard, type ScheduledEntry } from "./preview-schedule";

const props = defineProps<{
  leftOpen: boolean; centerOpen: boolean; rightOpen: boolean; term: number; termLabel: string;
  classCatalog: ClassCatalog;
  assessmentCatalog: AssessmentCatalog;
  cards: PreviewCard[]; entries: ScheduledEntry[]; locked: boolean; termClosed: boolean; requests: AssessmentRequest[];
  lockedCardIds: ReadonlySet<string>;
  duplicateCardIds: ReadonlySet<string>;
  saveCard: (term: number, card: PreviewCard) => CardSaveResult | Promise<CardSaveResult>;
}>();
const emit = defineEmits<{
  close: [side: "left" | "center" | "right"]; show: [side: "left" | "right"];
  remove: [cardId: string];
  locate: [entry: ScheduledEntry, trigger: HTMLElement];
}>();

const builder = useTemplateRef<InstanceType<typeof ExamCardBuilder>>("builder");
const planHeading = useTemplateRef<HTMLHeadingElement>("planHeading");
const query = shallowRef("");
const selectedId = shallowRef("");
const labels = { section: "Section", proctor: "Proctor", type: "Type" } as const;
const filterKeys = Object.keys(labels) as (keyof typeof labels)[];
const emptyFilters = { section: "", proctor: "", type: "" };
const filters = reactive({ ...emptyFilters });
const statusFilter = shallowRef<CardFilter>("all");

const builtCards = computed(() => props.cards.filter(({ mode, assessmentType }) => mode === "exam" && assessmentType));
const eligibleAssessments = computed(() => builtCards.value.filter(({ id }) => !props.duplicateCardIds.has(id)));
const placedParts = computed(() => indexPlacedParts(props.entries));
const filterOptions = computed(() => ({
  section: examResourceNames(builtCards.value.map(({ section }) => section)),
  proctor: examResourceNames(builtCards.value.map(({ proctor }) => proctor ?? "")),
  type: assessmentTypes.filter((type) => builtCards.value.some(({ assessmentType }) => assessmentType === type)),
}));
const shownCards = computed(() => {
  const search = resourceKey(query.value);
  return builtCards.value.filter((card) =>
    (!filters.section || sameResource(card.section, filters.section))
    && (!filters.proctor || sameResource(card.proctor ?? "", filters.proctor))
    && (!filters.type || card.assessmentType === filters.type)
    && cardMatchesFilter(card, placedParts.value, statusFilter.value)
    && (!search || [card.label, card.subject, card.examSubject ?? "", card.section, card.proctor ?? "", assessmentExternalVenue(card)?.name ?? "Internal"]
      .some((value) => resourceKey(value).includes(search))),
  );
});
const selectedCard = computed(() => shownCards.value.find(({ id }) => id === selectedId.value));
const selectedPlaced = computed(() => !!selectedCard.value && placedParts.value.has(selectedCard.value.id));
const selectedSourceLocked = computed(() => !!selectedCard.value && props.lockedCardIds.has(selectedCard.value.id));

watch(() => props.term, () => {
  resetFilters();
  selectedId.value = "";
});
watch(filterOptions, (options) => {
  for (const key of filterKeys) {
    if (!options[key].some((value) => value === filters[key])) filters[key] = "";
  }
});

function resetFilters() {
  query.value = "";
  statusFilter.value = "all";
  Object.assign(filters, emptyFilters);
}

async function saved(card: PreviewCard) {
  resetFilters();
  selectedId.value = card.id;
  emit("show", "right");
  await nextTick();
  planHeading.value?.focus({ preventScroll: true });
}

function editSelected() {
  const card = selectedCard.value;
  if (!card || props.locked || selectedSourceLocked.value || selectedPlaced.value) return;
  emit("show", "left");
  void builder.value?.edit(card);
}

function removeSelected() {
  if (!selectedCard.value || props.locked || selectedSourceLocked.value) return;
  emit("remove", selectedCard.value.id);
  selectedId.value = "";
  planHeading.value?.focus({ preventScroll: true });
}
</script>

<template>
  <div class="map-overlays">
    <ExamCardBuilder ref="builder" :open="leftOpen" :term="term" :assessment-catalog="assessmentCatalog" :cards="cards" :entries="entries" :locked="locked" :term-closed="termClosed"
      :locked-card-ids="lockedCardIds" :duplicate-card-ids="duplicateCardIds" :save-card="saveCard" @saved="saved" @close="emit('close', 'left')" />

    <FacultyAssessmentRequests v-show="centerOpen" :term="term" :term-label="termLabel" :requests="requests" :cards="eligibleAssessments" :class-catalog="classCatalog"
      @keydown.esc.stop="emit('close', 'center')" />

    <section v-show="rightOpen" id="editor-right-panel" class="editor-map-panel right builder-panel" aria-labelledby="exam-plan-heading" @keydown.esc.stop="emit('close', 'right')">
      <header class="builder-header">
        <h2 id="exam-plan-heading" ref="planHeading" tabindex="-1">Built Assessment Card</h2>
        <input v-model="query" type="search" aria-label="Search assessment cards" placeholder="Search assessment cards" />
        <div class="built-card-filters" role="group" aria-label="Assessment card filters">
          <select v-for="key in filterKeys" :key="key" v-model="filters[key]" :aria-label="`Filter assessment cards by ${key}`">
            <option value="">{{ labels[key] }}</option>
            <option v-for="name in filterOptions[key]" :key="name">{{ name }}</option>
          </select>
          <select v-model="statusFilter" aria-label="Filter assessment cards by status">
            <option v-for="(label, value) in builtCardFilterLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </div>
      </header>
      <div class="builder-scroll built-card-results">
        <p v-if="!shownCards.length" class="builder-empty">{{ builtCards.length ? "No cards match your search or filters." : "No assessment cards yet." }}</p>
        <div v-else class="built-card-grid">
          <BuiltCardTile v-for="card in shownCards" :key="card.id" :card="card"
            :code="sameResource(card.label, card.examSubject ?? card.subject) ? undefined : card.label"
            :person="card.proctor ? 'Proctor · ' + card.proctor : 'Needs proctor'"
            :venue="assessmentExternalVenue(card)?.name ?? 'Internal'"
            :placed-parts="placedParts" :selected="selectedId === card.id" @click="selectedId = card.id" />
        </div>
      </div>
      <footer class="built-actions">
        <p v-if="selectedSourceLocked && !locked" class="builder-empty">{{ selectedCard?.fixed ? 'Partner timetable · Read-only' : 'Unlock external sources to edit this card.' }}</p>
        <p v-else-if="selectedPlaced && !locked" class="builder-empty">Unplace this assessment in the room editor to edit it.</p>
        <div class="builder-actions">
          <PlacedCardLocate :key="selectedCard?.id" :card="selectedCard" :entries="entries" @locate="(entry, trigger) => emit('locate', entry, trigger)" />
          <button type="button" :disabled="!selectedCard || locked || selectedSourceLocked" @click="removeSelected">Remove</button>
          <button type="button" class="builder-primary" :disabled="!selectedCard || selectedPlaced || locked || selectedSourceLocked" @click="editSelected">Edit</button>
        </div>
      </footer>
    </section>
  </div>
</template>
