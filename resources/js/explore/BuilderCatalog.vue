<script setup lang="ts" generic="Item extends { id: string; name: string; details: readonly (readonly [string, string])[]; added: boolean; duplicate: boolean; origin?: CatalogOrigin; blue?: boolean }">
import { useId, useTemplateRef, watch } from "vue";
import CardDetailsPreview, { type CardPreview } from "./CardDetailsPreview.vue";
import { duplicateCardNotice } from "./card-placement";
import type { CatalogOrigin } from "./card-builder-catalog";
import { revealWorkspaceContent } from "./workspace-motion";

const props = defineProps<{ items: readonly Item[]; category: string; open: boolean; locked: boolean; empty: string; showHint?: boolean }>();
const emit = defineEmits<{ add: [item: Item]; dragstart: [event: DragEvent, item: Item]; dragend: [] }>();
const hintId = useId();
const results = useTemplateRef<HTMLElement>("results");

watch(() => props.category, () => {
  if (props.open) revealWorkspaceContent(results.value, "workspace-catalog-switch");
}, { flush: "post" });

function details(item: Item): CardPreview {
  return { id: item.id, name: item.name, details: item.details, note: item.duplicate ? duplicateCardNotice : undefined };
}

function add(item: Item, close: () => void) {
  if (props.locked || item.duplicate || item.added) return;
  close();
  emit("add", item);
}
</script>

<template>
  <section ref="results" class="builder-scroll catalog-results" aria-label="Component catalog">
    <p v-if="!items.length" class="builder-empty">{{ empty }}</p>
    <p v-else-if="showHint" :id="hintId" class="catalog-hint">
      <span class="catalog-mouse-hint">Hover for details. Double-click or press Enter to add.</span>
      <span class="catalog-touch-hint">Tap for details. Tap the same card again to add.</span>
    </p>
    <CardDetailsPreview v-slot="{ trigger, preview, queue, close }" :items="items" :open="open">
      <article v-for="item in items" :key="item.id" class="catalog-card"
        :class="{ 'duplicate-card': item.duplicate, 'catalog-card-blue': item.blue ?? (item.origin === 'other') }"
        :data-origin="item.origin" :aria-label="item.name"
        :draggable="!locked && !item.duplicate"
        @dragstart="close(); emit('dragstart', $event, item)" @dragend="emit('dragend')">
        <button type="button" class="catalog-card-trigger" :aria-label="item.name"
          :aria-pressed="item.added" :aria-disabled="locked || item.duplicate"
          :aria-description="item.duplicate ? duplicateCardNotice : undefined"
          v-bind="trigger(details(item), showHint ? hintId : undefined)"
          @pointerup="($event.pointerType === 'touch' || $event.pointerType === 'pen') && (preview?.id === item.id
            ? add(item, close) : queue(details(item), $event.currentTarget as HTMLElement))"
          @click="$event.detail === 0 && add(item, close)"
          @dblclick="add(item, close)">
          <strong>{{ item.name }}</strong>
        </button>
        <span v-if="item.duplicate" class="duplicate-card-notice" aria-hidden="true">{{ duplicateCardNotice }}</span>
      </article>
    </CardDetailsPreview>
  </section>
</template>
