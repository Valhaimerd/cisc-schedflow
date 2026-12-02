<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, shallowRef, useTemplateRef, watch } from "vue";
import { rooms } from "../../../lib/rooms";
import { datasets, saveTransferBlob, transferRequest, transferUrl, type Dataset, type IntakeTransfer } from "./transfer-files";
import { WorkspaceError, type EditorVersion } from "./schedule-workspace-api";

type ReviewEvidence = {
  kind: IntakeTransfer["kind"]; name: string; row?: string | number; line?: number; page?: number; cell?: string;
  cells?: Record<string, string>; raw?: string | Record<string, string>; header?: string; dependentGroup?: string;
  region?: { x: number; y: number; width: number; height: number }; interval?: { start: string; end: string | null };
};
type ReviewRow = {
  key: string; dataset: Dataset; row: number | string; label: string; status: "ready" | "unchanged" | "update" | "blocked";
  before: Record<string, unknown> | null; after: Record<string, unknown> | null; message: string; evidence?: ReviewEvidence;
};
type Review = { reviewId: string; expectedRevision: number; rows: ReviewRow[]; warnings: string[];
  sheets: { name: string; count: number }[]; columns: Partial<Record<Dataset, string[]>>; expiresAt: string;
  proposal?: EditorVersion["proposal"] };
const props = defineProps<{ termId: string; csrf: string; closed: boolean; pendingBuilder: boolean;
  proposal?: EditorVersion["proposal"]; intake?: IntakeTransfer }>();
const emit = defineEmits<{ template: [dataset: Dataset]; expired: []; applied: []; stale: []; busy: [value: boolean] }>();
const picker = useTemplateRef<HTMLInputElement>("picker");
const alertBox = useTemplateRef<HTMLElement>("alertBox");
const reviewHeading = useTemplateRef<HTMLElement>("reviewHeading");
const file = shallowRef<File>();
const dataset = shallowRef<Dataset>("class_placements");
const intakeDataset = shallowRef<Dataset | "">("");
const intakeFinished = shallowRef(false);
const names = Object.keys(datasets) as Dataset[];
const csv = computed(() => props.intake ? props.intake.kind === "csv" : file.value?.name.toLowerCase().endsWith(".csv"));
const fileDataset = computed({ get: () => props.intake ? intakeDataset.value : dataset.value, set: value => {
  if (!value) return;
  if (props.intake) { intakeDataset.value = value; mapDataset.value = value; }
  else dataset.value = value;
  review.value = undefined;
  edits.value = {};
} });
const isDragging = shallowRef(false);
const review = shallowRef<Review>();
const selected = ref<string[]>([]);
const excludedSheets = ref<string[]>([]);
const edits = ref<Record<string, Record<string, string>>>({});
const reviewDirty = shallowRef(false);
const reviewedKeys = shallowRef<Set<string>>();
const filter = shallowRef<"issues" | "all">("all");
const busy = shallowRef<"reading" | "applying">();
const issue = shallowRef("");
const receipt = shallowRef("");
const mapDataset = shallowRef<Dataset>("class_placements");
const fromHeading = shallowRef("");
const toHeading = shallowRef("");
const mappings = ref<Partial<Record<Dataset, Record<string, string>>>>({});
const referenceFields = new Set(["venue", "room_id", "instructor", "proctor", "section", "program_code", "subject_code", "source_card_id", "card_id", "lecture_id"]);
const replacement = shallowRef(false);
const source = ref({ issuer: "", venue: "", dataset: "class_placements" as "class_placements" | "assessment_placements", version: "", previousVersion: "" });
const complete = shallowRef(false);
const intakeBlocked = computed(() => !!props.intake && !!props.proposal && !intakeFinished.value);
const sourceReady = computed(() => props.intake ? !csv.value || !!intakeDataset.value
  : !replacement.value || (complete.value && source.value.issuer.trim() && source.value.venue.trim() && source.value.version.trim()));
