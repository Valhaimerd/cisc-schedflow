<script setup lang="ts">
import { computed, shallowRef, useId, watch } from "vue";
import { cardFilterLabels, cardMatchesFilter, duplicateCardNotice, indexPlacedParts, placementLabel, type CardFilter } from "./card-placement";
import { matchesSection, sameResource } from "./class-schedule/external-schedule";
import { assessmentExternalVenue, examResourceNames } from "./exam-card-rules";
import { duration, scheduleRoomName, totalMinutes, type CardSelection, type PreviewCard, type ScheduledEntry, type TimetableMode } from "./preview-schedule";

const props = defineProps<{
  mode: TimetableMode;
  cards: PreviewCard[];
  termEntries: ScheduledEntry[];
  placementEnabled: boolean;
  readOnly?: boolean;
  external?: boolean;
  internal?: boolean;
  externalSourceCardIds: ReadonlySet<string>;
  lockedCardIds?: ReadonlySet<string>;
  duplicateCardIds: ReadonlySet<string>;
  emptyMessage?: string;
}>();
const selection = defineModel<CardSelection | null>("selection", { required: true });
const emit = defineEmits<{ saveCard: [card: PreviewCard]; inspect: [trigger?: HTMLButtonElement]; dragCard: [selection: CardSelection | null] }>();

const headingId = useId();
const cardQuery = shallowRef("");
const cardFilter = shallowRef<CardFilter>("all");
const sectionFilter = shallowRef("");
const facultyFilter = shallowRef("");

const library = computed(() => props.cards.filter(({ mode }) => mode === props.mode));
const filterOptions = computed(() => {
  const cards = props.internal ? library.value : [];
  return {
    sections: examResourceNames(cards.flatMap(({ section, lab }) => [section, lab?.baseSection ?? ""])),
    faculty: examResourceNames(cards.flatMap(({ instructor, proctor }) => [instructor, proctor ?? ""])),
  };
});

watch(filterOptions, ({ sections, faculty }) => {
  if (!props.internal && cardFilter.value === "manual") cardFilter.value = "all";
  if (!sections.includes(sectionFilter.value)) sectionFilter.value = "";
  if (!faculty.includes(facultyFilter.value)) facultyFilter.value = "";
});

const placedParts = computed(() => indexPlacedParts(props.termEntries));
const shownCards = computed(() => {
  const query = cardQuery.value.trim().toLowerCase();
  return library.value.filter((card) =>
    cardMatchesFilter(card, placedParts.value, cardFilter.value)
    && (!sectionFilter.value || matchesSection(card, sectionFilter.value))
    && (!facultyFilter.value || sameResource(card.instructor, facultyFilter.value) || sameResource(card.proctor ?? "", facultyFilter.value))
    && [card.label, card.subject, card.instructor, card.section, card.externalVenue?.name ?? assessmentExternalVenue(card)?.name ?? (card.roomId ? scheduleRoomName(card.roomId) : "")].some((field) => field.toLowerCase().includes(query)),
  );
});
const activeCard = computed(() => library.value.find(({ id }) => id === selection.value?.cardId));
const hasPlacement = computed(() => !!activeCard.value && placedParts.value.has(activeCard.value.id));
const canMerge = computed(() => !props.readOnly && !!activeCard.value && !cardUnavailable(activeCard.value) && (!props.external || props.placementEnabled)
  && !hasPlacement.value && activeCard.value.parts.length > 1);

function inspectCard(cardId: string, part: number | null, event?: MouseEvent) {
  selection.value = { cardId, part };
  emit("inspect", event?.currentTarget instanceof HTMLButtonElement ? event.currentTarget : undefined);
}

function cardLocked(card: PreviewCard) {
  return props.lockedCardIds?.has(card.id) ?? false;
}

function cardUnavailable(card: PreviewCard) {
  return cardLocked(card) || props.duplicateCardIds.has(card.id);
}

function isPlaced(cardId: string, part: number) {
  return placedParts.value.get(cardId)?.has(part) ?? false;
}

function canDrag(card: PreviewCard, part: number) {
  return !props.readOnly && props.placementEnabled && !cardUnavailable(card) && !isPlaced(card.id, part);
}

function startDrag(event: DragEvent, card: PreviewCard, part: number) {
  if (!event.dataTransfer || !canDrag(card, part)) {
    event.preventDefault();
    return;
  }
  event.dataTransfer.effectAllowed = "copy";
  event.dataTransfer.setData("text/plain", card.subject);
  emit("dragCard", { cardId: card.id, part: card.parts.length > 1 ? part : null });
}
function canSplit(count: 2 | 3) {
  const card = activeCard.value;
  if (props.readOnly || !card || cardUnavailable(card) || card.lab || hasPlacement.value || card.parts.length !== 1) return false;
  if (props.external && !props.placementEnabled) return false;

  const [minutes] = card.parts;
  return minutes === 180 || (minutes === 120 && count === 2);
}

