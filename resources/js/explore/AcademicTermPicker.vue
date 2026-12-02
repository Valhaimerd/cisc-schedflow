<script setup lang="ts">
import { computed, nextTick, shallowRef, useId, useTemplateRef, watch } from "vue";
import { academicYearLabel, semesterLabels, type PreviewTerm } from "./academic-terms";

const props = defineProps<{
  term: PreviewTerm;
  terms: readonly PreviewTerm[];
  disabled?: boolean;
  loading?: boolean;
}>();
const emit = defineEmits<{ select: [term: PreviewTerm] }>();

const wrapper = useTemplateRef<HTMLElement>("wrapper");
const trigger = useTemplateRef<HTMLButtonElement>("trigger");
const menu = useTemplateRef<HTMLElement>("menu");
const menuId = useId();
const open = shallowRef(false);
const year = shallowRef<number>();
const animateStep = shallowRef(false);
const years = computed(() => [...new Set(props.terms.map((term) => term.year))]);
const termsForYear = computed(() => props.terms.filter((term) => term.year === year.value));
const disabled = computed(() => props.disabled || !years.value.length);
const label = computed(() => {
  const { year, semester } = props.term;
  return `${academicYearLabel(year)} · ${semester === 3 ? "Midyear" : `Sem ${semester}`}`;
});

function options() {
  return Array.from(menu.value?.querySelectorAll<HTMLButtonElement>("[data-term-option]") ?? []);
}

async function focusStep() {
  await nextTick();
  if (!open.value) return;
  const buttons = options();
  (buttons.find((button) => button.hasAttribute("aria-current")) ?? buttons[0])?.focus({ preventScroll: true });
}

function showStep(selectedYear: number | undefined, animate = true) {
  year.value = selectedYear;
  animateStep.value = animate;
  void focusStep();
}

function toggle() {
  open.value = !open.value;
  if (open.value) showStep(undefined, false);
}

function close(restoreFocus = false) {
  open.value = false;
  if (restoreFocus) trigger.value?.focus({ preventScroll: true });
}

function select(term: PreviewTerm) {
  emit("select", term);
  close(true);
}

function dismissOnEscape(event: KeyboardEvent) {
  if (!open.value) return;
  event.stopPropagation();
  event.preventDefault();
  close(true);
}

function dismissOnBlur(event: FocusEvent) {
  if (event.relatedTarget instanceof Node && !wrapper.value?.contains(event.relatedTarget)) close();
}

function moveFocus(direction: -1 | 1) {
  const buttons = options();
  if (!buttons.length) return;
  const index = buttons.findIndex((button) => button === document.activeElement);
  const next = index === -1 && direction === -1 ? buttons.length - 1 : (index + direction + buttons.length) % buttons.length;
  buttons[next]?.focus();
}

watch(open, (isOpen, _, onCleanup) => {
  if (!isOpen) return;
  const dismissOutside = (event: PointerEvent) => {
    if (event.target instanceof Node && !wrapper.value?.contains(event.target)) close();
  };
  document.addEventListener("pointerdown", dismissOutside, true);
  onCleanup(() => document.removeEventListener("pointerdown", dismissOutside, true));
});

watch([disabled, years], ([blocked, choices]) => {
  if (blocked) close();
  else if (open.value && year.value !== undefined && !choices.includes(year.value)) showStep(undefined, false);
});
</script>

