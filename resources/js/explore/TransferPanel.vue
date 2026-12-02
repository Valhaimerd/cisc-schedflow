<script setup lang="ts">
import { nextTick, onMounted, shallowRef, useTemplateRef, watch } from "vue";
import type { PreviewTerm, TermDateBounds } from "./academic-terms";
import type { PreviewEntry, TimetableMode } from "./preview-schedule";
import type { Dataset, IntakeTransfer, TransferSelection } from "./transfer-files";
import TransferTimetable from "./TransferTimetable.vue";
import TransferImport from "./TransferImport.vue";
import TransferDataExport from "./TransferDataExport.vue";
import WorkspaceNavIcon from "./WorkspaceNavIcon.vue";
import type { EditorVersion } from "./schedule-workspace-api";

const props = defineProps<{
  live: boolean; termId?: string; term: PreviewTerm & TermDateBounds; termLabel: string; mode: TimetableMode;
  registrar: boolean; facultyId?: string; wide: boolean; editor: boolean; initial: TransferSelection;
  fixtureEntries: PreviewEntry[]; csrf: string; closed: boolean; pendingBuilder: boolean; releaseId?: string | null; draftRevision?: number;
  proposal?: EditorVersion["proposal"];
  intake?: IntakeTransfer;
}>();
const emit = defineEmits<{ close: []; applied: []; stale: []; expired: []; busy: [value: boolean] }>();
const tab = shallowRef<"import" | "export">("export");
const exportKind = shallowRef<"timetable" | "data" | "template">("timetable");
const templateSheet = shallowRef<Dataset>("class_placements");
const importStarted = shallowRef(false);
const hasSwitchedTabs = shallowRef(false);
const busy = shallowRef(false);
const heading = useTemplateRef<HTMLElement>("heading");
const exportTab = useTemplateRef<HTMLButtonElement>("exportTab");
onMounted(() => heading.value?.focus({ preventScroll: true }));
watch(tab, () => { hasSwitchedTabs.value = true; });
watch(() => props.wide && props.registrar, (enabled) => { if (!enabled) tab.value = "export"; });
function showImport() { importStarted.value = true; tab.value = "import"; }
watch(() => props.intake, (intake) => {
  if (intake && props.registrar && props.wide) {
    showImport();
    void nextTick(() => heading.value?.focus({ preventScroll: true }));
  }
}, { immediate: true });
function template(dataset: Dataset) {
  templateSheet.value = dataset;
  exportKind.value = "template";
  tab.value = "export";
  void nextTick(() => exportTab.value?.focus({ preventScroll: true }));
}
function close() { if (!busy.value) emit("close"); }
</script>

<template>
  <section id="transfer-panel" class="transfer-panel editor-map-panel center" aria-labelledby="transfer-title" @keydown.esc.stop="close">
    <header class="transfer-header">
      <div><h2 id="transfer-title" ref="heading" tabindex="-1">Import / Export</h2><p>{{ termLabel }} · {{ mode === 'schedule' ? 'Class Schedule' : 'Reserved Schedule' }}</p></div>
      <button type="button" class="transfer-close" aria-label="Close Import / Export" :disabled="busy" @click="close"><WorkspaceNavIcon name="close" /></button>
    </header>
    <div v-if="registrar && wide" role="group" aria-label="File operation" class="transfer-tabs">
      <button type="button" :aria-pressed="tab === 'import'" :disabled="busy" @click="showImport">Import</button>
      <button ref="exportTab" type="button" :aria-pressed="tab === 'export'" :disabled="busy" @click="tab = 'export'">Export</button>
    </div>
    <div v-show="tab === 'export'" class="transfer-content" data-pane="export" :class="{ 'transfer-pane-motion': hasSwitchedTabs }">
      <div v-if="registrar && tab === 'export'" class="transfer-kind"><label class="transfer-field">Export
        <select v-model="exportKind"><option value="timetable">Timetable</option><option value="data">Editable data</option><option value="template">Blank template</option></select>
      </label></div>
      <TransferTimetable v-if="exportKind === 'timetable'" :active="tab === 'export'" :term-id="termId" :live="live" :term="term"
        :term-label="termLabel" :registrar="registrar" :faculty-id="facultyId" :editor="editor" :initial="initial" :mode="mode"
        :fixture-entries="fixtureEntries" :release-id="releaseId" :draft-revision="draftRevision" :proposal="proposal" :pending-builder="pendingBuilder" @expired="emit('expired')" />
      <TransferDataExport v-else-if="registrar && termId" :term-id="termId" :initial-sheet="templateSheet" :template="exportKind === 'template'" :pending-builder="pendingBuilder" :draft-revision="draftRevision" :proposal="proposal" @expired="emit('expired')" />
    </div>
    <div v-if="registrar && wide && importStarted && termId" v-show="tab === 'import'" class="transfer-content" data-pane="import" :class="{ 'transfer-pane-motion': hasSwitchedTabs }">
      <TransferImport :term-id="termId" :csrf="csrf" :closed="closed" :pending-builder="pendingBuilder" :proposal="proposal" :intake="intake" @template="template"
        @applied="emit('applied')" @stale="emit('stale')" @expired="emit('expired')" @busy="busy = $event; emit('busy', $event)" />
    </div>
  </section>
</template>

<style src="../../css/transfer-panel.css"></style>
