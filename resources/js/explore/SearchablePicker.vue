<script setup lang="ts">
import { computed, nextTick, shallowRef, useId, useTemplateRef, watch } from "vue";

type Choice = { id: string; label: string };
const props = defineProps<{
  choices: readonly Choice[]; label: string; placeholder: string; emptyMessage: string;
  disabled?: boolean; clearSelection?: boolean; listLabel?: string; floating?: boolean;
}>();
const selected = defineModel<string>({ required: true });
const input = useTemplateRef<HTMLInputElement>("input");
const menu = useTemplateRef<HTMLElement>("menu");
const listId = useId();
const opened = shallowRef(false);
const query = shallowRef("");
const activeIndex = shallowRef(-1);
const selection = computed(() => props.choices.find(({ id }) => id === selected.value));
const options = computed(() => {
  const terms = query.value.trim().toLowerCase().split(/\s+/);
  const matches = props.choices.filter(({ label }) => terms.every((term) => label.toLowerCase().includes(term)));
  return props.clearSelection && selection.value && terms[0] === "" ? [{ id: "", label: "Clear selection" }, ...matches] : matches;
});
const activeOption = computed(() => options.value[activeIndex.value]);

watch(() => props.disabled, (disabled) => { if (disabled) close(); });
watch(() => props.floating && opened.value && !props.disabled, (visible, _, onCleanup) => {
  if (!visible) return;
  const viewport = window.visualViewport;
  let frame = 0;
  const update = () => {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(positionMenu);
  };
  positionMenu();
  document.addEventListener("scroll", update, true);
  window.addEventListener("resize", update);
  viewport?.addEventListener("resize", update);
  viewport?.addEventListener("scroll", update);
  onCleanup(() => {
    cancelAnimationFrame(frame);
    document.removeEventListener("scroll", update, true);
    window.removeEventListener("resize", update);
    viewport?.removeEventListener("resize", update);
    viewport?.removeEventListener("scroll", update);
  });
}, { flush: "post" });
defineExpose({ focus: () => input.value?.focus({ preventScroll: true }) });

function positionMenu() {
  const anchor = input.value;
  const popup = menu.value;
  if (!anchor || !popup) return;
  const rect = anchor.getBoundingClientRect();
  const scrollBounds = anchor.closest(".builder-scroll")?.getBoundingClientRect();
  if (!rect.height || (scrollBounds && (rect.bottom <= scrollBounds.top || rect.top >= scrollBounds.bottom))) {
    close();
    return;
  }

  const { clientHeight, clientWidth } = document.documentElement;
  const viewport = window.visualViewport;
  const top = viewport?.offsetTop ?? 0;
  const left = viewport?.offsetLeft ?? 0;
  const bottom = Math.min(clientHeight, top + (viewport?.height ?? clientHeight));
  const right = Math.min(clientWidth, left + (viewport?.width ?? clientWidth));
  const gap = Number.parseFloat(getComputedStyle(anchor).getPropertyValue("--dropdown-gap")) || 4;
  const inset = 8;
  const above = rect.top - top - gap - inset;
  const below = bottom - rect.bottom - gap - inset;
  const opensAbove = below < 134 && above > below;
  const start = Math.max(rect.left, left + inset);
  popup.dataset.placement = opensAbove ? "above" : "below";
  Object.assign(popup.style, {
    left: `${start}px`,
    width: `${Math.max(0, Math.min(rect.right, right - inset) - start)}px`,
    top: opensAbove ? "auto" : `${rect.bottom + gap}px`,
    bottom: opensAbove ? `${clientHeight - rect.top + gap}px` : "auto",
    visibility: "visible",
  });
  popup.style.setProperty("--picker-available-height", `${Math.max(0, (opensAbove ? above : below) - 2)}px`);
}

function optionId(index: number) {
  return `${listId}-${index}`;
}

function open() {
  if (props.floating && !opened.value && menu.value) menu.value.style.visibility = "hidden";
  opened.value = true;
}

function close() {
  opened.value = false;
  query.value = "";
  activeIndex.value = -1;
}

function search(event: Event) {
  query.value = (event.currentTarget as HTMLInputElement).value;
  activeIndex.value = -1;
  open();
}

function select(id: string) {
  selected.value = id;
  close();
}

async function navigate(direction: number) {
  open();
  const count = options.value.length;
  if (!count) return;
  const index = activeIndex.value === -1 ? (direction === 1 ? 0 : count - 1) : (activeIndex.value + direction + count) % count;
  activeIndex.value = index;
  await nextTick();
  document.getElementById(optionId(index))?.scrollIntoView({ block: "nearest" });
}

