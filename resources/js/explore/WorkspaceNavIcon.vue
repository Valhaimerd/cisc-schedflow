<script setup lang="ts">
const paths = {
  calendar: "M8 3v4m8-4v4M4 10h16M8 14h2m4 0h2m-8 3h2m4 0h2M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z",
  assessment: "M8 3v4m8-4v4M4 10h16M9 15l2 2 4-4M6 5h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z",
  view: "M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z",
  edit: "m4 20 4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Zm11-13 3 3",
  fit: "M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5M12 10v4m-2-2h4",
  builder: "M4 9h16M10 9v11M6 4h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z",
  classBuilder: "M4 7h16M4 12h16M4 17h16M9 5v4m6 1v4m-5 1v4",
  account: "M12 4.8a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4ZM5 20v-1.5a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5V20",
  info: "M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm0 8v5m0-8h.01",
  finalize: "M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-4 9 2.5 2.5L16 9",
  publish: "M12 16V4m-4 4 4-4 4 4M5 15v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4",
  close: "m6 6 12 12M18 6 6 18",
} as const;

defineProps<{ name: keyof typeof paths }>();
</script>

<template>
  <svg class="workspace-nav-icon" :data-icon="name" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path :d="paths[name]" />
  </svg>
</template>
