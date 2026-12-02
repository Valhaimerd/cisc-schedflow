<script setup lang="ts">
import { computed, nextTick, reactive, shallowRef, useTemplateRef, watch } from "vue";
import BuilderCatalog from "./BuilderCatalog.vue";
import { vDraftMotion } from "./workspace-motion";
import { assessmentCardForPair, assessmentPairFor, type AssessmentCatalog } from "./assessment-catalog";
import {
  catalogDetails, catalogItemOrigin, catalogItemSource, catalogSourceLabels, catalogSummary, resolveCatalogInput,
  type CatalogOrigin, type CatalogSource, type CatalogSourceFilter,
} from "./card-builder-catalog";
import { cardEditSnapshot, duplicateCardNotice, hasMatchingCard } from "./card-placement";
import { useScheduleFaculty } from "./schedule-directory";
import { offMapVenues } from "./class-schedule/fixtures";
import { entryVenue, resourceKey, sameResource } from "./class-schedule/external-schedule";
import { assessmentExternalVenue, examProctorAllowed, examProctorNames, isCiscExamVenue } from "./exam-card-rules";
import { assessmentDurations, assessmentTypes, type AssessmentType, type CardSaveResult, type PreviewCard, type ScheduledEntry } from "./preview-schedule";

const scheduleFaculty = useScheduleFaculty();
const ciscFaculty = computed(() => scheduleFaculty.value.map(({ name }) => name));
const props = defineProps<{
  open: boolean; term: number; cards: PreviewCard[]; entries: ScheduledEntry[];
  assessmentCatalog: AssessmentCatalog;
  locked: boolean; termClosed: boolean; lockedCardIds: ReadonlySet<string>;
  duplicateCardIds: ReadonlySet<string>;
  saving: boolean;
  removing: boolean;
  saveCard: (term: number, card: PreviewCard) => CardSaveResult | Promise<CardSaveResult>;
}>();
const emit = defineEmits<{ close: []; saved: [card: PreviewCard] }>();

const categoryNames = { section: "Section", subject: "Subject", proctor: "Proctor" } as const;
type Category = keyof typeof categoryNames;
type CatalogOption = { value: string; name: string; summary?: string; details: [string, string][]; origin?: CatalogOrigin; source: CatalogSource | undefined };
function emptyFields() {
  return {
    type: "" as AssessmentType | "", minutes: 60, section: "", subject: "", subjectId: "",
    venue: "", proctor: "",
  };
}

const fields = reactive(emptyFields());
const draftTerm = shallowRef(props.term);
const catalogFields = shallowRef<Category[]>([]);
const category = shallowRef<Category>("section");
const catalogQuery = shallowRef("");
const sourceFilter = shallowRef<CatalogSourceFilter>("all");
const dragged = shallowRef<{ kind: Category; value: string } | null>(null);
const editingCard = shallowRef<PreviewCard>();
const editSnapshot = shallowRef("");
const staleEditIssue = computed(() => {
  if (!editingCard.value || props.saving || draftTerm.value !== props.term) return "";
  const card = props.cards.find(({ id }) => id === editingCard.value?.id);
  if (!card) return "This assessment was removed while you were editing. Cancel this edit to continue.";
  return editSnapshot.value === cardEditSnapshot([card])
    ? "" : "This assessment changed while you were editing. Reopen it to use the latest details.";
});
const sourceLocked = computed(() => !!editingCard.value && props.lockedCardIds.has(editingCard.value.id));
const editingLocked = computed(() => props.locked || sourceLocked.value || props.saving || props.removing);
const error = shallowRef("");
const heading = useTemplateRef<HTMLHeadingElement>("heading");
const draftError = useTemplateRef<HTMLElement>("draftError");
defineExpose({ edit });

const eligibleCards = computed(() => props.cards.filter(({ id }) => !props.duplicateCardIds.has(id)));
const selectedCatalogSection = computed(() => props.assessmentCatalog.sections.find(({ name }) => sameResource(name, fields.section)));
const availableSubjects = computed(() => props.assessmentCatalog.subjects.filter((subject) =>
  (!subject.parentSubjectId || fields.type === "Practical")
  && (!fields.section.trim() || assessmentPairFor(props.assessmentCatalog, selectedCatalogSection.value?.id, subject.id))));
