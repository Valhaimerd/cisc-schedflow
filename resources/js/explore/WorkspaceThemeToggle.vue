<script setup lang="ts">
import { computed } from "vue";
import { setTheme, theme } from "../theme";
import WorkspaceNavIcon from "./WorkspaceNavIcon.vue";

const nextTheme = computed(() => theme.value === "dark" ? "light" : "dark");
const label = computed(() => `Switch to ${nextTheme.value} mode`);
</script>

<template>
  <button type="button" class="overlay-toggle workspace-theme-toggle" :aria-label="label" :title="label"
    @click="setTheme(nextTheme)">
    <WorkspaceNavIcon :name="nextTheme === 'dark' ? 'moon' : 'sun'" />
  </button>
</template>