function changeParts(count: 1 | 2 | 3) {
  const card = activeCard.value;
  if (!card || !(count === 1 ? canMerge.value : canSplit(count))) return;

  const minutesPerPart = totalMinutes(card) / count;
  const parts = Array.from({ length: count }, () => minutesPerPart);
  selection.value = { cardId: card.id, part: null };
  emit("saveCard", { ...card, parts });
}

function segmentLabel(card: PreviewCard, index: number) {
  const title = card.label === card.subject ? card.subject : `${card.label}, ${card.subject}`;
  const time = duration(card.parts[index]);
  const part = card.parts.length > 1 ? `Part ${index + 1} of ${card.parts.length}, ${time}` : time;
  const state = isPlaced(card.id, index) ? ", scheduled" : "";
  const location = card.externalVenue ?? assessmentExternalVenue(card);
  const venue = location ? `, ${location.name}` : "";
  const availability = props.duplicateCardIds.has(card.id) ? `, ${duplicateCardNotice}` : cardLocked(card) ? ", locked" : "";
  return `${title}, ${part}, ${card.instructor}, ${card.section}${venue}${state}${availability}`;
}
</script>

<template>
  <section class="card-library" :aria-labelledby="headingId">
    <h3 :id="headingId">Premade cards</h3>
    <div class="card-library-filters">
      <input v-model="cardQuery" type="search" aria-label="Search cards" :placeholder="external || internal ? 'Search' : 'Search cards'" />
      <select v-model="cardFilter" aria-label="Filter cards">
        <template v-for="(label, value) in cardFilterLabels" :key="value">
          <option v-if="value !== 'manual' || internal" :value="value">{{ label }}</option>
        </template>
      </select>
    </div>
    <div v-if="mode === 'schedule' && !readOnly" class="card-actions" role="group" aria-label="Card splitting and merging">
      <button type="button" :disabled="!canSplit(2)" @click="changeParts(2)">Split in 2</button>
      <button type="button" :disabled="!canSplit(3)" @click="changeParts(3)">Split in 3</button>
      <button type="button" :disabled="!canMerge" @click="changeParts(1)">Merge</button>
    </div>
    <div class="library-list">
      <p v-if="!shownCards.length">{{ emptyMessage || 'No cards match your search or filters.' }}</p>
      <div
        v-for="card in shownCards"
        :key="card.id"
        class="library-card"
        :class="{ 'external-source': externalSourceCardIds.has(card.id) }"
        :role="card.parts.length > 1 ? 'group' : undefined"
        :aria-label="card.parts.length > 1 ? `${card.subject} parts` : undefined"
      >
        <div class="card-segments" :class="{ 'is-split': card.parts.length > 1 }">
          <button
            v-for="(_, index) in card.parts"
            :key="index"
            type="button"
            :aria-label="segmentLabel(card, index)"
            :aria-pressed="selection?.cardId === card.id && selection.part === (card.parts.length > 1 ? index : null)"
            :class="{ 'is-placed': isPlaced(card.id, index) }"
            :disabled="duplicateCardIds.has(card.id)"
            :draggable="canDrag(card, index)"
            @dragstart="startDrag($event, card, index)"
            @dragend="emit('dragCard', null)"
            @click="inspectCard(card.id, card.parts.length > 1 ? index : null, $event)"
          ></button>
        </div>
        <div class="card-content" aria-hidden="true">
          <span class="card-meta"><span>{{ card.label }}</span><span>{{ duration(totalMinutes(card)) }}</span></span>
          <strong>{{ card.subject }}</strong>
          <span class="card-meta">{{ [card.instructor, card.section].filter(Boolean).join(' · ') }}</span>
          <span v-if="card.roomId" class="card-meta">{{ scheduleRoomName(card.roomId) }}</span>
          <span v-else-if="card.externalVenue || assessmentExternalVenue(card)" class="card-meta">{{ (card.externalVenue ?? assessmentExternalVenue(card))?.name }}</span>
          <span v-if="placedParts.has(card.id)" class="card-placement-label">
            {{ placementLabel(card, placedParts) }}
          </span>
          <span v-if="cardLocked(card)" class="card-placement-label">Locked</span>
        </div>
      </div>
    </div>
    <div v-if="internal" class="card-library-filters card-library-resource-filters" role="group" aria-label="Premade card filters">
      <select v-model="sectionFilter" aria-label="Filter cards by section" :disabled="!filterOptions.sections.length">
        <option value="">Section</option>
        <option v-for="name in filterOptions.sections" :key="name">{{ name }}</option>
      </select>
      <select v-model="facultyFilter" aria-label="Filter cards by faculty" :disabled="!filterOptions.faculty.length">
        <option value="">Faculty</option>
        <option v-for="name in filterOptions.faculty" :key="name">{{ name }}</option>
      </select>
    </div>
  </section>
</template>

<style scoped src="../../css/premade-card-library.css"></style>
