<script setup lang="ts">
import { computed, onUnmounted, ref, shallowRef, watch } from "vue";
import type { PreviewTerm, TermDateBounds } from "./academic-terms";
import { entryVenue } from "./class-schedule/external-schedule";
import { mondayOf, timeRange, weekDays, type PreviewEntry, type TimetableMode } from "./preview-schedule";
import SearchablePicker from "./SearchablePicker.vue";
import TransferPrint from "./TransferPrint.vue";
import { downloadTransfer, fixturePreview, transferRequest, transferUrl, transferVersionLabel, type ResourceScope, type TransferMode,
  type TransferOption, type TransferPreview, type TransferSelection, type TransferSource } from "./transfer-files";
import { WorkspaceError, type EditorVersion } from "./schedule-workspace-api";

const props = defineProps<{
  active: boolean; termId?: string; live: boolean; term: PreviewTerm & TermDateBounds; termLabel: string;
  registrar: boolean; facultyId?: string; editor: boolean; initial: TransferSelection; mode: TimetableMode;
  fixtureEntries: PreviewEntry[]; releaseId?: string | null; draftRevision?: number; pendingBuilder: boolean;
  proposal?: EditorVersion["proposal"];
}>();
const emit = defineEmits<{ expired: [] }>();
const source = shallowRef<TransferSource>(props.registrar && props.editor ? "draft" : "published");
const builderUncommitted = computed(() => props.pendingBuilder && source.value !== "published");
const mode = shallowRef<TransferMode>(props.mode);
const scope = shallowRef<ResourceScope | "all">(props.initial.scope);
const keys = ref<string[]>(props.initial.key ? [props.initial.key] : []);
const picked = computed({ get: () => keys.value[0] ?? "", set: (value: string) => { keys.value = value ? [value] : []; } });
const additionalKey = shallowRef("");
const pickingMore = shallowRef(false);
const wholeTerm = shallowRef(false);
const dateInTerm = (value: string) => value < props.term.startsOn ? props.term.startsOn : value > props.term.endsOn ? props.term.endsOn : value;
const day = shallowRef(dateInTerm(props.initial.week));
const format = shallowRef<"print" | "xlsx" | "csv" | "ics">("print");
const retry = shallowRef(0);
const report = shallowRef<TransferPreview>();
const emptyOptions = (): Record<ResourceScope, TransferOption[]> => ({ venue: [], section: [], faculty: [] });
const options = shallowRef(emptyOptions());
const issue = shallowRef("");
const loading = shallowRef(false);
const downloading = shallowRef(false);
const scopeLabels = { venue: "Room / Venue", section: "Section", faculty: "Faculty", all: "Whole term" } as const;
let download: AbortController | undefined;
onUnmounted(() => download?.abort());
watch(() => props.editor, (editing) => { source.value = props.registrar && editing ? "draft" : "published"; });
watch(() => props.proposal, (proposal) => { if (!proposal && source.value === "pending") source.value = "draft"; });
watch(() => props.mode, (value) => { mode.value = value; });
watch(() => props.initial, (value) => {
  scope.value = value.scope;
  keys.value = value.key ? [value.key] : [];
  day.value = dateInTerm(value.week);
  pickingMore.value = false;
});
watch(additionalKey, (key) => {
  if (key && !keys.value.includes(key)) keys.value.push(key);
  additionalKey.value = "";
  pickingMore.value = false;
});
function changeScope(next: ResourceScope | "all") {
  if (scope.value === next) return;
  scope.value = next;
  keys.value = next === "faculty" && props.facultyId ? [props.facultyId] : [];
  pickingMore.value = false;
}
const choices = computed(() => scope.value === "all" ? [] : options.value[scope.value].map(({ key, label }) => ({
  id: key, label: key === props.facultyId && scope.value === "faculty" && label !== "My schedule" ? `My schedule · ${label}` : label,
})));
const availableExtra = computed(() => choices.value.filter(({ id }) => !keys.value.includes(id)));
const query = computed(() => {
  const params = new URLSearchParams({ mode: mode.value, source: source.value, scope: scope.value, format: "preview" });
  if (scope.value !== "all") for (const key of keys.value) params.append("keys[]", key);
  if (mode.value !== "schedule" && !wholeTerm.value && day.value) params.set("week", mondayOf(day.value));
  return params;
});
const requestKey = computed(() => [props.active, props.termId, query.value.toString(), retry.value, builderUncommitted.value,
  source.value === "published" ? props.releaseId : props.draftRevision,
  source.value === "pending" ? props.proposal?.id : null, source.value === "pending" ? props.proposal?.version : null]);