const subjectMatch = computed(() => resolveCatalogInput(fields.subject, props.assessmentCatalog.subjects, new Set(availableSubjects.value.map(({ id }) => id))));
const selectedCatalogSubject = computed(() => {
  if (fields.subjectId) return props.assessmentCatalog.subjects.find(({ id }) => id === fields.subjectId);
  const match = subjectMatch.value;
  return match.status === "eligible" && match.item.kind === "subject" ? match.item : undefined;
});
const selectedPair = computed(() => assessmentPairFor(props.assessmentCatalog, selectedCatalogSection.value?.id, selectedCatalogSubject.value?.id));

const outsideVenues = computed(() => [
  ...offMapVenues,
  ...props.entries.filter(({ roomId }) => roomId && !isCiscExamVenue(roomId)).map((entry) => ({ id: entry.roomId, name: entryVenue(entry) })),
  ...props.cards.flatMap((card) => assessmentExternalVenue(card) ?? []),
]);
const proctors = computed(() => examProctorNames(props.entries, ciscFaculty.value));

const options = computed<CatalogOption[]>(() => {
  switch (category.value) {
    case "section": {
      const subject = selectedCatalogSubject.value;
      return props.assessmentCatalog.sections.filter(({ id }) => !subject || assessmentPairFor(props.assessmentCatalog, id, subject.id))
        .map((item) => ({
          value: item.name, name: item.name, summary: catalogSummary(item), details: catalogDetails(item),
          origin: catalogItemOrigin(item), source: catalogItemSource(item),
        }));
    }
    case "subject": {
      return availableSubjects.value.map((item) => ({
        value: item.id, name: item.name, summary: item.external ? `${item.code} · External subject` : item.code,
        details: catalogDetails(item), origin: catalogItemOrigin(item), source: catalogItemSource(item),
      }));
    }
    case "proctor": return ciscFaculty.value.map((name) => {
      const item = scheduleFaculty.value.find((person) => person.name === name);
      return { value: name, name, summary: item && catalogSummary(item), details: item ? catalogDetails(item) : [["Faculty", "CISC"]], source: "internal" };
    });
  }
  return [];
});
const shownOptions = computed(() => {
  const query = resourceKey(catalogQuery.value);
  const kind = category.value;
  return options.value.filter(({ name, value, summary, source }) =>
    (sourceFilter.value === "all" || source === sourceFilter.value)
    && [name, value, summary ?? ""].some((text) => resourceKey(text).includes(query)))
    .map((option) => ({
      ...option, id: `${kind}-${option.value}`,
      added: catalogFields.value.includes(kind) && fields[kind] === option.name && (kind !== "subject" || fields.subjectId === option.value),
      duplicate: catalogDuplicate(kind, option.name, option.value),
    }));
});

const venue = computed(() => {
  const name = fields.venue.trim();
  if (!name || isCiscExamVenue(name)) return;
  return outsideVenues.value.find((venue) => sameResource(venue.name, name))
    ?? { id: `external:${resourceKey(name)}`, name };
});
const proctor = computed(() => {
  const name = fields.proctor.trim();
  return ciscFaculty.value.find((faculty) => sameResource(faculty, name))
    ?? proctors.value.find((faculty) => sameResource(faculty, name)) ?? name;
});