watch([replacement, source, complete], () => { reviewDirty.value = true; }, { deep: true });
watch(dataset, (value) => {
  mapDataset.value = value;
  if (value === "class_placements" || value === "assessment_placements") source.value.dataset = value;
  else replacement.value = false;
});
let controller: AbortController | undefined;
onUnmounted(() => { controller?.abort(); emit("busy", false); });
const isIncluded = (row: ReviewRow) => !excludedSheets.value.includes(row.dataset);
const rows = computed(() => review.value?.rows.filter(isIncluded) ?? []);
const flagged = computed(() => rows.value.filter((row) => row.status === "blocked" || row.status === "update"));
const visible = computed(() => filter.value === "issues" ? flagged.value : rows.value);
const page = shallowRef(0);
const pageCount = computed(() => Math.max(1, Math.ceil(visible.value.length / 40)));
const visibleRows = computed(() => visible.value.slice(page.value * 40, (page.value + 1) * 40));
function toggleRow(row: ReviewRow, event: Event) {
  const group = row.evidence?.dependentGroup;
  const keys = group ? rows.value.filter(item => item.evidence?.dependentGroup === group).map(item => item.key) : [row.key];
  if ((event.target as HTMLInputElement).checked) selected.value = [...new Set([...selected.value, ...keys])];
  else selected.value = selected.value.filter(key => !keys.includes(key));
}
const chosen = computed(() => rows.value.filter((row) => selected.value.includes(row.key)));
const proposalOutdated = computed(() => !!review.value && (review.value.proposal?.id !== props.proposal?.id
  || review.value.proposal?.version !== props.proposal?.version));
const needsReview = computed(() => proposalOutdated.value || reviewDirty.value
  || (reviewedKeys.value && chosen.value.some((row) => !reviewedKeys.value!.has(row.key))));
const blocked = computed(() => chosen.value.filter((row) => row.status === "blocked").length);
const counts = computed(() => {
  const summary = { ready: 0, update: 0, unchanged: 0, blocked: 0 };
  for (const row of rows.value) summary[row.status]++;
  return summary;
});
const statusLabels = { ready: "Ready", unchanged: "Unchanged", update: "Update available", blocked: "Blocked" } as const;
const allChangesSelected = computed(() => rows.value.every((row) => row.status === "unchanged" || selected.value.includes(row.key)));
const readyToApply = computed(() => review.value && !needsReview.value && (chosen.value.length > 0 || replacement.value) && !blocked.value &&
  (!replacement.value || allChangesSelected.value));