watch(() => source.value, () => { options.value = emptyOptions(); });
watch(requestKey, async (_, __, cleanup) => {
  const controller = new AbortController();
  cleanup(() => controller.abort());
  report.value = undefined;
  issue.value = "";
  loading.value = false;
  if (!props.active || builderUncommitted.value) return;
  if (!props.live) {
    const data = fixturePreview(props.fixtureEntries, props.term, mode.value, scope.value, keys.value, query.value.get("week") ?? "");
    options.value = data.options;
    report.value = data;
    return;
  }
  if (!props.termId) { issue.value = "The selected term is unavailable."; return; }
  loading.value = true;
  try {
    const response = await transferRequest(transferUrl(props.termId, "timetable", query.value), { signal: controller.signal });
    const data: TransferPreview = await response.json();
    if (!controller.signal.aborted) { report.value = data; options.value = data.options; }
  } catch (error) {
    if (!controller.signal.aborted) {
      issue.value = error instanceof Error ? error.message : "Couldn’t load this timetable.";
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
      // A working term and its published release can contain different sections or venues.
      if (error instanceof WorkspaceError && error.status === 422 && scope.value !== "all" && keys.value.length) {
        const catalog = new URLSearchParams({ format: "options", source: source.value, mode: mode.value });
        try {
          const response = await transferRequest(transferUrl(props.termId, "timetable", catalog), { signal: controller.signal });
          const result: Pick<TransferPreview, "options"> = await response.json();
          if (!controller.signal.aborted) {
            options.value = result.options;
            const available = new Set(result.options[scope.value].map((option) => option.key));
            const kept = keys.value.filter((key) => available.has(key));
            if (kept.length !== keys.value.length) keys.value = kept;
          }
        } catch { /* The original validation message and refresh action remain visible. */ }
      }
    }
  } finally { if (!controller.signal.aborted) loading.value = false; }
}, { immediate: true });
const actions = { print: "Print timetable", xlsx: "Download Excel", csv: "Download CSV", ics: "Download calendar" };
const ready = computed(() => !!report.value?.version && report.value.groups.length > 0 && !loading.value && !downloading.value);
const summary = computed(() => {
  if (builderUncommitted.value) return "Close the builder to save its changes before exporting.";
  if (loading.value) return "Loading timetable…";
  if (report.value && !report.value.version) return "No published timetable yet.";
  if (!keys.value.length && scope.value !== "all") return `Choose a ${scope.value === "venue" ? "room or venue" : scope.value === "faculty" ? "faculty member" : "section"}.`;
  if (!report.value) return "";
  return report.value.entryCount === 1 ? "1 scheduled entry" : `${report.value.entryCount} scheduled entries`;
});
async function output() {
  if (!ready.value || !report.value) return;
  if (format.value === "print") { window.print(); return; }
  if (!props.termId || !props.registrar) return;
  downloading.value = true;
  issue.value = "";
  download = new AbortController();
  try {
    const params = new URLSearchParams(query.value);
    params.set("format", format.value);
    params.set("version", report.value.version!);
    await downloadTransfer(transferUrl(props.termId, "timetable", params), `timetable.${format.value}`, download.signal);
  } catch (error) {
    if (!download.signal.aborted) {
      issue.value = error instanceof Error ? error.message : "Couldn’t download the timetable.";
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
    }
  } finally { downloading.value = false; }
}
</script>

