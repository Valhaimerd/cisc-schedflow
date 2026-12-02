<script setup lang="ts">
import { computed, nextTick, reactive, shallowRef, useTemplateRef, watch } from "vue";
import { assessmentPairIssue, type AssessmentCatalog } from "./assessment-catalog";
import type { AssessmentRequest } from "./assessment-requests";
import BuiltCardTile from "./BuiltCardTile.vue";
import CardDetailsPreview from "./CardDetailsPreview.vue";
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
  cardRemovalIssue: (id: string) => string;
  removeCard: (id: string) => string | Promise<string>;
}>();
const emit = defineEmits<{
  close: [side: "left" | "center" | "right"]; show: [side: "left" | "right"];
  locate: [entry: ScheduledEntry, trigger: HTMLElement];
  selectCard: [selection: { id: string; label: string } | null];
}>();

const builder = useTemplateRef<InstanceType<typeof ExamCardBuilder>>("builder");
const planHeading = useTemplateRef<HTMLHeadingElement>("planHeading");
const builtResults = useTemplateRef<HTMLElement>("builtResults");
const query = shallowRef("");
const selectedId = shallowRef("");
const labels = { section: "Section", proctor: "Proctor", type: "Type" } as const;
const filterKeys = Object.keys(labels) as (keyof typeof labels)[];
const emptyFilters = { section: "", proctor: "", type: "" };
const filters = reactive({ ...emptyFilters });
const statusFilter = shallowRef<CardFilter>("all");
const activeSave = shallowRef<{ term: number; card: PreviewCard } | null>(null);
const removing = shallowRef<{ term: number; id: string } | null>(null);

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
const pendingCard = computed(() => activeSave.value?.term === props.term ? activeSave.value.card : undefined);
const displayedCards = computed(() => {
  const card = pendingCard.value;
  return card ? [card, ...shownCards.value.filter(({ id }) => id !== card.id)] : shownCards.value;
});
const selectedCard = computed(() => shownCards.value.find(({ id }) => id === selectedId.value));
watch(selectedCard, (card) => emit("selectCard", card ? { id: card.id, label: [card.label, card.section].filter(Boolean).join(" · ") } : null));
const selectedPlaced = computed(() => !!selectedCard.value && placedParts.value.has(selectedCard.value.id));
const selectedSourceLocked = computed(() => !!selectedCard.value && props.lockedCardIds.has(selectedCard.value.id));
const removeIssue = computed(() => selectedCard.value ? props.cardRemovalIssue(selectedCard.value.id) : "");
const missingSource = computed(() => selectedCard.value && assessmentPairIssue(props.assessmentCatalog, selectedCard.value));
const removeError = shallowRef("");
watch(selectedId, () => { removeError.value = ""; });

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

async function saveAssessment(term: number, card: PreviewCard): Promise<CardSaveResult> {
  if (activeSave.value || removing.value) return { ok: false, reason: "Wait for the current card change to save." };
  activeSave.value = { term, card };
  emit("show", "right");
  void nextTick(() => builtResults.value?.scrollTo({ top: 0 }));
  try {
    return await props.saveCard(term, card);
  } finally {
    activeSave.value = null;
  }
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
  if (!card || props.locked || selectedSourceLocked.value || selectedPlaced.value || activeSave.value || removing.value) return;
  emit("show", "left");
  void builder.value?.edit(card);
}

async function removeSelected() {
  const card = selectedCard.value;
  if (!card || removeIssue.value || removing.value || activeSave.value) return;
  const term = props.term;
  removeError.value = "";
  removing.value = { term, id: card.id };
  try {
    const failure = await props.removeCard(card.id);
    if (props.term !== term) return;
    if (failure) {
      removeError.value = failure;
      return;
    }
    if (selectedId.value === card.id) selectedId.value = "";
    planHeading.value?.focus({ preventScroll: true });
  } finally {
    removing.value = null;
  }
}
</script>

<template>
  <div class="map-overlays">
    <ExamCardBuilder ref="builder" :open="leftOpen" :term="term" :assessment-catalog="assessmentCatalog" :cards="cards" :entries="entries" :locked="locked" :term-closed="termClosed"
      :locked-card-ids="lockedCardIds" :duplicate-card-ids="duplicateCardIds" :saving="!!activeSave" :removing="!!removing"
      :save-card="saveAssessment" @saved="saved" @close="emit('close', 'left')" />

    <slot name="requirements">
      <Transition name="workspace-panel">
        <FacultyAssessmentRequests v-show="centerOpen" :inert="!centerOpen" :term="term" :term-label="termLabel" :requests="requests" :cards="eligibleAssessments" :class-catalog="classCatalog" :placed-parts="placedParts"
          @keydown.esc.stop="emit('close', 'center')" />
      </Transition>
    </slot>

    <Transition name="workspace-panel">
    <section v-show="rightOpen" :inert="!rightOpen" id="editor-right-panel" class="editor-map-panel right builder-panel" aria-labelledby="exam-plan-heading" @keydown.esc.stop="emit('close', 'right')">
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
      <div ref="builtResults" class="builder-scroll built-card-results">
        <p v-if="!displayedCards.length" class="builder-empty">{{ builtCards.length ? "No cards match your search or filters." : "No assessment cards yet." }}</p>
        <CardDetailsPreview v-else v-slot="{ trigger }" :open="rightOpen" :items="displayedCards" side="left" preview-on-tap>
        <div class="built-card-grid">
          <BuiltCardTile v-for="card in displayedCards" :key="card.id" :card="card"
            :code="sameResource(card.label, card.examSubject ?? card.subject) ? undefined : card.label"
            :person="card.proctor ? 'Proctor · ' + card.proctor : 'Needs proctor'"
            :venue="assessmentExternalVenue(card)?.name ?? 'Internal'"
            :placed-parts="placedParts" :selected="selectedId === card.id" :preview="trigger"
            :pending="pendingCard?.id === card.id ? 'save' : removing?.term === term && removing.id === card.id ? 'remove' : undefined"
            @click="selectedId = card.id" />
        </div>
        </CardDetailsPreview>
      </div>
      <footer class="built-actions">
        <div class="built-action-messages">
          <p v-if="missingSource" class="builder-empty">This assessment needs a matching placed class. Restore the class or remove the assessment.</p>
          <p v-if="removeError" class="builder-empty draft-error" role="alert">{{ removeError }}</p>
          <p v-else-if="removeIssue" class="builder-empty">{{ removeIssue }}</p>
        </div>
        <div class="builder-actions">
          <PlacedCardLocate :key="selectedCard?.id" :card="selectedCard" :entries="entries" @locate="(entry, trigger) => emit('locate', entry, trigger)" />
          <button type="button" :disabled="!removing && (!selectedCard || !!removeIssue || !!activeSave)"
            :aria-disabled="!!removing || undefined" :aria-busy="!!removing || undefined" @click="removeSelected">
            Remove<span v-if="removing" class="card-save-spinner" aria-hidden="true"></span>
          </button>
          <button type="button" class="builder-primary" :disabled="!selectedCard || selectedPlaced || locked || selectedSourceLocked || !!activeSave || !!removing" @click="editSelected">Edit</button>
        </div>
      </footer>
    </section>
    </Transition>
  </div>
</template>
