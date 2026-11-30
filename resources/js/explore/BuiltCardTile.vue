<script setup lang="ts">
import { placementLabel, placementStatus, type PlacedParts } from "./card-placement";
import { duration, totalMinutes, type PreviewCard } from "./preview-schedule";
import { isExternalSourceCard } from "./schedule-sources";

defineProps<{
  card: PreviewCard;
  code?: string;
  person: string;
  venue: string;
  placedParts: PlacedParts;
  selected: boolean;
}>();
</script>

<template>
  <button type="button" class="built-card" :class="{ 'external-source': isExternalSourceCard(card) }"
    :data-placement="placementStatus(card, placedParts)" :aria-pressed="selected">
    <span class="built-card-code"><span>{{ code }}</span><span>{{ duration(totalMinutes(card)) }}</span></span>
    <strong :title="card.subject">{{ card.subject }}</strong>
    <span :title="person">{{ person }}</span>
    <span :title="card.section">{{ card.section }}</span>
    <span class="built-card-venue" :title="venue">{{ venue }}</span>
    <span class="built-card-status">{{ placementLabel(card, placedParts) }}</span>
  </button>
</template>