const validation = computed<{ field?: Category | "type"; message: string } | undefined>(() => {
  if ((fields.subject || fields.section) && draftTerm.value !== props.term) return { message: "Return to the term where you started this assessment." };
  if (staleEditIssue.value) return { message: staleEditIssue.value };
  if (!examProctorAllowed(venue.value?.id ?? "", proctor.value, ciscFaculty.value)) return { field: "proctor", message: "Choose a CISC faculty member to proctor this room." };
  if (fields.section.trim() && !selectedCatalogSection.value) return { field: "section", message: "Choose a section with a placed class and an active instructor in this term." };
  const subject = selectedCatalogSubject.value;
  if (!subject && subjectMatch.value.status === "ambiguous") {
    return { field: "subject", message: `Choose a subject code. Matches: ${subjectMatch.value.items.map((item) => item.kind === "subject" ? item.code : item.name).join(", ")}.` };
  }
  if (subject?.parentSubjectId && fields.type && fields.type !== "Practical") return { field: "type", message: "Choose Practical for a linked lab." };
  if (fields.subject.trim() && (!subject || (selectedCatalogSection.value && !selectedPair.value))) {
    return { field: "subject", message: "Choose a subject taught by an active instructor and placed in this term for the selected section." };
  }
  if (selectedPair.value && duplicatePair(selectedPair.value.section.name, subject)) return { message: duplicateCardNotice };
  return undefined;
});
const cardProblem = computed(() => validation.value?.message ?? "");
const missingField = computed(() => {
  if (editingLocked.value || !Object.values(fields).some((value) => typeof value === "string" && value.trim())) return "";
  if (!fields.type) return "Choose an assessment type.";
  if (!fields.section.trim()) return "Choose a section.";
  if (!fields.subject.trim()) return "Choose a subject.";
  return "";
});
const ready = computed(() => !editingLocked.value && !!fields.type && !!selectedPair.value && !cardProblem.value);

function duplicatePair(section: string, subject: typeof selectedCatalogSubject.value) {
  return !!fields.type && !!subject && hasMatchingCard(eligibleCards.value,
    { mode: "exam", section, sectionId: props.assessmentCatalog.sections.find(({ name }) => sameResource(name, section))?.id,
      subject: subject.name, subjectId: subject.parentSubjectId ?? subject.id,
      componentId: subject.parentSubjectId ? subject.id : undefined, assessmentType: fields.type }, editingCard.value?.id);
}

function catalogDuplicate(kind: Category, name: string, code: string) {
  if (kind === "section") return duplicatePair(name, selectedCatalogSubject.value);
  if (kind === "subject") {
    const item = props.assessmentCatalog.subjects.find(({ id }) => id === code);
    return duplicatePair(selectedCatalogSection.value?.name ?? "", item);
  }
  return false;
}

function addComponent(kind: Category, value: string) {
  if (editingLocked.value || kind !== category.value) return;
  const option = options.value.find((option) => option.value === value);
  if (!option || catalogDuplicate(kind, option.name, option.value)) return;
  fields[kind] = option.name;
  if (kind === "subject") {
    fields.subjectId = option.value;
  }
  if (!catalogFields.value.includes(kind)) catalogFields.value = [...catalogFields.value, kind];
  error.value = "";
}

async function removeComponent(kind: Category, event: MouseEvent) {
  if (editingLocked.value) return;
  const slot = (event.currentTarget as HTMLButtonElement).parentElement;
  catalogFields.value = catalogFields.value.filter((field) => field !== kind);
  fields[kind] = "";
  if (kind === "subject") fields.subjectId = "";
  error.value = "";
  await nextTick();
  slot?.querySelector("input")?.focus();
}

function startDrag(event: DragEvent, kind: Category, value: string) {
  const option = options.value.find((option) => option.value === value);
  if (!event.dataTransfer || editingLocked.value || !option || catalogDuplicate(kind, option.name, option.value)) {
    event.preventDefault();
    return;
  }
  dragged.value = { kind, value };
  event.dataTransfer.effectAllowed = "copy";
  event.dataTransfer.setData("text/plain", value);
}

function allowDrop(event: DragEvent, kind: Category) {
  if (!editingLocked.value && dragged.value?.kind === kind) event.preventDefault();
}

function dropComponent(kind: Category) {
  if (dragged.value?.kind === kind) addComponent(kind, dragged.value.value);
  dragged.value = null;
}

function selectCategory(kind: Category) {
  category.value = kind;
  catalogQuery.value = "";
}

function reset() {
  draftTerm.value = props.term;
  Object.assign(fields, emptyFields());
  catalogFields.value = [];
  selectCategory("section");
  editingCard.value = undefined;
  editSnapshot.value = "";
  error.value = "";
}

