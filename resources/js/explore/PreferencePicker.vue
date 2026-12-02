<script setup lang="ts">
import { computed, nextTick, useTemplateRef } from "vue";
import SearchablePicker from "./SearchablePicker.vue";

type Choice = { id: string; label: string };
const props = defineProps<{
  label: string; placeholder: string; choices: readonly Choice[]; eligible?: readonly Choice[];
  disabled?: boolean; limit?: number;
}>();
const selected = defineModel<string[]>({ required: true });
const picker = useTemplateRef<InstanceType<typeof SearchablePicker>>("picker");
const available = computed(() => (props.eligible ?? props.choices).filter(({ id }) => !selected.value.includes(id)));
const atLimit = computed(() => props.limit !== undefined && selected.value.length >= props.limit);
const chips = computed(() => selected.value.map((id) =>
  props.choices.find((item) => item.id === id) ?? { id, label: `${id} (unavailable)` }));

function add(id: string) {
  if (props.disabled || atLimit.value || !available.value.some((item) => item.id === id)) return;
  selected.value = [...selected.value, id];
}

async function remove(id: string) {
  selected.value = selected.value.filter((item) => item !== id);
  await nextTick();
  picker.value?.focus();
}
</script>

<template>
  <fieldset class="preference-picker">
    <legend>{{ label }}</legend>
    <SearchablePicker ref="picker" model-value="" :label="label" :choices="available"
      :placeholder="atLimit ? 'Section limit reached' : placeholder" :disabled="disabled || atLimit"
      empty-message="No matching choices." floating @update:model-value="add" />
    <p v-if="atLimit" class="picker-limit" role="status">Up to {{ limit }} sections. Remove one to add another.</p>
    <TransitionGroup name="preference-chip" tag="ul" class="preference-chips" :aria-label="`Selected ${label.toLowerCase()}`">
      <li v-for="chip in chips" :key="chip.id">
        <span>{{ chip.label }}</span>
        <button type="button" :disabled="disabled" :aria-label="`Remove ${chip.label}`" @click="remove(chip.id)">×</button>
      </li>
    </TransitionGroup>
  </fieldset>
</template>

<style scoped>
.preference-picker legend { padding-inline: 4px; font-weight: 650; }

.picker-limit { margin: 4px 0 0; font-size: 12px; }

.preference-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding: 0;
  margin: 8px 0 0;
  list-style: none;
}

.preference-chips:empty { margin: 0; }

.preference-chips li {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
  max-width: 100%;
  padding-inline-start: 8px;
  border: 1px solid var(--app-line);
  border-radius: 7px;
  background: var(--app-inset);
  font-size: 12px;
  overflow-wrap: anywhere;
}

.preference-chips li > button {
  display: grid;
  place-content: center;
  min-width: 28px;
  min-height: 30px;
  padding: 0;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: inherit;
  font-family: inherit;
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
}

.preference-chips li > button:hover:enabled { background: var(--app-hover); }

@media (pointer: coarse) {
  .preference-chips li > button { min-width: 44px; min-height: 44px; }
}

@media (prefers-reduced-motion: no-preference) {
  .preference-chip-move, .preference-chip-enter-active, .preference-chip-leave-active {
    transition: opacity 140ms ease, transform 140ms ease;
  }
  .preference-chip-enter-from, .preference-chip-leave-to { opacity: 0; transform: translateY(3px); }
  .preference-chip-leave-active { pointer-events: none; }
}
</style>