<template>
  <div class="transfer-body" :class="{ 'transfer-print-controls': !registrar }">
    <div class="transfer-form-row">
      <label v-if="registrar" class="transfer-field">Schedule
        <select v-model="mode"><option value="schedule">Class Schedule</option><option value="exam">Reserved Schedule</option><option value="all">Class and Reserved</option></select>
      </label>
      <label v-if="registrar" class="transfer-field">Version
        <select v-model="source"><option value="published">Published</option><option value="draft">Saved draft</option><option v-if="proposal" value="pending">Pending Tuki review</option></select>
      </label>
    </div>
    <div class="transfer-form-row">
      <label class="transfer-field">Timetable by
        <select :value="scope" @change="changeScope(($event.target as HTMLSelectElement).value as ResourceScope | 'all')">
          <option value="venue">Room / Venue</option><option value="section">Section</option><option v-if="registrar || facultyId" value="faculty">Faculty</option><option v-if="registrar" value="all">All venues</option>
        </select>
      </label>
      <label v-if="registrar" class="transfer-field">Format
        <select v-model="format"><option value="print">Print / PDF</option><option value="xlsx">Excel workbook</option><option value="csv">CSV</option><option value="ics">Calendar (.ics)</option></select>
      </label>
    </div>
    <div v-if="scope !== 'all'" class="transfer-field">
      <span>{{ scopeLabels[scope] }}</span>
      <SearchablePicker v-if="keys.length <= 1" v-model="picked" :choices="choices" :label="scopeLabels[scope]" :placeholder="`Choose ${scopeLabels[scope].toLowerCase()}`" empty-message="No matches." floating clear-selection />
      <div v-if="keys.length > 1" class="transfer-chips"><button v-for="key in keys" :key="key" type="button" :aria-label="`Remove ${choices.find(x => x.id === key)?.label ?? key}`" @click="keys = keys.filter(id => id !== key)">
        {{ choices.find(x => x.id === key)?.label ?? key }} ×
      </button></div>
      <button v-if="registrar && keys.length && availableExtra.length && !pickingMore" type="button" class="transfer-link" @click="pickingMore = true">Add another {{ scope === 'venue' ? 'venue' : scope === 'faculty' ? 'member' : 'section' }}</button>
      <SearchablePicker v-if="pickingMore" v-model="additionalKey" :choices="availableExtra" label="Additional resource" placeholder="Search for another resource" empty-message="No matches." floating />
    </div>
    <div v-if="mode !== 'schedule'" class="transfer-form-row">
      <label class="transfer-field" v-if="!wholeTerm">Assessment week
        <input type="date" :value="day" :min="term.startsOn" :max="term.endsOn" @change="($event.target as HTMLInputElement).validity.valid && (day = ($event.target as HTMLInputElement).value || initial.week)" />
      </label>
      <label v-if="registrar" class="transfer-check"><input v-model="wholeTerm" type="checkbox" /> All assessment weeks</label>
    </div>
    <section v-if="report?.version && report.groups.length" class="transfer-preview" aria-label="Timetable preview">
      <h3>Timetable preview</h3>
      <small>{{ transferVersionLabel(report, !live) }}</small>
      <div v-for="group in report.groups" :key="group.key" class="transfer-preview-group">
        <h4>{{ group.label }}</h4>
        <p v-if="!group.entries.length">No scheduled entries for this selection.</p>
        <div v-for="entry in group.entries" :key="entry.id" class="transfer-entry">
          <strong>{{ entry.subject }}</strong>
          <span>{{ entry.date || weekDays[entry.day] }} · {{ timeRange(entry) }}</span>
          <span>{{ entry.section }}</span>
          <span>{{ entryVenue(entry) }}</span>
        </div>
      </div>
    </section>
  </div>
  <footer class="transfer-footer">
    <p v-if="issue" role="alert">{{ issue }} <button type="button" class="transfer-link" @click="retry++">Refresh preview</button></p>
    <span v-else role="status" class="transfer-progress">
      <span v-if="loading" class="card-save-spinner" aria-hidden="true"></span>{{ summary }}
    </span>
    <button type="button" class="transfer-primary" :disabled="!ready || !!issue" @click="output">
      <span v-if="downloading" class="card-save-spinner" aria-hidden="true"></span>
      {{ downloading ? "Downloading…" : actions[format] }}
    </button>
  </footer>
  <TransferPrint v-if="active && report?.version && report.groups.length && format === 'print'" :report="report" :term-label="termLabel" :fixture="!live" />
</template>
