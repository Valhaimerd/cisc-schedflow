<script setup lang="ts">
import { computed, useId } from "vue";

const props = defineProps<{ floor: 0 | 1 }>();
const mask = `floor-walls-${useId()}`;
const image = computed(() => props.floor === 0 ? "/floor-plans/ground-floor" : "/floor-plans/second-floor");
</script>

<template>
  <g aria-hidden="true" pointer-events="none">
    <defs>
      <mask :id="mask" x="0" y="0" width="1536" height="1024" maskUnits="userSpaceOnUse">
        <image :href="`${image}-walls.png`" width="1536" height="1024" />
      </mask>
    </defs>
    <image class="floor-plan-wash" :href="`${image}.png`" width="1536" height="1024" />
    <rect class="floor-plan-outline" width="1536" height="1024" :mask="`url(#${mask})`" />
  </g>
</template>

<style scoped>
mask { mask-type: alpha; }
.floor-plan-wash { filter: grayscale(1); opacity: .15; }
.floor-plan-outline { fill: var(--map-wall); }
</style>
