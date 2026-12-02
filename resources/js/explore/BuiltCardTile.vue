<script setup lang="ts">
import { computed } from "vue";
import type { CardPreview, CardPreviewTrigger } from "./CardDetailsPreview.vue";
import { placementLabel, placementStatus, type PlacedParts } from "./card-placement";
import { duration, totalMinutes, type PreviewCard } from "./preview-schedule";
import { isExternalSourceCard } from "./schedule-sources";

const props = defineProps<{
  card: PreviewCard;
  code?: string;
  person: string;
  venue: string;
  placedParts: PlacedParts;
  selected: boolean;
  pending?: "save" | "remove";
  preview: CardPreviewTrigger;
}>();

const cardDuration = computed(() => duration(totalMinutes(props.card)));
const placement = computed(() => placementLabel(props.card, props.placedParts));
const status = computed(() => props.pending === "remove" ? "Removing…" : props.pending ? "Saving…"
  : props.card.standardTemplate ? "Needs faculty" : placement.value);
const accessibleName = computed(() => [
  props.code, cardDuration.value, props.card.subject, props.person, props.card.section, props.venue, status.value,
].filter(Boolean).join(" "));
const details = computed<CardPreview>(() => {
  const { card, code, person, venue } = props;
  const rows: [string, string][] = [];
  if (code) rows.push(["Subject code", code]);
  if (card.assessmentType) rows.push(["Assessment type", card.assessmentType]);
  rows.push(
    [card.mode === "exam" ? "Proctor" : "Faculty", card.mode === "exam" ? card.proctor || "Needs proctor" : person || "—"],
    ["Section", card.section || "—"],
    ["Venue", venue],
    ["Duration", cardDuration.value],
    ["Placement", placement.value],
  );
  return { id: card.id, name: card.subject, details: rows };
});
</script>

<template>
  <button type="button" class="built-card" :class="{ 'external-source': isExternalSourceCard(card) }"
    :data-pending="pending" :data-placement="pending ? undefined : placementStatus(card, placedParts)" :aria-pressed="selected"
    :aria-label="accessibleName" :aria-busy="!!pending || undefined" :disabled="!!pending" v-bind="pending ? {} : preview(details)">
    <span class="built-card-code"><span>{{ code }}</span><span>{{ cardDuration }}</span></span>
    <strong>{{ card.subject }}</strong>
    <span class="built-card-status">{{ status }}</span>
    <span v-if="pending" class="card-save-spinner" aria-hidden="true"></span>
  </button>
</template>
