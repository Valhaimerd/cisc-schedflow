<script setup lang="ts" generic="Item extends { id: string; name: string; summary?: string; details: readonly (readonly [string, string])[]; added: boolean; duplicate: boolean; origin?: CatalogOrigin; blue?: boolean }">
import { nextTick, onMounted, onUnmounted, shallowRef, useId, useTemplateRef, watch } from "vue";
import { duplicateCardNotice } from "./card-placement";
import type { CatalogOrigin } from "./card-builder-catalog";

const props = defineProps<{ items: readonly Item[]; open: boolean; locked: boolean; empty: string }>();
const emit = defineEmits<{ add: [item: Item]; dragstart: [event: DragEvent, item: Item]; dragend: [] }>();

const catalog = useTemplateRef<HTMLElement>("catalog");
const tooltip = useTemplateRef<HTMLElement>("tooltip");
const hintId = useId();
const previewId = useId();
const preview = shallowRef<Item>();
let anchor: HTMLButtonElement | undefined;
let timer: number | undefined;

function closePreview() {
  window.clearTimeout(timer);
  anchor = undefined;
  preview.value = undefined;
}

function positionPreview(trigger: HTMLButtonElement, panel: HTMLElement) {
  const row = trigger.getBoundingClientRect();
  const edge = catalog.value?.closest(".builder-panel")?.getBoundingClientRect().right ?? row.right;
  const { clientWidth, clientHeight } = document.documentElement;
  const inset = 12;
  const gap = 8;
  const { width, height } = panel.getBoundingClientRect();
  const right = edge + gap;
  const left = row.left - width - gap;
  const x = right + width <= clientWidth - inset ? right : Math.max(inset, left);
  const y = Math.max(inset, Math.min(row.top, clientHeight - height - inset));
  Object.assign(panel.style, { left: `${x}px`, top: `${y}px`, visibility: "visible" });
}

function queuePreview(item: Item, trigger: HTMLButtonElement, delay: number) {
  window.clearTimeout(timer);
  if (anchor === trigger && preview.value) return;
  preview.value = undefined;
  anchor = trigger;
  timer = window.setTimeout(async () => {
    if (!props.open || !trigger.isConnected) return;
    preview.value = item;
    await nextTick();
    if (anchor === trigger && tooltip.value) positionPreview(trigger, tooltip.value);
  }, delay);
}

function leavePreview() {
  window.clearTimeout(timer);
  if (preview.value) timer = window.setTimeout(closePreview, 250);
}

function keepPreview() {
  window.clearTimeout(timer);
}

function focusCard(item: Item, event: FocusEvent) {
  const trigger = event.currentTarget as HTMLButtonElement;
  if (trigger.matches(":focus-visible")) queuePreview(item, trigger, 0);
}

function blurCard(event: FocusEvent) {
  if (anchor === event.currentTarget) closePreview();
}

function add(item: Item) {
  if (props.locked || item.duplicate || item.added) return;
  closePreview();
  emit("add", item);
}

function tapCard(item: Item, event: PointerEvent) {
  if (event.pointerType !== "touch" && event.pointerType !== "pen") return;
  if (preview.value?.id === item.id) add(item);
  else queuePreview(item, event.currentTarget as HTMLButtonElement, 0);
}

function dismissOutside(event: Event) {
  if (!(event.target instanceof Node)) return;
  if (!anchor?.contains(event.target) && !tooltip.value?.contains(event.target)) closePreview();
}

function dismissOnScroll(event: Event) {
  if (event.target instanceof Node && !tooltip.value?.contains(event.target)) closePreview();
}

function dismissWithEscape(event: KeyboardEvent) {
  if (event.key !== "Escape" || !preview.value) return;
  event.stopPropagation();
  closePreview();
}

watch([() => props.open, () => props.items], closePreview);

onMounted(() => {
  document.addEventListener("pointerdown", dismissOutside, true);
  document.addEventListener("scroll", dismissOnScroll, true);
  document.addEventListener("keydown", dismissWithEscape, true);
  window.addEventListener("resize", closePreview);
});

onUnmounted(() => {
  closePreview();
  document.removeEventListener("pointerdown", dismissOutside, true);
  document.removeEventListener("scroll", dismissOnScroll, true);
  document.removeEventListener("keydown", dismissWithEscape, true);
  window.removeEventListener("resize", closePreview);
});
</script>

<template>
  <section ref="catalog" class="builder-scroll catalog-results" aria-label="Component catalog">
    <p v-if="!items.length" class="builder-empty">{{ empty }}</p>
    <p v-else :id="hintId" class="catalog-hint">
      <span class="catalog-mouse-hint">Hover for details. Double-click or press Enter to add.</span>
      <span class="catalog-touch-hint">Tap for details. Tap the same card again to add.</span>
    </p>
    <article v-for="item in items" :key="item.id" class="catalog-card"
      :class="{ 'duplicate-card': item.duplicate, 'catalog-card-blue': item.blue ?? (item.origin === 'other') }"
      :data-origin="item.origin" :aria-label="item.name"
      :draggable="!locked && !item.duplicate"
      @dragstart="closePreview(); emit('dragstart', $event, item)" @dragend="emit('dragend')">
      <button type="button" class="catalog-card-trigger" :aria-label="item.name"
        :aria-pressed="item.added" :aria-disabled="locked || item.duplicate"
        :aria-description="item.duplicate ? duplicateCardNotice : undefined"
        :aria-describedby="preview?.id === item.id ? `${hintId} ${previewId}` : hintId"
        @focus="focusCard(item, $event)" @blur="blurCard"
        @pointerenter="$event.pointerType === 'mouse' && queuePreview(item, $event.currentTarget as HTMLButtonElement, 1000)"
        @pointerleave="$event.pointerType === 'mouse' && leavePreview()"
        @pointerup="tapCard(item, $event)"
        @click="$event.detail === 0 && add(item)"
        @dblclick="add(item)">
        <strong>{{ item.name }}</strong>
        <span v-if="item.summary" class="catalog-card-summary">{{ item.summary }}</span>
        <span v-if="item.origin" class="catalog-origin-label">{{ item.origin === 'bsit' ? 'BSIT' : 'Other' }}</span>
      </button>
      <span v-if="item.duplicate" class="duplicate-card-notice" aria-hidden="true">{{ duplicateCardNotice }}</span>
    </article>

    <Teleport v-if="preview" to=".canvas-area">
      <div :key="preview.id" :id="previewId" ref="tooltip" role="tooltip" class="catalog-preview"
        @pointerenter="keepPreview" @pointerleave="leavePreview">
        <strong>{{ preview.name }}</strong>
        <dl v-if="preview.details.length">
          <div v-for="[label, value] in preview.details" :key="label">
            <dt>{{ label }}</dt>
            <dd>{{ value }}</dd>
          </div>
        </dl>
        <p v-if="preview.duplicate">{{ duplicateCardNotice }}</p>
      </div>
    </Teleport>
  </section>
</template>
