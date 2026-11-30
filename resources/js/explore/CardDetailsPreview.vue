<script lang="ts">
export type CardPreview = {
  id: string;
  name: string;
  details: readonly (readonly [string, string])[];
  note?: string;
};

export type CardPreviewTrigger = (item: CardPreview, description?: string) => {
  "aria-describedby": string | undefined;
  onFocus: (event: FocusEvent) => void;
  onBlur: (event: FocusEvent) => void;
  onPointerenter: (event: PointerEvent) => void;
  onPointerleave: (event: PointerEvent) => void;
  onPointerup?: (event: PointerEvent) => void;
};
</script>

<script setup lang="ts">
import { nextTick, onActivated, onDeactivated, onMounted, onUnmounted, shallowRef, useId, useTemplateRef, watch } from "vue";

const hoverDelay = 600;
const props = defineProps<{ open: boolean; items: readonly unknown[]; side?: "left" | "right"; previewOnTap?: boolean }>();
const tooltip = useTemplateRef<HTMLElement>("tooltip");
const previewId = useId();
const preview = shallowRef<CardPreview>();
let anchor: HTMLElement | undefined;
let timer: number | undefined;

function close() {
  window.clearTimeout(timer);
  anchor = undefined;
  preview.value = undefined;
}

function position(trigger: HTMLElement, panel: HTMLElement) {
  const row = trigger.getBoundingClientRect();
  const bounds = trigger.closest(".builder-panel")?.getBoundingClientRect() ?? row;
  const { clientWidth, clientHeight } = document.documentElement;
  const inset = 12;
  const gap = 8;
  const { width, height } = panel.getBoundingClientRect();
  const left = bounds.left - width - gap;
  const right = bounds.right + gap;
  const positions = props.side === "left" ? [left, right] : [right, left];
  const x = positions.find((position) => position >= inset && position + width <= clientWidth - inset)
    ?? Math.max(inset, Math.min(row.left - width - gap, clientWidth - width - inset));
  const y = Math.max(inset, Math.min(row.top, clientHeight - height - inset));
  panel.dataset.side = x === right ? "right" : "left";
  Object.assign(panel.style, { left: `${x}px`, top: `${y}px`, visibility: "visible" });
}

function queue(item: CardPreview, trigger: HTMLElement, delay = 0) {
  window.clearTimeout(timer);
  if (anchor === trigger && preview.value) return;
  preview.value = undefined;
  anchor = trigger;
  timer = window.setTimeout(async () => {
    if (!props.open || !trigger.isConnected || anchor !== trigger) return;
    preview.value = item;
    await nextTick();
    if (anchor === trigger && tooltip.value) position(trigger, tooltip.value);
  }, delay);
}

function leave() {
  window.clearTimeout(timer);
  if (preview.value) timer = window.setTimeout(close, 250);
}

function keep() {
  window.clearTimeout(timer);
}

const trigger: CardPreviewTrigger = (item, description) => ({
  "aria-describedby": preview.value?.id === item.id ? [description, previewId].filter(Boolean).join(" ") : description,
  onFocus(event) {
    const button = event.currentTarget as HTMLElement;
    if (button.matches(":focus-visible")) queue(item, button);
  },
  onBlur(event) {
    if (anchor === event.currentTarget) close();
  },
  onPointerenter(event) {
    if (event.pointerType === "mouse") queue(item, event.currentTarget as HTMLElement, hoverDelay);
  },
  onPointerleave(event) {
    if (event.pointerType === "mouse") leave();
  },
  ...(props.previewOnTap && {
    onPointerup(event: PointerEvent) {
      if (event.pointerType === "touch" || event.pointerType === "pen") queue(item, event.currentTarget as HTMLElement);
    },
  }),
});

function dismissOutside(event: Event) {
  if (event.target instanceof Node && !anchor?.contains(event.target) && !tooltip.value?.contains(event.target)) close();
}

function dismissOnScroll(event: Event) {
  if (event.target instanceof Node && !tooltip.value?.contains(event.target)) close();
}

function dismissWithEscape(event: KeyboardEvent) {
  if (event.key !== "Escape" || !preview.value) return;
  event.stopPropagation();
  close();
}

function listen() {
  document.addEventListener("pointerdown", dismissOutside, true);
  document.addEventListener("scroll", dismissOnScroll, true);
  document.addEventListener("keydown", dismissWithEscape, true);
  window.addEventListener("resize", close);
}

function cleanUp() {
  close();
  document.removeEventListener("pointerdown", dismissOutside, true);
  document.removeEventListener("scroll", dismissOnScroll, true);
  document.removeEventListener("keydown", dismissWithEscape, true);
  window.removeEventListener("resize", close);
}

watch([() => props.open, () => props.items], close);
onMounted(listen);
onActivated(listen);
onDeactivated(cleanUp);
onUnmounted(cleanUp);
</script>

<template>
  <slot :trigger="trigger" :preview="preview" :queue="queue" :close="close" />
  <Teleport v-if="preview" to=".canvas-area">
    <div :key="preview.id" :id="previewId" ref="tooltip" role="tooltip" class="catalog-preview"
      @pointerenter="keep" @pointerleave="leave">
      <strong>{{ preview.name }}</strong>
      <dl v-if="preview.details.length">
        <div v-for="[label, value] in preview.details" :key="label">
          <dt>{{ label }}</dt>
          <dd>{{ value }}</dd>
        </div>
      </dl>
      <p v-if="preview.note">{{ preview.note }}</p>
    </div>
  </Teleport>
</template>
