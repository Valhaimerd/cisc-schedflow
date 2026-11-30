<script setup lang="ts">
import { computed, nextTick, shallowRef, useId } from "vue";
import type { ProgramSetup } from "./class-builder";

const props = defineProps<{ programs: readonly ProgramSetup[]; disabled: boolean }>();
const selected = defineModel<string>({ required: true });
const listId = useId();
const opened = shallowRef(false);
const query = shallowRef("");
const activeIndex = shallowRef(-1);
const selection = computed(() => props.programs.find(({ code }) => code === selected.value));
const options = computed(() => {
  const terms = query.value.trim().toLowerCase().split(/\s+/);
  const matches = props.programs.filter((program) => terms.every((term) => programLabel(program).toLowerCase().includes(term)));
  return selection.value && terms[0] === "" ? [{ code: "", name: "Clear selection" }, ...matches] : matches;
});
const activeOption = computed(() => options.value[activeIndex.value]);

function programLabel({ code, name }: Pick<ProgramSetup, "code" | "name">) {
  return code ? `${code} · ${name}` : name;
}

function optionId(index: number) {
  return `${listId}-${index}`;
}

function open() {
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

function select(code: string) {
  selected.value = code;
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
  if (option) select(option.code);
}

function escape(event: KeyboardEvent) {
  if (!opened.value) return;
  event.stopPropagation();
  event.preventDefault();
  close();
}
</script>

<template>
  <div class="class-program-picker">
    <div class="class-program-input">
      <input
        type="text" role="combobox" aria-label="Other program" aria-autocomplete="list" :aria-controls="listId"
        :aria-expanded="opened && !disabled" :aria-activedescendant="opened && activeOption ? optionId(activeIndex) : undefined"
        :value="opened ? query : selection ? programLabel(selection) : ''" :disabled="disabled"
        placeholder="Choose or search a program" autocomplete="off" spellcheck="false"
        @focus="open" @click="open" @blur="close" @input="search"
        @keydown.down.prevent="navigate(1)" @keydown.up.prevent="navigate(-1)" @keydown.enter.prevent="choose" @keydown.esc="escape"
      />
    </div>
    <Transition name="workspace-picker">
    <div v-show="opened && !disabled" :inert="!opened || disabled" class="class-program-menu">
      <ul :id="listId" role="listbox" aria-label="Programs" class="class-program-options">
        <li v-for="(option, index) in options" :id="optionId(index)" :key="option.code" role="option"
          :aria-selected="activeOption ? index === activeIndex : option.code === selected"
          @mousedown.prevent @click="select(option.code)"
        >{{ programLabel(option) }}</li>
      </ul>
      <p v-if="!options.length" role="status">No programs match.</p>
    </div>
    </Transition>
  </div>
</template>

<style scoped>
.class-program-picker { position: relative; min-width: 0; }
.class-program-input { position: relative; }
.class-program-input::after {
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

.class-program-input:has(input[aria-expanded="true"])::after {
  transform: translateY(-25%) rotate(225deg);
}

@media (prefers-reduced-motion: no-preference) {
  .class-program-input::after { transition: transform 160ms ease; }
}

.class-program-picker input {
  width: 100%;
  min-height: 40px;
  padding: 6px 28px 6px 9px;
  border: 1px solid var(--line);
  border-radius: 7px;
  background: #fff;
  color: inherit;
  font: inherit;
  text-overflow: ellipsis;
}

.class-program-picker input:focus-visible { outline: 2px solid var(--ink); outline-offset: 2px; }
.class-program-menu {
  position: absolute;
  z-index: 2;
  inset-inline: 0;
  inset-block-start: calc(100% + var(--dropdown-gap));
  border: 1px solid var(--line);
  border-radius: 7px;
  background: #fff;
  box-shadow: var(--dropdown-shadow);
}

.class-program-options {
  max-height: clamp(60px, calc(100cqh - 88px), 200px);
  margin: 0;
  padding: var(--dropdown-padding);
  overflow-y: auto;
  overscroll-behavior: contain;
  list-style: none;
}

.class-program-options:empty { display: none; }
.class-program-options li {
  min-block-size: 32px;
  padding: 6px 8px;
  border-radius: 4px;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.class-program-options li[aria-selected="true"] { background: var(--dropdown-selected); }
.class-program-options li:hover { background: #eef3e9; }
.class-program-menu p { margin: 0; padding: 7px 9px; font-size: 12px; }

@media (pointer: coarse) {
  .class-program-picker { font-size: 16px; }
  .class-program-picker input, .class-program-options li { min-height: 44px; }
  .class-program-options li { padding-block: 10px; }
}
</style>