watch(() => props.term, () => {
  if (!fields.subject && !fields.section) reset();
});

async function edit(card: PreviewCard) {
  if (props.locked || props.lockedCardIds.has(card.id) || !card.assessmentType) return;
  reset();
  editingCard.value = card;
  editSnapshot.value = cardEditSnapshot([card]);
  catalogFields.value = card.assessmentCatalogFields ?? [];
  Object.assign(fields, {
    type: card.assessmentType, minutes: card.parts[0], subject: card.examSubject ?? card.subject,
    section: card.section, venue: assessmentExternalVenue(card)?.name ?? "", proctor: card.proctor ?? "",
    subjectId: card.componentId ?? card.subjectId ?? "",
  });
  await nextTick();
  heading.value?.focus({ preventScroll: true });
}

async function save() {
  if (editingLocked.value || staleEditIssue.value) return;
  for (const kind of ["section", "subject", "proctor"] as const) promote(kind);
  const pair = selectedPair.value;
  const { type, minutes } = fields;
  if (!ready.value || !type || !pair) return;
  if (editingCard.value && props.entries.some(({ cardId, mode }) => mode === "exam" && cardId === editingCard.value?.id)) {
    error.value = "Unplace this exam card before editing it.";
    return;
  }
  const id = editingCard.value?.id || `assessment-${crypto.randomUUID()}`;
  const card = assessmentCardForPair(pair, { id, type, minutes, proctor: proctor.value,
    venue: venue.value, catalogProctor: catalogFields.value.includes("proctor") });
  const term = draftTerm.value;
  error.value = "";
  const result = await props.saveCard(term, card);
  if (!result.ok) {
    error.value = result.reason;
    await nextTick();
    draftError.value?.focus({ preventScroll: true });
    return;
  }
  if (props.term === term) emit("saved", card);
  reset();
}

function promote(kind: Category) {
  if (draftTerm.value !== props.term || catalogFields.value.includes(kind)) return;
  const saved = editingCard.value;
  const previous = kind === "subject" ? saved?.examSubject ?? saved?.subject : saved?.[kind];
  if (saved && previous && sameResource(fields[kind], previous)) return;
  const item = kind === "section" ? selectedCatalogSection.value : kind === "subject" ? selectedCatalogSubject.value
    : scheduleFaculty.value.find(({ name }) => sameResource(name, fields.proctor));
  if (!item) return;
  fields[kind] = item.name;
  if (kind === "subject" && item.kind === "subject") {
    fields.subjectId = item.id;
  }
  catalogFields.value = [...catalogFields.value, kind];
}
</script>

