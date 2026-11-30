<script setup lang="ts">
import { nextTick, onMounted, shallowRef, useTemplateRef } from "vue";
import type { ExternalResourceKey } from "./class-schedule/external-resources";
import type { EditorScheduleScope, EditorTimetableView } from "./preview-schedule";

const props = defineProps<{ initialRoomId: string; initialScope: "room" | "external" }>();
const emit = defineEmits<{ close: [] }>();
defineSlots<{
  internal(props: {
    roomId: string;
    selectRoom: (id: string) => void;
    view: EditorTimetableView;
    target: string;
    selectTimetable: (view: EditorTimetableView, target?: string) => void;
    changeScope: (view: EditorScheduleScope) => void;
  }): unknown;
  external(props: {
    resource: ExternalResourceKey | null;
    selectResource: (resource: ExternalResourceKey | null) => void;
    changeScope: (view: EditorScheduleScope) => void;
  }): unknown;
}>();

const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const scope = shallowRef<EditorScheduleScope>(props.initialScope);
const roomId = shallowRef(props.initialRoomId);
const resource = shallowRef<ExternalResourceKey | null>(null);
const targets = shallowRef({ section: "", faculty: "" });
let backdropPressed = false;

onMounted(() => dialog.value?.showModal());

function selectRoom(id: string) {
  roomId.value = id;
}

function selectResource(key: ExternalResourceKey | null) {
  resource.value = key;
}

function selectTimetable(view: EditorTimetableView, target?: string) {
  if (view !== "room" && target !== undefined) targets.value = { ...targets.value, [view]: target };
  scope.value = view;
}

async function changeScope(view: EditorScheduleScope) {
  if (view === scope.value) return;
  scope.value = view;
  await nextTick();
  dialog.value?.querySelector<HTMLButtonElement>('.scope-switch button[aria-pressed="true"]')?.focus({ preventScroll: true });
}

function isBackdrop(event: MouseEvent) {
  const bounds = dialog.value?.getBoundingClientRect();
  return !!bounds && (event.clientX < bounds.left || event.clientX >= bounds.right
    || event.clientY < bounds.top || event.clientY >= bounds.bottom);
}

function closeDialog() {
  dialog.value?.close();
  emit("close");
}

function closeFromBackdrop(event: MouseEvent) {
  if (backdropPressed && isBackdrop(event)) closeDialog();
  backdropPressed = false;
}
</script>

<template>
  <dialog
    ref="dialog"
    class="schedule-editor-dialog"
    :aria-label="scope === 'external' ? 'External Schedule' : 'Room schedule editor'"
    @cancel.prevent="closeDialog"
    @pointerdown="backdropPressed = $event.target === dialog && isBackdrop($event)"
    @click.self="closeFromBackdrop"
    @keydown.esc.stop
  >
    <button
      type="button"
      class="editor-close"
      :aria-label="scope === 'external' ? 'Close External Schedule' : 'Close editor'"
      autofocus
      @click="closeDialog"
    >×</button>
    <slot v-if="scope === 'external'" name="external" :resource="resource" :select-resource="selectResource" :change-scope="changeScope" />
    <slot v-else name="internal" :room-id="roomId" :select-room="selectRoom" :view="scope" :target="scope === 'room' ? '' : targets[scope]" :select-timetable="selectTimetable" :change-scope="changeScope" />
  </dialog>
</template>

<style scoped>
.schedule-editor-dialog {
  width: var(--editor-dialog-width);
  height: var(--editor-dialog-height);
  max-width: none;
  max-height: none;
  padding: 0;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #f2f5ee;
  color: var(--ink);
  font: inherit;
  box-shadow: 0 24px 65px #071d1760;
}

.schedule-editor-dialog[open] {
  display: grid;
  grid-template-rows: minmax(0, 1fr);
}

.schedule-editor-dialog::backdrop {
  background: #0d241bb0;
  backdrop-filter: blur(5px);
}
</style>