const rowLabel = (row: ReviewRow) => row.status === "update" && row.before && !Object.keys(row.after ?? {}).length ? "Remove placement" : statusLabels[row.status];
function chooseFile(next?: File) {
  if (!next || busy.value) return;
  issue.value = "";
  const limit = /\.ics$/i.test(next.name) ? 2 : 10;
  if (!/\.(csv|xlsx|ics)$/i.test(next.name) || !next.size || next.size > limit * 1024 * 1024) {
    reportError(`Choose a nonempty Excel (.xlsx), CSV, or ICS file. The limit for this file is ${limit} MiB.`); return;
  }
  file.value = next;
  resetReview();
}
function resetReview() {
  review.value = undefined; edits.value = {}; mappings.value = {}; selected.value = [];
  fromHeading.value = ""; toHeading.value = "";
  excludedSheets.value = []; receipt.value = ""; reviewDirty.value = false; reviewedKeys.value = undefined; replacement.value = false; complete.value = false;
}
function reportError(message: string) {
  issue.value = message;
  void nextTick(() => alertBox.value?.focus());
}
function changeSheet(name: string, checked: boolean) {
  excludedSheets.value = checked ? excludedSheets.value.filter((sheet) => sheet !== name) : [...excludedSheets.value, name];
  page.value = 0;
}
function fieldText(value: unknown) {
  if (value == null || value === "") return "";
  return typeof value === "object" ? JSON.stringify(value) : String(value);
}
function evidencePlace(evidence: ReviewEvidence) {
  return evidence.page ? `Page ${evidence.page}` : evidence.line ? `Line ${evidence.line}` : `Row ${evidence.row}`;
}
function evidenceLabel(evidence: ReviewEvidence) {
  return `Source · ${evidence.name} · ${evidencePlace(evidence)}${evidence.cell ? ` · Cell ${evidence.cell}` : ""}`;
}
function originalUrl(source: IntakeTransfer) {
  return `/schedules/terms/${encodeURIComponent(props.termId)}/tuki/chats/${encodeURIComponent(source.chatId)}/attachments/${encodeURIComponent(source.attachmentId)}`;
}
const aliasKey = (dataset: Dataset, field: string, original: string) => JSON.stringify([dataset, field, original.trim()]);
const matchingReferences = computed(() => {
  const matches = new Map<string, string[]>();
  if (!Object.keys(edits.value).length) return matches;
  for (const row of rows.value) {
    if (row.status === "unchanged" || rowLabel(row) === "Remove placement") continue;
    for (const [field, original] of Object.entries(row.after ?? {})) {
      if (!referenceFields.has(field) || typeof original !== "string" || !original.trim() || Object.hasOwn(edits.value[row.key] ?? {}, field)) continue;
      const id = aliasKey(row.dataset, field, original);
      if (!matches.has(id)) matches.set(id, []);
      matches.get(id)!.push(row.key);
    }
  }
  return matches;
});
function aliasTargets(row: ReviewRow, field: string) {
  const value = edits.value[row.key]?.[field]?.trim();
  const original = fieldText(row.after?.[field]).trim();
  if (!value || !original || value === original || value === "[clear]" || !referenceFields.has(field)) return [];
  return matchingReferences.value.get(aliasKey(row.dataset, field, original)) ?? [];
}
function reuseReference(row: ReviewRow, field: string) {
  for (const key of aliasTargets(row, field)) edits.value[key] = { ...edits.value[key], [field]: edits.value[row.key][field] };
  reviewDirty.value = true;
}
function editField(row: ReviewRow, field: string, value: string) {
  edits.value[row.key] = { ...edits.value[row.key], [field]: value };
  reviewDirty.value = true;
}
function addMapping(ignore = false) {
  const original = fromHeading.value.trim(), column = toHeading.value.trim();
  if (!original || (!column && !ignore)) return;
  mappings.value[mapDataset.value] = { ...mappings.value[mapDataset.value], [original]: ignore ? "" : column };
  fromHeading.value = ""; toHeading.value = ""; reviewDirty.value = true;
}
async function runReview() {
  const intake = props.intake;
  if ((!file.value && !intake) || busy.value || !sourceReady.value || props.closed || props.pendingBuilder || intakeBlocked.value || intakeFinished.value) return;
  issue.value = ""; receipt.value = ""; busy.value = "reading";
  const request = controller = new AbortController();
  const data = new FormData();
  const proposal = props.proposal;
  const changedProposal = proposalOutdated.value;
  const previouslyReviewed = new Map(review.value?.rows.map((row) => [row.key, row]));
  const retained = new Set(selected.value.filter(key => !changedProposal || previouslyReviewed.get(key)?.status !== "update"));
  const scope = review.value && !replacement.value ? new Set(chosen.value.map(row => row.key)) : undefined;
  if (intake) {
    const { chatId, jobId, attachmentId, requestId } = intake;
    data.append("intake", JSON.stringify({ chatId, jobId, attachmentId, requestId }));
  } else if (file.value) {
    data.append("file", file.value);
    if (proposal) data.append("proposal", JSON.stringify(proposal));
  }
  if (csv.value && fileDataset.value) data.append("dataset", fileDataset.value);
  data.append("edits", JSON.stringify(edits.value));
  data.append("mapping", JSON.stringify(mappings.value));
  if (replacement.value) data.append("source", JSON.stringify({ ...source.value, complete: true }));
  if (scope) {
    data.append("selected", JSON.stringify([...scope]));
    data.append("updates", JSON.stringify(changedProposal ? [] : chosen.value.filter(row => row.status === "update").map(row => row.key)));
  }
  try {
    const response = await transferRequest(transferUrl(props.termId, "review"), {
      method: "POST", body: data, headers: { "X-CSRF-TOKEN": props.csrf }, signal: request.signal,
    });
    const result: Review = await response.json();
    if (request.signal.aborted) return;
    selected.value = result.rows.filter((row) => {
      if (row.status === "unchanged") return false;
      if (!review.value) return row.status !== "update";
      if (!retained.has(row.key)) return false;
      if (row.status !== "update") return true;
      const old = previouslyReviewed.get(row.key);
      return old?.status === "update" && JSON.stringify(old.before) === JSON.stringify(row.before) && JSON.stringify(old.after) === JSON.stringify(row.after);
    }).map((row) => row.key);
    review.value = result;
    reviewedKeys.value = scope;
    reviewDirty.value = false;
    filter.value = result.rows.some((row) => row.status === "blocked" || row.status === "update") ? "issues" : "all";
    page.value = 0;
    await nextTick();
    reviewHeading.value?.focus({ preventScroll: true });
    reviewHeading.value?.scrollIntoView({ block: "start" });
  } catch (error) {
    if (!request.signal.aborted) {
      reportError(error instanceof Error ? error.message : "Couldn’t read the file.");
      if (error instanceof WorkspaceError && error.status === 409) emit("stale");
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
    }
  } finally { if (controller === request) busy.value = undefined; }
}
async function apply() {
  if (!readyToApply.value || !review.value || busy.value || props.closed || props.pendingBuilder || intakeBlocked.value) return;
  issue.value = ""; busy.value = "applying"; emit("busy", true); controller = new AbortController();
  try {
    const response = await transferRequest(transferUrl(props.termId, "apply"), {
      method: "POST", headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": props.csrf }, signal: controller.signal,
      body: JSON.stringify({ reviewId: review.value.reviewId, selected: chosen.value.map((row) => row.key),
        updates: chosen.value.filter((row) => row.status === "update").map((row) => row.key),
        ...(review.value.proposal ? { proposal: review.value.proposal } : {}) }),
    });
    const result: { applied: number; skipped: number; unchanged: number; revision: number; proposal?: EditorVersion["proposal"]; staged?: boolean } = await response.json();
    if (controller.signal.aborted) return;
    const destination = result.proposal ? `${result.staged ? 'Staged for Tuki review' : 'Saved to Pending Tuki review'} · version ${result.proposal.version}`
      : props.intake ? 'No rows staged' : `Draft revision ${result.revision}`;
    receipt.value = `${result.applied} applied, ${result.skipped} skipped, ${result.unchanged} unchanged. ${destination}.`;
    review.value = undefined; file.value = undefined; edits.value = {}; mappings.value = {};
    if (props.intake) intakeFinished.value = true;
    emit("applied");
  } catch (error) {
    if (!controller.signal.aborted) {
      reportError(error instanceof Error ? error.message : "Couldn’t confirm the import. Retry the same review.");
      if (error instanceof WorkspaceError && [409, 410, 422].includes(error.status)) reviewDirty.value = true;
      if (error instanceof WorkspaceError && error.status === 409) emit("stale");
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
    }
  } finally { busy.value = undefined; emit("busy", false); }
}
function downloadIssues() {
  const values = [["Sheet", "Row", "Record", "Status", "Message"], ...flagged.value.map((row) =>
    [row.dataset, String(row.row), row.label, rowLabel(row), row.message])];
  const encode = (value: string) => '"' + (/^\s*[=+@-]/.test(value) ? "'" : "") + String(value ?? "").replaceAll('"', '""') + '"';
  saveTransferBlob(new Blob(["\uFEFF" + values.map((row) => row.map(encode).join(",")).join("\r\n")], { type: "text/csv;charset=utf-8" }), "import-issues.csv");
}
watch(() => props.intake, (incoming) => {
  if (!incoming) return;
  controller?.abort();
  busy.value = undefined;
  file.value = undefined;
  issue.value = "";
  intakeFinished.value = false;
  intakeDataset.value = incoming.dataset ?? "";
  if (incoming.dataset) mapDataset.value = incoming.dataset;
  resetReview();
  if (sourceReady.value) void nextTick(runReview);
}, { immediate: true });
</script>

