<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, shallowRef, useTemplateRef, watch } from "vue";
import BuilderSavingOverlay from "./BuilderSavingOverlay.vue";
import { dialogBackdrop } from "./dialog-backdrop";
import type { ExternalResourceKey } from "./class-schedule/external-resources";
import type { EditorScheduleScope, EditorTimetableView, TimetableMode } from "./preview-schedule";
import { revealWorkspaceContent } from "./workspace-motion";

const props = defineProps<{ initialRoomId: string; initialScope: "room" | "external"; mode: TimetableMode; saving: boolean; saveIssue: string }>();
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
const content = useTemplateRef<HTMLDivElement>("content");
const scope = shallowRef<EditorScheduleScope>(props.initialScope);
const roomId = shallowRef(props.initialRoomId);
const resource = shallowRef<ExternalResourceKey | null>(null);
const targets = shallowRef({ section: "", faculty: "" });
const backdrop = dialogBackdrop(closeDialog, () => props.saving);

onMounted(() => dialog.value?.showModal());
onBeforeUnmount(() => dialog.value?.close());
watch([scope, () => props.mode], () => revealWorkspaceContent(content.value, "workspace-editor-switch"), { flush: "post" });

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

function closeDialog() {
  if (!props.saving) emit("close");
}
</script>

<template>
  <dialog
    ref="dialog"
    class="schedule-editor-dialog"
    :aria-label="scope === 'external' ? 'External Schedule' : 'Room schedule editor'"
    @cancel.prevent="closeDialog"
    v-on="backdrop"
    @keydown.esc.stop
  >
    <button
      type="button"
      class="editor-close"
      :aria-disabled="saving || undefined"
      :aria-label="scope === 'external' ? 'Close External Schedule' : 'Close editor'"
      autofocus
      @click="closeDialog"
    >×</button>
    <div ref="content" class="editor-content" :inert="saving" :aria-busy="saving">
      <slot v-if="scope === 'external'" name="external" :resource="resource" :select-resource="selectResource" :change-scope="changeScope" />
      <slot v-else name="internal" :room-id="roomId" :select-room="selectRoom" :view="scope" :target="scope === 'room' ? '' : targets[scope]" :select-timetable="selectTimetable" :change-scope="changeScope" />
    </div>
    <BuilderSavingOverlay v-if="saving" />
    <p v-else-if="saveIssue" class="save-feedback save-issue" role="alert">{{ saveIssue }}</p>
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
  background: var(--app-inset);
  color: var(--ink);
  font: inherit;
  box-shadow: 0 24px 65px #071d1760;
}

.schedule-editor-dialog[open] {
  display: grid;
  grid-template-rows: minmax(0, 1fr);
}

.editor-content {
  display: grid;
  min-height: 0;
}

.save-feedback {
  position: absolute;
  z-index: 5;
  bottom: 18px;
  left: 50%;
  width: max-content;
  max-width: calc(100% - 40px);
  transform: translateX(-50%);
  margin: 0;
  padding: 10px 14px;
  border: 1px solid var(--line);
  border-radius: 8px;
  background: var(--app-surface);
  font-size: 13px;
  box-shadow: 0 4px 16px #071d1720;
  pointer-events: none;
}

.save-issue {
  color: var(--app-danger);
}

.schedule-editor-dialog::backdrop {
  background: var(--app-backdrop);
  backdrop-filter: blur(5px);
}
</style>