<template>
  <Transition name="workspace-panel">
  <section v-show="open" :inert="!open" id="editor-left-panel" class="editor-map-panel left builder-panel" aria-labelledby="exam-card-builder-heading" @keydown.esc.stop="emit('close')">
    <header class="builder-header">
      <h2 id="exam-card-builder-heading" ref="heading" tabindex="-1">Assessment Card Builder</h2>
      <div class="builder-filters">
        <input v-model="catalogQuery" type="search" aria-label="Search catalog" placeholder="Search catalog" />
        <select v-model="sourceFilter" aria-label="Catalog source">
          <option v-for="(label, value) in catalogSourceLabels" :key="value" :value="value">{{ label }}</option>
        </select>
      </div>
      <div class="builder-categories" role="group" aria-label="Assessment catalog">
        <button v-for="(name, kind) in categoryNames" :key="kind" type="button" :aria-pressed="category === kind" @click="selectCategory(kind)">{{ name }}</button>
      </div>
    </header>
    <BuilderCatalog :items="shownOptions" :category="category" :open="open" :locked="editingLocked" show-hint
      :empty="category !== 'proctor' && !assessmentCatalog.sections.length ? 'Place a class with an active instructor in this term to add its section and subject.' : `No matching ${categoryNames[category].toLowerCase()} cards.`"
      @dragstart="(event, option) => startDrag(event, category, option.value)" @dragend="dragged = null"
      @add="(option) => addComponent(category, option.value)" />
    <section class="builder-draft" aria-label="Assessment card components">
      <h3>Build Assessment Card</h3>
      <div class="draft-scroll" role="group" aria-label="Assessment card fields" tabindex="0">
        <fieldset :disabled="editingLocked" @input="error = ''">
          <div class="draft-components">
            <label class="draft-component">
              <span class="draft-slot-label">Assessment Type</span>
              <select v-model="fields.type" :aria-invalid="validation?.field === 'type' || undefined"
                :aria-describedby="validation?.field === 'type' ? 'assessment-draft-error' : undefined">
                <option value="" disabled>Assessment Type</option>
                <option v-for="type in assessmentTypes" :key="type">{{ type }}</option>
              </select>
            </label>
            <div v-for="kind in (['section', 'subject', 'proctor'] as const)" :key="kind" class="draft-component draft-drop-target"
              v-draft-motion="catalogFields.includes(kind) ? fields[kind] : undefined"
              :class="{ filled: catalogFields.includes(kind), 'drop-ready': dragged?.kind === kind }" role="group" :aria-label="`${categoryNames[kind]} component`"
              :aria-describedby="validation?.field === kind && catalogFields.includes(kind) ? 'assessment-draft-error' : undefined"
              @dragover="allowDrop($event, kind)" @drop.prevent="dropComponent(kind)">
              <template v-if="catalogFields.includes(kind)">
                <span class="draft-slot-label">{{ categoryNames[kind] }}</span>
                <strong>{{ fields[kind] }}</strong>
                <button type="button" class="remove-component" :aria-label="'Remove ' + fields[kind]" @click="removeComponent(kind, $event)">×</button>
              </template>
              <label v-else>
                <span class="draft-slot-label">{{ categoryNames[kind] }}</span>
                <input v-model="fields[kind]" :placeholder="kind === 'proctor' ? 'Optional' : 'Type a ' + kind" maxlength="80"
                  :aria-invalid="validation?.field === kind || undefined"
                  :aria-describedby="validation?.field === kind ? 'assessment-draft-error' : undefined"
                  @input="kind === 'subject' && (fields.subjectId = '')" @blur="promote(kind)" />
              </label>
            </div>
            <div class="draft-component" role="group" aria-label="Venue component">
              <label>
                <span class="draft-slot-label">Venue</span>
                <input v-model="fields.venue" placeholder="Internal by Default" maxlength="100" />
              </label>
              <small v-if="venue" class="draft-field-note">External</small>
            </div>
            <label class="draft-component">
              <span class="draft-slot-label">Duration</span>
              <select v-model.number="fields.minutes">
                <option v-for="{ minutes, label } in assessmentDurations" :key="minutes" :value="minutes">{{ label }}</option>
              </select>
            </label>
          </div>
        </fieldset>
      </div>
      <p v-if="locked" class="builder-empty">{{ termClosed ? 'This term is locked.' : 'Unlock the schedule to make changes.' }}</p>
      <p v-else-if="sourceLocked" class="builder-empty">Unlock external sources to edit this card.</p>
      <p v-if="cardProblem || error" id="assessment-draft-error" ref="draftError" class="builder-empty draft-error" role="alert" tabindex="-1">{{ cardProblem || error }}</p>
      <p v-else-if="missingField" class="builder-empty">{{ missingField }}</p>
      <div class="builder-actions">
        <span class="builder-save-status" role="status">{{ saving ? 'Saving assessment card…' : '' }}</span>
        <button type="button" :disabled="editingLocked" @click="reset">{{ editingCard ? 'Cancel edit' : 'Clear' }}</button>
        <button type="button" class="builder-primary" :disabled="!saving && !ready" :aria-disabled="saving || undefined"
          :aria-busy="saving || undefined" :aria-describedby="cardProblem || error ? 'assessment-draft-error' : undefined" @click="save">
          Save assessment card<span v-if="saving" class="card-save-spinner" aria-hidden="true"></span>
        </button>
      </div>
    </section>
  </section>
  </Transition>
</template>