<template>
  <div ref="wrapper" class="academic-term-picker" @keydown.esc="dismissOnEscape" @focusout="dismissOnBlur">
    <button ref="trigger" type="button" class="academic-term-trigger" :aria-label="`Academic term, ${label}`"
      :aria-description="semesterLabels[term.semester]" :aria-expanded="open" :aria-controls="menuId"
      :disabled="disabled" :data-loading="loading || undefined" @click="toggle">
      {{ label }} <span class="term-chevron" aria-hidden="true"></span>
    </button>
    <Transition name="workspace-picker">
      <div v-show="open" :id="menuId" ref="menu" :inert="!open" class="academic-term-menu" role="group"
        aria-label="Choose academic term" @keydown.up.prevent="moveFocus(-1)" @keydown.down.prevent="moveFocus(1)">
        <div :key="year ?? 'years'" class="term-step"
          :class="{ 'term-step-animated': animateStep, 'term-step-years': year === undefined }">
          <div class="term-step-heading">
            <button v-if="year !== undefined" type="button" class="term-back" aria-label="Back to academic years" @click="showStep(undefined)">
              <span class="term-chevron" aria-hidden="true"></span>
            </button>
            <strong>{{ year === undefined ? "Academic year" : academicYearLabel(year) }}</strong>
          </div>
          <div v-if="year === undefined" class="term-options" role="group" aria-label="Academic years">
            <button v-for="choice in years" :key="choice" type="button" data-term-option
              :aria-current="choice === term.year || undefined" @click="showStep(choice)">
              {{ academicYearLabel(choice) }} <span class="term-chevron" aria-hidden="true"></span>
            </button>
          </div>
          <div v-else class="term-options" role="group" aria-label="Semesters">
            <button v-for="choice in termsForYear" :key="choice.semester" type="button" data-term-option
              :aria-current="choice.year === term.year && choice.semester === term.semester || undefined" @click="select(choice)">
              {{ semesterLabels[choice.semester] }}
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.academic-term-picker {
  position: relative;
  color: var(--app-text, var(--ink));
}

.academic-term-picker button {
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: inherit;
  font: inherit;
  cursor: pointer;
}

.academic-term-picker button:enabled:hover,
.academic-term-trigger[aria-expanded="true"] { background: var(--app-hover, var(--app-hover)); }
.academic-term-picker button:disabled { cursor: default; }

.academic-term-picker .academic-term-trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  min-height: 44px;
  inline-size: 12.5em;
  padding-inline: 10px;
  font: 700 var(--canvas-nav-size)/1.2 Manrope, system-ui, sans-serif;
  white-space: nowrap;
}

.term-chevron {
  flex: none;
  inline-size: 7px;
  block-size: 7px;
  border: solid currentColor;
  border-width: 0 1px 1px 0;
  transform: translateY(-2px) rotate(45deg);
}

.academic-term-trigger[aria-expanded="true"] .term-chevron { transform: translateY(2px) rotate(225deg); }
.term-options .term-chevron { transform: rotate(-45deg); }
.term-back .term-chevron { transform: rotate(135deg); }

.academic-term-menu {
  position: absolute;
  z-index: 51;
  inset-inline-end: 0;
  inset-block-end: calc(100% + var(--dropdown-gap));
  inline-size: max(100%, 11rem);
  max-inline-size: calc(100vw - 24px);
  padding: var(--dropdown-padding);
  border: 1px solid var(--app-line, var(--line));
  border-radius: 10px;
  background: var(--app-surface, #fff);
  box-shadow: var(--dropdown-shadow);
  font-size: var(--canvas-nav-size);
  overflow: clip;
}

.term-step-heading {
  display: flex;
  align-items: center;
  min-height: 36px;
  gap: 4px;
  padding-inline: 6px;
  color: var(--app-muted, var(--app-muted));
}

.term-step-heading .term-back {
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  color: var(--app-text, var(--ink));
}

.term-options {
  display: grid;
  gap: 2px;
  max-block-size: min(42dvh, 15rem);
  padding: 2px;
  overflow-y: auto;
  overscroll-behavior: contain;
}

.term-options button {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  min-height: 36px;
  padding: 6px 8px;
  text-align: start;
}

.term-options button[aria-current="true"] {
  background: var(--app-selected, var(--dropdown-selected));
  font-weight: 750;
}

.term-options button:focus-visible { outline-offset: -2px; }

@media (pointer: coarse) {
  .term-options button { min-height: 44px; }
  .term-step-heading .term-back { width: 44px; height: 44px; }
}

@media (prefers-reduced-motion: no-preference) {
  .academic-term-menu.workspace-picker-enter-active,
  .academic-term-menu.workspace-picker-leave-active { transform-origin: bottom; }
  .academic-term-menu.workspace-picker-enter-from,
  .academic-term-menu.workspace-picker-leave-to { transform: translateY(4px) scaleY(.97); }
  .academic-term-trigger .term-chevron { transition: transform 150ms ease; }

  .term-step-animated { animation: term-step-slide-in 180ms cubic-bezier(.2, .65, .3, 1) both; }
  .term-step-years { --term-step-offset: -12px; }

  @keyframes term-step-slide-in {
    from {
      opacity: .45;
      transform: translateX(var(--term-step-offset, 12px));
    }
  }
}
</style>
