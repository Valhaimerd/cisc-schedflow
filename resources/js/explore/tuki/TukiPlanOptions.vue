<script setup lang="ts">
import type { PlanningResult } from "./tuki-planning";

defineProps<{ plan: PlanningResult; selectable?: boolean; busy?: boolean }>();
const emit = defineEmits<{ select: [optionId: string, trigger: MouseEvent] }>();
</script>

<template>
  <div class="tuki-plan-options" aria-label="Timetable options">
    <p v-if="plan.searchLimited">The search stopped at its limit. These options use the slots it checked.</p>
    <p v-if="!plan.requestedParts.length">There are no loaded class parts in this plan.</p>
    <p v-else-if="!plan.options.length">No feasible timetable options were found.</p>
    <details v-for="(option, index) in plan.requestedParts.length ? plan.options : []" :key="option.id" :open="index === 0 && plan.section !== null">
      <summary>Option {{ index + 1 }} · {{ option.placed }} of {{ plan.requestedParts.length }} parts placed</summary>
      <template v-if="option.moveLabels?.length">
        <strong>{{ option.moveLabels.length }} existing {{ option.moveLabels.length === 1 ? 'booking would move' : 'bookings would move' }}</strong>
        <ul aria-label="Existing bookings that would move">
          <li v-for="move in option.moveLabels" :key="move.id">
            <strong>{{ move.label }}</strong><br>From {{ move.before }}<br>To {{ move.after }}
          </li>
        </ul>
      </template>
      <small>{{ option.alreadyPlaced }} already placed · {{ option.newlyPlaced }} new · {{ option.outstanding.length }} outstanding</small>
      <ul v-if="option.placements.length" aria-label="Proposed placements">
        <li v-for="(placement, row) in option.placements" :key="row">{{ placement }}</li>
      </ul>
      <ul v-if="option.outstanding.length" aria-label="Outstanding parts">
        <li v-for="part in option.outstanding" :key="part.cardId + ':' + part.part">
          {{ part.label }} · {{ part.section }} · {{ part.reason }}
        </li>
      </ul>
      <button v-if="selectable && (option.newlyPlaced || option.moveLabels?.length)" type="button" :disabled="busy"
        @click="emit('select', option.id, $event)">
        {{ busy ? 'Staging…' : 'Stage option ' + (index + 1) + ' for review' }}
      </button>
    </details>
    <details v-if="plan.fixed.length">
      <summary>Fixed commitments ({{ plan.fixed.length }})</summary>
      <ul>
        <li v-for="booking in plan.fixed" :key="booking.id">
          {{ booking.label }} · {{ booking.section }} · {{ booking.roomLabel }}<template v-if="booking.timeLabel"> · {{ booking.timeLabel }}</template>
        </li>
      </ul>
    </details>
    <details v-if="plan.unknownExternal.length">
      <summary>Unconfirmed external coverage ({{ plan.unknownExternal.length }})</summary>
      <ul>
        <li v-for="part in plan.unknownExternal" :key="part.cardId + ':' + part.part">{{ part.label }} · {{ part.section }} · {{ part.reason }}</li>
      </ul>
    </details>
  </div>
</template>

<style scoped>
.tuki-plan-options { display: grid; gap: .5rem; min-width: 0; overflow-wrap: anywhere; }
details { border: 1px solid var(--app-line); border-radius: .5rem; padding: .5rem .625rem; }
summary { cursor: pointer; font-weight: 600; }
details > strong, small { display: block; margin-block-start: .375rem; }
small { color: var(--app-muted); }
ul { margin: .375rem 0 0; padding-inline-start: 1.15rem; }
li + li { margin-top: .25rem; }
button { margin-block-start: .5rem; min-height: 36px; }
</style>
