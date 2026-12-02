<script setup lang="ts">
import { computed, onUnmounted, ref, shallowRef, watch } from "vue";
import { datasets, downloadTransfer, transferRequest, transferUrl, type Dataset } from "./transfer-files";
import { WorkspaceError, type EditorVersion } from "./schedule-workspace-api";

const props = defineProps<{
  termId: string; initialSheet: Dataset; template: boolean; pendingBuilder: boolean;
  draftRevision?: number; proposal?: EditorVersion["proposal"];
}>();
const emit = defineEmits<{ expired: [] }>();
const selected = ref<Dataset[]>([props.initialSheet]);
const format = shallowRef<"xlsx" | "csv">("xlsx");
const busy = shallowRef(false);
const issue = shallowRef("");
const source = shallowRef<"draft" | "pending">("draft");
const summary = shallowRef<{ counts: Partial<Record<Dataset, number>>; revision: number; version?: string; proposalVersion?: number }>();
const refresh = shallowRef(0);
let controller: AbortController | undefined;
const names = Object.keys(datasets) as Dataset[];
const recordCount = computed(() => selected.value.reduce((count, sheet) => count + (summary.value?.counts[sheet] ?? 0), 0));
const ready = computed(() => selected.value.length && (props.template || (!props.pendingBuilder && summary.value && !issue.value)));
const single = computed({ get: () => selected.value[0] ?? "class_placements", set: (key: Dataset) => { selected.value = [key]; } });
watch(format, (value) => { if (value === "csv") selected.value = [single.value]; });
watch(() => props.initialSheet, (value) => { selected.value = [value]; });
watch(() => props.proposal, (proposal) => { if (!proposal) source.value = "draft"; });
onUnmounted(() => controller?.abort());
watch(() => [props.termId, props.template, props.draftRevision, props.pendingBuilder, refresh.value, source.value,
  source.value === "pending" ? props.proposal?.id : null, source.value === "pending" ? props.proposal?.version : null], async (_, __, cleanup) => {
  summary.value = undefined;
  issue.value = "";
  if (props.template || props.pendingBuilder) return;
  const request = new AbortController();
  cleanup(() => request.abort());
  const query = new URLSearchParams({ format: "summary", source: source.value });
  for (const dataset of names) query.append("datasets[]", dataset);
  try {
    const response = await transferRequest(transferUrl(props.termId, "data", query), { signal: request.signal });
    const result = await response.json();
    if (!request.signal.aborted) summary.value = result;
  } catch (error) {
    if (!request.signal.aborted) {
      issue.value = error instanceof Error ? error.message : "Couldn’t count the draft records.";
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
    }
  }
}, { immediate: true });
async function download() {
  if (busy.value || !ready.value) return;
  issue.value = "";
  busy.value = true;
  controller = new AbortController();
  const query = new URLSearchParams({ format: format.value, template: props.template ? "1" : "0" });
  if (!props.template && summary.value) {
    query.set("source", source.value);
    query.set("version", summary.value.version ?? String(summary.value.revision));
  }
  for (const dataset of selected.value) query.append("datasets[]", dataset);
  try {
    await downloadTransfer(transferUrl(props.termId, "data", query), `schedflow-${props.template ? "template" : "data"}.${format.value}`, controller.signal);
  } catch (error) {
    if (!controller.signal.aborted) {
      issue.value = error instanceof Error ? error.message : "Couldn’t download the file.";
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
    }
  } finally { busy.value = false; }
}
</script>

<template>
  <div class="transfer-body">
    <label v-if="!template && proposal" class="transfer-field">Version
      <select v-model="source"><option value="draft">Saved draft</option><option value="pending">Pending Tuki review</option></select>
    </label>
    <label class="transfer-field">File format
      <select v-model="format"><option value="xlsx">Excel workbook (.xlsx)</option><option value="csv">CSV (.csv)</option></select>
    </label>
    <fieldset v-if="format === 'xlsx'" class="transfer-datasets"><legend>Sheets to include</legend>
      <label v-for="key in names" :key="key" class="transfer-check"><input v-model="selected" type="checkbox" :value="key" />{{ datasets[key] }}<small v-if="summary">({{ summary.counts[key] ?? 0 }})</small></label>
    </fieldset>
    <label v-else class="transfer-field">Table to include
      <select v-model="single"><option v-for="key in names" :key="key" :value="key">{{ datasets[key] }}</option></select>
    </label>
    <p v-if="template">The template contains column headers for the selected data.</p>
    <p v-else-if="summary">{{ summary.proposalVersion ? `Pending Tuki review · version ${summary.proposalVersion}` : `Saved draft · revision ${summary.revision}` }}</p>
  </div>
  <footer class="transfer-footer">
    <p v-if="issue" role="alert">{{ issue }} <button v-if="!template" type="button" class="transfer-link" @click="refresh++">Refresh counts</button></p>
    <span v-else-if="pendingBuilder && !template">Close the builder to save its changes before exporting.</span>
    <span v-else-if="!template && !summary" role="status" class="transfer-progress"><span class="card-save-spinner" aria-hidden="true"></span>Counting records…</span>
    <span v-else role="status">{{ selected.length }} {{ format === 'csv' ? 'table' : selected.length === 1 ? 'sheet' : 'sheets' }} selected<span v-if="summary"> · {{ recordCount }} {{ recordCount === 1 ? 'record' : 'records' }}</span></span>
    <button type="button" class="transfer-primary" :disabled="busy || !ready" @click="download">
      <span v-if="busy" class="card-save-spinner" aria-hidden="true"></span>
      {{ busy ? "Downloading…" : template ? "Download template" : format === 'csv' ? "Download CSV" : "Download Excel" }}
    </button>
  </footer>
</template>
