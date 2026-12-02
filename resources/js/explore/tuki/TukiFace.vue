<script setup lang="ts">
defineProps<{ speaking?: boolean; animate?: boolean }>();
</script>

<template>
  <svg class="tuki-face" :class="{ 'tuki-float': animate }" viewBox="0 0 453 350" aria-hidden="true" focusable="false"
    :data-pose="speaking ? 'speaking' : 'normal'">
    <use v-show="!speaking" href="/tiko.svg#gecko" />
    <use v-show="speaking" href="/tiko-speaking.svg#gecko" />
  </svg>
</template>

<style scoped>
.tuki-face { width: var(--tuki-face-width, 30px); height: auto; aspect-ratio: 453 / 350; color: inherit; flex: none; }
@media (prefers-reduced-motion: no-preference) {
  .tuki-float { animation: tuki-float 3.2s ease-in-out infinite; }
}
@keyframes tuki-float { 0%, 100% { transform: translateY(1.5px); } 50% { transform: translateY(-1.5px); } }
</style>
