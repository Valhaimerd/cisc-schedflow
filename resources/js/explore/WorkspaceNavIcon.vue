<script setup lang="ts">
const paths = {
  calendar: "M8 3v4m8-4v4M4 10h16M8 14h2m4 0h2m-8 3h2m4 0h2M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z",
  assessment: "M8 3v4m8-4v4M4 10h16M9 15l2 2 4-4M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z",
  view: "M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z",
  edit: "m4 20 4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Zm11-13 3 3",
  fit: "M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5M12 10v4m-2-2h4",
  requirements: "M9 5H6a2 2 0 0 0-2 2v13a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V7a2 2 0 0 0-2-2h-3M9 3h6v4H9zM8 12h8m-8 4h8",
  builder: "M4 9h16M10 9v11M6 4h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z",
  classBuilder: "M4 7h16M4 12h16M4 17h16M9 5v4m6 1v4m-5 1v4",
  account: "M12 4.8a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4ZM5 20v-1.5a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5V20",
  info: "M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm0 8v5m0-8h.01",
  moon: "M20.9 13.35A9 9 0 1 1 10.65 3.1a7 7 0 0 0 10.25 10.25Z",
  sun: "M12 3v2m0 14v2M3 12h2m14 0h2M5.64 5.64l1.42 1.42m9.88 9.88 1.42 1.42m0-12.72-1.42 1.42m-9.88 9.88-1.42 1.42M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z",
  gecko: "M12 4.8c-1.5 0-2.7.3-3.6.8a3.4 3.4 0 0 0-5.3 2.8c0 1.3.6 2.4 1.4 3.2C3.6 12.9 3 14.3 3 15.7c0 3 3.4 5.3 9 5.3s9-2.3 9-5.3c0-1.4-.6-2.8-1.5-4.1.8-.8 1.4-1.9 1.4-3.2a3.4 3.4 0 0 0-5.3-2.8c-.9-.5-2.1-.8-3.6-.8ZM6.8 8.2v1.5m10.4-1.5v1.5M9.4 13.6h.01m5.19 0h.01M7.5 16c2.4 1.6 6.6 1.6 9 0",
  finalize: "M7 10V7a5 5 0 0 1 10 0v3M6 10h12a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Zm6 4v3",
  publish: "M12 16V4m-4 4 4-4 4 4M5 15v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4",
  transfer: "M7 16V3m-4 4 4-4 4 4M17 8v13m-4-4 4 4 4-4",
  close: "m6 6 12 12M18 6 6 18",
} as const;

defineProps<{ name: keyof typeof paths; label?: string }>();
</script>

<template>
  <svg class="workspace-nav-icon" :data-icon="name" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path :d="paths[name]" />
  </svg>
  <span v-if="label" class="workspace-toolbar-label" aria-hidden="true" @click.stop.prevent>{{ label }}</span>
</template>