<template>
  <div class="transfer-body">
    <div v-if="intake" class="transfer-drop compact transfer-intake-source">
      <div><strong>{{ intake.name }}</strong><small>Tuki chat · Partial import</small></div>
      <a :href="originalUrl(intake)" download>Download original</a>
    </div>
    <template v-else>
      <input ref="picker" hidden tabindex="-1" type="file" aria-label="Import file" accept=".csv,.xlsx,.ics" :disabled="!!busy || closed"
        @change="chooseFile(($event.target as HTMLInputElement).files?.[0]); ($event.target as HTMLInputElement).value = ''" />
      <div class="transfer-drop" :class="{ dragging: isDragging, compact: !!file }"
        @dragover.prevent="isDragging = !busy && !closed" @dragleave.prevent="isDragging = false"
        @drop.prevent="isDragging = false; !closed && chooseFile($event.dataTransfer?.files[0])">
        <div><strong>{{ file?.name ?? "Drop a schedule file here" }}</strong><small v-if="!file">Excel or CSV up to 10 MiB · ICS up to 2 MiB</small></div>
        <button type="button" :disabled="!!busy || closed" @click="picker?.click()">{{ file ? "Change file" : "Choose file" }}</button>
      </div>
      <button type="button" class="transfer-link" :disabled="!!busy" @click="emit('template', dataset)">Download template</button>
    </template>
    <label v-if="csv && !intakeFinished" class="transfer-field">CSV contains<select v-model="fileDataset" :disabled="!!busy">
      <option v-if="intake" value="" disabled>Choose a dataset</option>
      <option v-for="key in names" :key="key" :value="key">{{ datasets[key] }}</option>
    </select></label>
    <details v-if="file && (!csv || ['class_placements', 'assessment_placements'].includes(dataset))" class="transfer-disclosure">
      <summary>Departmental timetable replacement</summary>
      <label class="transfer-check"><input v-model="replacement" type="checkbox" :disabled="!!busy" /> Replace one department’s venue timetable</label>
      <template v-if="replacement">
        <p>Omitted placements from this source will be listed for removal. Review each removal before applying.</p>
        <div class="transfer-form-row">
          <label class="transfer-field">Issuing department<input v-model.trim="source.issuer" :disabled="!!busy" /></label>
          <label class="transfer-field">Venue ID<input v-model.trim="source.venue" list="transfer-source-venues" :disabled="!!busy" /></label>
          <datalist id="transfer-source-venues"><option v-for="room in rooms" :key="room.id" :value="room.id">{{ room.name }}</option></datalist>
        </div>
        <label v-if="!csv" class="transfer-field">Placement sheet<select v-model="source.dataset" :disabled="!!busy">
          <option value="class_placements">Class placements</option><option value="assessment_placements">Assessment placements</option>
        </select></label>
        <div class="transfer-form-row">
          <label class="transfer-field">New source version<input v-model.trim="source.version" :disabled="!!busy" /></label>
          <label class="transfer-field">Previous version, if any<input v-model.trim="source.previousVersion" :disabled="!!busy" /></label>
        </div>
        <label class="transfer-check"><input v-model="complete" type="checkbox" :disabled="!!busy" /> This file is complete for this venue and schedule.</label>
      </template>
    </details>
    <details v-if="file || (intake && csv && intakeDataset && !intakeFinished)" class="transfer-disclosure"><summary>Map column headings</summary>
      <div v-if="!intake" class="transfer-form-row"><label class="transfer-field">Sheet<select v-model="mapDataset"><option v-for="key in names" :key="key" :value="key">{{ datasets[key] }}</option></select></label></div>
      <div class="transfer-form-row"><label class="transfer-field">File heading<input v-model="fromHeading" :list="intake?.columns?.length ? 'transfer-source-headings' : undefined" /></label>
        <label class="transfer-field">Template heading<input v-model="toHeading" list="transfer-template-headings" /></label></div>
      <datalist v-if="intake?.columns" id="transfer-source-headings"><option v-for="heading in intake.columns" :key="heading" :value="heading"></option></datalist>
      <datalist id="transfer-template-headings"><option v-for="field in review?.columns[mapDataset] ?? []" :key="field" :value="field"></option></datalist>
      <div class="transfer-chips">
        <button type="button" :disabled="!!busy || !fromHeading.trim() || !toHeading.trim()" @click="addMapping()">Map heading</button>
        <button v-if="intake && csv" type="button" :disabled="!!busy || !fromHeading.trim()" @click="addMapping(true)">Ignore column</button>
      </div>
      <div v-for="(fields, sheet) in mappings" :key="sheet"><small v-for="(target, original) in fields" :key="original">{{ datasets[sheet] }} · {{ original }} → {{ target || 'Ignored' }} </small></div>
    </details>
    <p v-if="receipt" role="status" class="transfer-receipt">{{ receipt }}</p>
    <template v-if="review">
      <p v-for="warning in review.warnings" :key="warning" class="transfer-warning">{{ warning }}</p>
      <details v-if="review.sheets.length > 1" class="transfer-disclosure"><summary>Included sheets</summary>
        <label v-for="sheet in review.sheets" :key="sheet.name" class="transfer-check"><input type="checkbox" :checked="!excludedSheets.includes(sheet.name)" @change="changeSheet(sheet.name, ($event.target as HTMLInputElement).checked)" />{{ datasets[sheet.name as Dataset] ?? sheet.name }} · {{ sheet.count }} rows</label>
      </details>
      <section class="transfer-review" aria-label="Import review">
        <h3 ref="reviewHeading" tabindex="-1">Review changes</h3>
        <p v-if="review.proposal">Pending Tuki review · version {{ review.proposal.version }}</p>
        <p>{{ counts.ready }} ready · {{ counts.update }} {{ counts.update === 1 ? 'update' : 'updates' }} · {{ counts.unchanged }} unchanged · {{ counts.blocked }} blocked</p>
        <div class="transfer-form-row"><label class="transfer-field">Show<select v-model="filter" @change="page = 0"><option value="issues">Issues and updates</option><option value="all">All rows</option></select></label>
          <button v-if="flagged.length" type="button" class="transfer-link" @click="downloadIssues">Download issues</button></div>
        <p v-if="!visible.length">{{ filter === 'issues' ? 'No issues or updates in the selected sheets.' : 'No data rows in the selected sheets.' }}</p>
        <div v-for="row in visibleRows" :key="row.key" class="transfer-review-row" :data-status="row.status">
          <label class="transfer-row-selection"><input :checked="selected.includes(row.key)" type="checkbox" :value="row.key" :disabled="row.status === 'unchanged' || !!busy" @change="toggleRow(row, $event)" />
            <span><small>{{ datasets[row.dataset] ?? row.dataset }} · {{ row.evidence ? evidencePlace(row.evidence) : `Row ${row.row}` }}</small><strong>{{ row.label }}</strong></span>
          </label>
          <span class="transfer-row-status">{{ rowLabel(row) }}</span>
          <p v-if="row.message">{{ row.message }}</p>
          <details v-if="row.evidence" class="transfer-row-evidence">
            <summary>{{ evidenceLabel(row.evidence) }}</summary>
            <p v-if="row.evidence.header">{{ row.evidence.header }}</p>
            <p v-if="row.evidence.interval">{{ row.evidence.interval.start }}–{{ row.evidence.interval.end ?? 'End time unresolved' }}</p>
            <p v-if="row.evidence.region">Region · x {{ row.evidence.region.x }}, y {{ row.evidence.region.y }}, {{ row.evidence.region.width }} × {{ row.evidence.region.height }} pt</p>
            <p v-if="typeof row.evidence.raw === 'string'" class="transfer-source-text">{{ row.evidence.raw }}</p>
            <dl v-else-if="row.evidence.raw" class="transfer-source-cells">
              <template v-for="(value, heading) in row.evidence.raw" :key="heading">
                <dt>{{ row.evidence.cells?.[heading] ? `${row.evidence.cells[heading]} · ` : '' }}{{ heading }}</dt>
                <dd>{{ value || 'Blank' }}</dd>
              </template>
            </dl>
          </details>
          <details><summary>{{ row.status === "blocked" ? "Review and correct" : "Compare values" }}</summary>
            <p v-if="row.evidence">Confirm the required fields from the source.</p>
            <p v-else-if="row.before && rowLabel(row) !== 'Remove placement'">A blank keeps the saved value. Enter [clear] in a nullable field to clear it.</p>
            <div v-for="field in review.columns[row.dataset] ?? Object.keys(row.after ?? {})" :key="field" class="transfer-difference">
              <label class="transfer-field">{{ field }}
                <small v-if="row.before && fieldText(row.before[field]) !== fieldText(row.after?.[field])">Saved · {{ fieldText(row.before[field]) || "Blank" }}</small>
                <input :value="edits[row.key]?.[field] ?? fieldText(row.after?.[field])" :disabled="!!busy || row.status === 'unchanged' || rowLabel(row) === 'Remove placement'" @input="editField(row, field, ($event.target as HTMLInputElement).value)" />
              </label>
              <button v-if="aliasTargets(row, field).length" type="button" class="transfer-link" :disabled="!!busy" @click="reuseReference(row, field)">
                Use for {{ aliasTargets(row, field).length }} matching {{ aliasTargets(row, field).length === 1 ? 'row' : 'rows' }}
              </button>
            </div>
          </details>
        </div>
        <div v-if="pageCount > 1" class="transfer-pages"><button :disabled="page === 0" @click="page--">Previous</button>
          <span>{{ page + 1 }} of {{ pageCount }}</span><button :disabled="page + 1 >= pageCount" @click="page++">Next</button></div>
      </section>
    </template>
  </div>
  <footer class="transfer-footer">
    <p v-if="issue" ref="alertBox" role="alert" tabindex="-1">{{ issue }}</p>
    <span v-else-if="closed">This term is closed.</span><span v-else-if="pendingBuilder">Close the builder to save its changes first.</span>
    <span v-else-if="intakeBlocked" role="status">Approve or decline the pending Tuki proposal before staging more rows.</span>
    <span v-else-if="proposalOutdated" role="status">The pending review changed. Review this file again.</span>
    <span v-else-if="replacement && review && !allChangesSelected" role="status">Select each update and removal to replace this timetable.</span>
    <span v-else-if="review" role="status">{{ chosen.length }} selected{{ blocked ? ` · ${blocked} blocked` : '' }}</span>
    <button v-if="!intakeFinished && (!review || needsReview)" type="button" class="transfer-primary"
      :disabled="(!file && !intake) || !sourceReady || !!busy || closed || pendingBuilder || intakeBlocked" @click="runReview">
      <span v-if="busy === 'reading'" class="card-save-spinner" aria-hidden="true"></span>
      {{ busy === 'reading' ? 'Reading file…' : review ? 'Review again' : 'Review changes' }}
    </button>
    <button v-else-if="review && !intakeFinished" type="button" class="transfer-primary"
      :disabled="!readyToApply || !!busy || closed || pendingBuilder || intakeBlocked" @click="apply">
      <span v-if="busy === 'applying'" class="card-save-spinner" aria-hidden="true"></span>
      {{ busy === 'applying' ? 'Applying…' : intake ? 'Stage for Tuki review' : review.proposal ? 'Apply to pending review' : 'Apply to draft' }}
    </button>
  </footer>
</template>

<style scoped>
.transfer-intake-source { overflow-wrap: anywhere; }
.transfer-intake-source a { flex: none; color: inherit; text-decoration: underline; }
.transfer-row-evidence { overflow-wrap: anywhere; }
.transfer-source-text { white-space: pre-wrap; }
.transfer-source-cells { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 4px 8px; margin: 4px 0; }
.transfer-source-cells dt { font-weight: 650; }
.transfer-source-cells dd { margin: 0; }
</style>