function choose() {
  if (!opened.value) return;
  const option = activeOption.value ?? (options.value.length === 1 ? options.value[0] : undefined);
  if (option) select(option.id);
}

function escape(event: KeyboardEvent) {
  if (!opened.value) return;
  event.stopPropagation();
  event.preventDefault();
  close();
}
</script>

<template>
  <div class="searchable-picker">
    <div class="searchable-picker-input">
      <input
        ref="input" type="text" role="combobox" :aria-label="label" aria-autocomplete="list" :aria-controls="listId"
        :aria-expanded="opened && !disabled" :aria-activedescendant="opened && activeOption ? optionId(activeIndex) : undefined"
        :value="opened ? query : selection?.label ?? ''" :disabled="disabled"
        :placeholder="placeholder" autocomplete="off" spellcheck="false"
        @focus="open" @click="open" @blur="close" @input="search"
        @keydown.down.prevent="navigate(1)" @keydown.up.prevent="navigate(-1)" @keydown.enter.prevent="choose" @keydown.esc="escape"
      />
    </div>
    <Teleport to=".canvas-area" :disabled="!floating">
      <Transition name="workspace-picker">
        <div v-show="opened && !disabled" ref="menu" :inert="!opened || disabled"
          class="searchable-picker-menu" :class="{ 'searchable-picker-floating': floating }">
          <ul :id="listId" role="listbox" :aria-label="listLabel ?? label" class="searchable-picker-options">
            <li v-for="(option, index) in options" :id="optionId(index)" :key="option.id" role="option"
              :aria-selected="activeOption ? index === activeIndex : option.id === selected"
              @mousedown.prevent @click="select(option.id)"
            >{{ option.label }}</li>
          </ul>
          <p v-if="!options.length" role="status">{{ emptyMessage }}</p>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped>
.searchable-picker { position: relative; min-width: 0; }
.searchable-picker-input { position: relative; }
.searchable-picker-input::after {
  position: absolute;
  inset: 50% 13px auto auto;
  width: 7px;
  height: 7px;
  transform: translateY(-70%) rotate(45deg);
  border: solid currentColor;
  border-width: 0 1px 1px 0;
  pointer-events: none;
  content: "";
}

.searchable-picker-input:has(input[aria-expanded="true"])::after {
  transform: translateY(-25%) rotate(225deg);
}

@media (prefers-reduced-motion: no-preference) {
  .searchable-picker-input::after { transition: transform 160ms ease; }
}

.searchable-picker input {
  width: 100%;
  min-height: 40px;
  padding: 6px 28px 6px 9px;
  border: 1px solid var(--line);
  border-radius: 7px;
  background: var(--app-surface);
  color: inherit;
  font: inherit;
  text-overflow: ellipsis;
}

.searchable-picker input:focus-visible { outline: 2px solid var(--app-focus); outline-offset: 2px; }
.searchable-picker-menu {
  position: absolute;
  z-index: 2;
  inset-inline: 0;
  inset-block-start: calc(100% + var(--dropdown-gap));
  border: 1px solid var(--line);
  border-radius: 7px;
  background: var(--app-surface);
  box-shadow: var(--dropdown-shadow);
}

.searchable-picker-options {
  max-height: clamp(60px, calc(100cqh - 88px), 200px);
  margin: 0;
  padding: var(--dropdown-padding);
  overflow-y: auto;
  overscroll-behavior: contain;
  list-style: none;
}

.searchable-picker-options:empty { display: none; }

.searchable-picker-floating {
  position: fixed;
  z-index: 5;
  inset: auto;
  visibility: hidden;
}

.searchable-picker-floating .searchable-picker-options {
  max-height: min(132px, var(--picker-available-height, 132px));
}

@media (prefers-reduced-motion: no-preference) {
  .searchable-picker-floating[data-placement="above"] {
    transform-origin: bottom;
  }
  .searchable-picker-floating[data-placement="above"].workspace-picker-enter-from,
  .searchable-picker-floating[data-placement="above"].workspace-picker-leave-to {
    transform: translateY(4px) scaleY(.97);
  }
}

.searchable-picker-options li {
  min-block-size: 32px;
  padding: 6px 8px;
  border-radius: 4px;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.searchable-picker-options li[aria-selected="true"] { background: var(--dropdown-selected); }
.searchable-picker-options li:hover { background: var(--app-hover); }
.searchable-picker-menu p { margin: 0; padding: 7px 9px; font-size: 12px; }

@media (pointer: coarse) {
  .searchable-picker { font-size: 16px; }
  .searchable-picker input, .searchable-picker-options li { min-height: 44px; }
  .searchable-picker-options li { padding-block: 10px; }
}
</style>
