<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, shallowRef, useTemplateRef, watch } from "vue";
import { rooms } from "../../../lib/rooms";
import { datasets, saveTransferBlob, transferRequest, transferUrl, type Dataset } from "./transfer-files";
import { WorkspaceError } from "./schedule-workspace-api";

type ReviewRow = {
  key: string; dataset: Dataset; row: number | string; label: string; status: "ready" | "unchanged" | "update" | "blocked";
  before: Record<string, unknown> | null; after: Record<string, unknown> | null; message: string;
};
type Review = { reviewId: string; expectedRevision: number; rows: ReviewRow[]; warnings: string[];
  sheets: { name: string; count: number }[]; columns: Partial<Record<Dataset, string[]>>; expiresAt: string };
const props = defineProps<{ termId: string; csrf: string; closed: boolean; pendingBuilder: boolean }>();
const emit = defineEmits<{ template: [dataset: Dataset]; expired: []; applied: []; busy: [value: boolean] }>();
const picker = useTemplateRef<HTMLInputElement>("picker");
const alertBox = useTemplateRef<HTMLElement>("alertBox");
const reviewHeading = useTemplateRef<HTMLElement>("reviewHeading");
const file = shallowRef<File>();
const dataset = shallowRef<Dataset>("class_placements");
const names = Object.keys(datasets) as Dataset[];
const csv = computed(() => file.value?.name.toLowerCase().endsWith(".csv"));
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
const sourceReady = computed(() => !replacement.value || (complete.value && source.value.issuer.trim() && source.value.venue.trim() && source.value.version.trim()));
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
const chosen = computed(() => rows.value.filter((row) => selected.value.includes(row.key)));
const needsReview = computed(() => reviewDirty.value || (reviewedKeys.value && chosen.value.some((row) => !reviewedKeys.value!.has(row.key))));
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
  file.value = next; review.value = undefined; edits.value = {}; mappings.value = {}; selected.value = [];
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
function addMapping() {
  const original = fromHeading.value.trim(), column = toHeading.value.trim();
  if (!original || !column) return;
  mappings.value[mapDataset.value] = { ...mappings.value[mapDataset.value], [original]: column };
  fromHeading.value = ""; toHeading.value = ""; reviewDirty.value = true;
}
async function runReview() {
  if (!file.value || busy.value || !sourceReady.value) return;
  issue.value = ""; receipt.value = ""; busy.value = "reading"; controller = new AbortController();
  const data = new FormData();
  const scope = review.value && !replacement.value ? new Set(chosen.value.map((row) => row.key)) : undefined;
  data.append("file", file.value);
  if (csv.value) data.append("dataset", dataset.value);
  data.append("edits", JSON.stringify(edits.value));
  data.append("mapping", JSON.stringify(mappings.value));
  if (replacement.value) data.append("source", JSON.stringify({ ...source.value, complete: true }));
  if (scope) {
    data.append("selected", JSON.stringify([...scope]));
    data.append("updates", JSON.stringify(chosen.value.filter((row) => row.status === "update").map((row) => row.key)));
  }
  try {
    const response = await transferRequest(transferUrl(props.termId, "review"), {
      method: "POST", body: data, headers: { "X-CSRF-TOKEN": props.csrf }, signal: controller.signal,
    });
    const result: Review = await response.json();
    if (controller.signal.aborted) return;
    const previous = new Map(review.value?.rows.map((row) => [row.key, row]));
    selected.value = result.rows.filter((row) => {
      if (row.status === "unchanged") return false;
      if (!review.value) return row.status !== "update";
      if (!selected.value.includes(row.key)) return false;
      if (row.status !== "update") return true;
      const old = previous.get(row.key);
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
    if (!controller.signal.aborted) {
      reportError(error instanceof Error ? error.message : "Couldn’t read the file.");
      if (error instanceof WorkspaceError && error.status === 401) emit("expired");
    }
  } finally { busy.value = undefined; }
}
async function apply() {
  if (!readyToApply.value || !review.value || busy.value || props.closed || props.pendingBuilder) return;
  issue.value = ""; busy.value = "applying"; emit("busy", true); controller = new AbortController();
  try {
    const response = await transferRequest(transferUrl(props.termId, "apply"), {
      method: "POST", headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": props.csrf }, signal: controller.signal,
      body: JSON.stringify({ reviewId: review.value.reviewId, selected: chosen.value.map((row) => row.key),
        updates: chosen.value.filter((row) => row.status === "update").map((row) => row.key) }),
    });
    const result: { applied: number; skipped: number; unchanged: number; revision: number } = await response.json();
    if (controller.signal.aborted) return;
    receipt.value = `${result.applied} applied, ${result.skipped} skipped, ${result.unchanged} unchanged. Draft revision ${result.revision}.`;
    review.value = undefined; file.value = undefined; edits.value = {}; mappings.value = {};
    emit("applied");
  } catch (error) {
    if (!controller.signal.aborted) {
      reportError(error instanceof Error ? error.message : "Couldn’t confirm the import. Retry the same review.");
      if (error instanceof WorkspaceError && [409, 410, 422].includes(error.status)) reviewDirty.value = true;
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
</script>

<template>
  <div class="transfer-body">
    <input ref="picker" hidden tabindex="-1" type="file" aria-label="Import file" accept=".csv,.xlsx,.ics" :disabled="!!busy || closed"
      @change="chooseFile(($event.target as HTMLInputElement).files?.[0]); ($event.target as HTMLInputElement).value = ''" />
    <div class="transfer-drop" :class="{ dragging: isDragging, compact: !!file }"
      @dragover.prevent="isDragging = !busy && !closed" @dragleave.prevent="isDragging = false"
      @drop.prevent="isDragging = false; !closed && chooseFile($event.dataTransfer?.files[0])">
      <div><strong>{{ file?.name ?? "Drop a schedule file here" }}</strong><small v-if="!file">Excel or CSV up to 10 MiB · ICS up to 2 MiB</small></div>
      <button type="button" :disabled="!!busy || closed" @click="picker?.click()">{{ file ? "Change file" : "Choose file" }}</button>
    </div>
    <button type="button" class="transfer-link" :disabled="!!busy" @click="emit('template', dataset)">Download template</button>
    <label v-if="csv" class="transfer-field">CSV contains<select v-model="dataset" :disabled="!!busy" @change="review = undefined; edits = {}">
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
    <details v-if="file" class="transfer-disclosure"><summary>Map column headings</summary>
      <div class="transfer-form-row"><label class="transfer-field">Sheet<select v-model="mapDataset"><option v-for="key in names" :key="key" :value="key">{{ datasets[key] }}</option></select></label></div>
      <div class="transfer-form-row"><label class="transfer-field">File heading<input v-model="fromHeading" /></label>
        <label class="transfer-field">Template heading<input v-model="toHeading" list="transfer-template-headings" /></label></div>
      <datalist id="transfer-template-headings"><option v-for="field in review?.columns[mapDataset] ?? []" :key="field" :value="field"></option></datalist>
      <button type="button" :disabled="!!busy || !fromHeading.trim() || !toHeading.trim()" @click="addMapping">Map heading</button>
      <div v-for="(fields, sheet) in mappings" :key="sheet"><small v-for="(target, original) in fields" :key="original">{{ datasets[sheet] }} · {{ original }} → {{ target }} </small></div>
    </details>
    <p v-if="receipt" role="status" class="transfer-receipt">{{ receipt }}</p>
    <template v-if="review">
      <p v-for="warning in review.warnings" :key="warning" class="transfer-warning">{{ warning }}</p>
      <details v-if="review.sheets.length > 1" class="transfer-disclosure"><summary>Included sheets</summary>
        <label v-for="sheet in review.sheets" :key="sheet.name" class="transfer-check"><input type="checkbox" :checked="!excludedSheets.includes(sheet.name)" @change="changeSheet(sheet.name, ($event.target as HTMLInputElement).checked)" />{{ datasets[sheet.name as Dataset] ?? sheet.name }} · {{ sheet.count }} rows</label>
      </details>
      <section class="transfer-review" aria-label="Import review">
        <h3 ref="reviewHeading" tabindex="-1">Review changes</h3>
        <p>{{ counts.ready }} ready · {{ counts.update }} updates · {{ counts.unchanged }} unchanged · {{ counts.blocked }} blocked</p>
        <div class="transfer-form-row"><label class="transfer-field">Show<select v-model="filter" @change="page = 0"><option value="issues">Issues and updates</option><option value="all">All rows</option></select></label>
          <button v-if="flagged.length" type="button" class="transfer-link" @click="downloadIssues">Download issues</button></div>
        <p v-if="!visible.length">{{ filter === 'issues' ? 'No issues or updates in the selected sheets.' : 'No data rows in the selected sheets.' }}</p>
        <div v-for="row in visibleRows" :key="row.key" class="transfer-review-row" :data-status="row.status">
          <label class="transfer-row-selection"><input v-model="selected" type="checkbox" :value="row.key" :disabled="row.status === 'unchanged' || !!busy" />
            <span><small>{{ datasets[row.dataset] ?? row.dataset }} · Row {{ row.row }}</small><strong>{{ row.label }}</strong></span>
          </label>
          <span class="transfer-row-status">{{ rowLabel(row) }}</span>
          <p v-if="row.message">{{ row.message }}</p>
          <details><summary>{{ row.status === "blocked" ? "Review and correct" : "Compare values" }}</summary>
            <p v-if="row.before && rowLabel(row) !== 'Remove placement'">A blank keeps the saved value. Enter [clear] in a nullable field to clear it.</p>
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
    <span v-else-if="replacement && review && !allChangesSelected" role="status">Select each update and removal to replace this timetable.</span>
    <span v-else-if="review" role="status">{{ chosen.length }} selected{{ blocked ? ` · ${blocked} blocked` : '' }}</span>
    <button v-if="!review || needsReview" type="button" class="transfer-primary" :disabled="!file || !sourceReady || !!busy || closed || pendingBuilder" @click="runReview">
      <span v-if="busy === 'reading'" class="card-save-spinner" aria-hidden="true"></span>
      {{ busy === 'reading' ? 'Reading file…' : review ? 'Review again' : 'Review changes' }}
    </button>
    <button v-else type="button" class="transfer-primary" :disabled="!readyToApply || !!busy || closed || pendingBuilder" @click="apply">
      <span v-if="busy === 'applying'" class="card-save-spinner" aria-hidden="true"></span>
      {{ busy === 'applying' ? 'Applying…' : 'Apply to draft' }}
    </button>
  </footer>
</template>
