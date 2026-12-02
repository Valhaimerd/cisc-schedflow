<script setup lang="ts">
import { shallowRef, watch } from "vue";

const props = defineProps<{ label: string; lower: number; upper: number }>();
const value = defineModel<number>({ required: true });
const digits = shallowRef(String(value.value));
watch(value, (number) => { digits.value = String(number); });

function read(event: Event) {
  const input = event.currentTarget as HTMLInputElement;
  const cursor = input.selectionStart ?? input.value.length;
  const cleaned = input.value.replace(/[^0-9]/g, "").slice(0, 2);
  if (input.value !== cleaned) {
    const position = Math.min(cleaned.length, input.value.slice(0, cursor).replace(/[^0-9]/g, "").length);
    input.value = cleaned;
    input.setSelectionRange(position, position);
  }
  digits.value = cleaned;
}

function commit() {
  const number = digits.value === "" ? value.value : Number(digits.value);
  const bounded = Math.min(props.upper, Math.max(props.lower, number));
  digits.value = String(bounded);
  value.value = bounded;
}
</script>

<template>
  <input type="text" inputmode="numeric" maxlength="2" autocomplete="off" :aria-label="label"
    :value="digits" @input="read" @blur="commit" @keydown.enter="commit" />
</template>
