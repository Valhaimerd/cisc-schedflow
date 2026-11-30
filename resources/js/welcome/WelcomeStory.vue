<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, shallowRef, useTemplateRef } from "vue";

const { scrollToPosition } = defineProps<{ scrollToPosition: (top: number) => void }>();
const states = [
  {
    id: "floor",
    button: "Choose a floor",
    title: "Choose a floor",
    room: "Ground floor",
    symbol: "↑",
    time: "Ground floor or Second floor",
    description: "The floor buttons sit above the map.",
    footer: "Both levels are available.",
    pill: "Floor controls",
    instructions: "Use the buttons above the floor plan to switch between the building’s two levels.",
  },
  {
    id: "room",
    button: "Select a room",
    title: "Select a room",
    room: "Conference Room",
    symbol: "◎",
    time: "Highlighted on the map",
    description: "Click, tap, or press Enter or Space.",
    footer: "Press Escape to clear the selection.",
    pill: "Room selected",
    instructions: "Click or tap a labeled room to highlight it. On a keyboard, tab to the room and press Enter or Space.",
  },
  {
    id: "fit",
    button: "Fit building",
    title: "Fit the building",
    room: "Full floor plan",
    symbol: "↻",
    time: "Fit building",
    description: "Reset zoom and position.",
    footer: "The whole floor is visible again.",
    pill: "100% zoom",
    instructions: "After zooming or dragging the map, use Fit building to see the whole floor again.",
  },
];

const journey = useTemplateRef<HTMLElement>("journey");
const active = shallowRef(0);
const preview = computed(() => states[active.value]);
const observation = new AbortController();
let steps: HTMLElement[] = [];
let frame = 0;

function chooseStep(index: number) {
  const step = steps[index];
  if (!step) return;
  active.value = index;
  const rect = step.getBoundingClientRect();
  scrollToPosition(scrollY + rect.top + rect.height * 0.5 - storyAnchor());
}

function storyAnchor() {
  return innerHeight * (innerWidth <= 760 ? 0.77 : 0.55);
}

function updateScrollStep() {
  frame = 0;
  const anchor = storyAnchor();
  let distance = Infinity;
  steps.forEach((step, index) => {
    const rect = step.getBoundingClientRect();
    const delta = Math.abs(rect.top + rect.height * 0.5 - anchor);
    if (delta < distance) {
      distance = delta;
      active.value = index;
    }
  });
}

function scheduleUpdate() {
  if (!frame) frame = requestAnimationFrame(updateScrollStep);
}

onMounted(() => {
  if (!journey.value) return;
  steps = [...journey.value.querySelectorAll<HTMLElement>("[data-step]")];
  const { signal } = observation;
  window.addEventListener("scroll", scheduleUpdate, { passive: true, signal });
  window.addEventListener("resize", scheduleUpdate, { signal });
  updateScrollStep();
});

onBeforeUnmount(() => {
  observation.abort();
  cancelAnimationFrame(frame);
});
</script>

<template>
  <section id="workflow" ref="journey" class="journey" aria-labelledby="journey-title">
    <div class="wrap journey-grid">
      <div class="journey-visual">
        <h2 id="journey-title">Using the map</h2>
        <div class="story-demo">
          <div class="demo-top">
            <strong id="demo-title">{{ preview.title }}</strong>
            <span>Map controls</span>
          </div>
          <div class="demo-details">
            <div><small>Building</small><strong>CISC</strong></div>
            <div><small>Map view</small><strong>{{ preview.room }}</strong></div>
          </div>
          <div class="demo-time">
            <span class="check" aria-hidden="true">{{ preview.symbol }}</span>
            <div><strong>{{ preview.time }}</strong><small>{{ preview.description }}</small></div>
          </div>
          <div class="demo-status">
            <span>{{ preview.footer }}</span>
            <span class="status-pill">{{ preview.pill }}</span>
          </div>
        </div>
        <div class="step-indicators" aria-label="Map controls">
          <button
            v-for="(step, index) in states"
            :key="step.id"
            type="button"
            :aria-current="active === index ? 'step' : undefined"
            @click="chooseStep(index)"
          >
            {{ step.button }}
          </button>
        </div>
      </div>
      <div class="journey-steps">
        <article
          v-for="(step, index) in states"
          :id="`step-${step.id}`"
          :key="step.id"
          class="story-step"
          :data-step="index"
        >
          <h3>{{ step.title }}.</h3>
          <p>{{ step.instructions }}</p>
        </article>
      </div>
    </div>
  </section>
</template>
