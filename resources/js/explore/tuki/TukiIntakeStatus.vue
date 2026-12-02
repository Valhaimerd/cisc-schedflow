<script setup lang="ts">
import { computed, nextTick, onUnmounted, shallowRef, useTemplateRef, watch } from "vue";
import { scheduleRequest, WorkspaceError } from "../schedule-workspace-api";
import type { Dataset, IntakeTransfer } from "../transfer-files";
import type { FilePurpose, IntakeJobReference } from "./use-tuki-history";
import TukiPlanOptions from "./TukiPlanOptions.vue";
import type { PlanningResult } from "./tuki-planning";

type FindingTable = { columns: string[]; rows?: Record<string, string>[] };
type FileFinding = { attachment: { id: string; name: string }; purpose?: FilePurpose; findings: { rowCount?: number; message?: string | null;
  cardDetails?: { subject_code: string; section: string; instructor: string }[]; lines?: { raw: string }[];
  kind?: IntakeTransfer["kind"]; dataset?: Dataset | null; table?: FindingTable; tables?: Record<string, FindingTable> } };
type IntakeJob = IntakeJobReference & { progress?: { completed: number; total: number }; retryable?: boolean; message?: string; awaitingDecision?: boolean;
  result?: { files: FileFinding[] } | PlanningResult };
const props = defineProps<{ path: string; reference: IntakeJobReference; csrf: string; active: boolean; version: string; reviewAvailable: boolean; pending: boolean;
  planSelectable?: boolean; staging?: boolean }>();
const emit = defineEmits<{ expired: []; review: [source: Omit<IntakeTransfer, "chatId">]; select: [optionId: string, trigger: MouseEvent] }>();
const statusRegion = useTemplateRef<HTMLParagraphElement>("statusRegion");
const job = shallowRef<IntakeJob>(props.reference);
const issue = shallowRef("");
const issueCanRefresh = shallowRef(true);
const working = shallowRef<"retry" | "refresh">();
let timer: ReturnType<typeof setTimeout> | undefined;
let request: AbortController | undefined;
let loadedVersion: string | undefined;
const semester = computed(() => props.reference.kind === "semester");
const inProgress = computed(() => job.value.status === "queued" || job.value.status === "running");
const plan = computed(() => job.value.result && "options" in job.value.result ? job.value.result : null);
const files = computed(() => job.value.result && "files" in job.value.result ? job.value.result.files
  .filter(file => !props.reference.attachmentId || file.attachment.id === props.reference.attachmentId) : []);
const purpose = (file: FileFinding) => props.reference.purpose ?? file.purpose ?? "review";
function canReview(file: FileFinding) {
  return props.reviewAvailable && !props.pending && file.findings.kind && purpose(file) !== "summary" &&
    (file.findings.rowCount || (purpose(file) === "cards" && file.findings.cardDetails?.length));
}
function summary(file: FileFinding) {
  const findings = file.findings;
  const rows = (findings.table?.rows ?? Object.values(findings.tables ?? {}).flatMap(table => table.rows ?? [])).slice(0, 8);
  if (rows.length) return rows.map(row => [row.subject_code, row.section, ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"][Number(row.weekday) - 1],
    row.start_time, row.duration_minutes && `${row.duration_minutes} min`, row.room_id].filter(Boolean).join(" · ") || Object.values(row).join(" · "));
  return findings.lines?.slice(0, 8).map(line => line.raw) ?? [];
}

const label = computed(() => {
  if (semester.value) {
    switch (job.value.status) {
      case "queued": return "Waiting to plan the semester…";
      case "running": return "Checking timetable options…";
      case "ready": return "Semester planning complete";
      case "stale": return job.value.message || "The schedule or proposal changed. Ask for a new semester plan.";
      case "failed": return job.value.message || "Semester planning stopped.";
    }
  }
  switch (job.value.status) {
    case "queued": return "Waiting to process files…";
    case "running": return job.value.progress?.total ? `Processing files · ${job.value.progress.completed} of ${job.value.progress.total}` : "Processing files…";
    case "ready": return "File processing complete";
    case "stale": return props.pending ? "The schedule changed during intake. Approve or decline the pending Tuki proposal before staging more rows."
      : job.value.message || "The schedule changed. Send the files again with the current schedule.";
    case "failed": return job.value.message || "File processing stopped.";
    default: return "File processing status is unavailable.";
  }
});
function reviewFile(file: FileFinding) {
  const { attachment, findings } = file;
  if (!canReview(file) || !findings.kind) return;
  emit("review", { jobId: job.value.id, attachmentId: attachment.id, requestId: props.reference.requestId, name: attachment.name, kind: findings.kind,
    dataset: findings.dataset ?? undefined, columns: findings.table?.columns });
}

function stop() {
  clearTimeout(timer);
  request?.abort();
  working.value = undefined;
}
async function load(action?: "retry" | "refresh") {
  stop();
  const version = props.version;
  const active = new AbortController();
  request = active;
  working.value = action;
  if (action !== "refresh") issue.value = "";
  const path = props.path + "/intake-jobs/" + encodeURIComponent(props.reference.id);
  try {
    const result = await scheduleRequest<{ job: IntakeJob }>(path + (action === "retry" ? "/retry" : ""), {
      method: action === "retry" ? "POST" : "GET", csrf: props.csrf, signal: active.signal,
    });
    if (active.signal.aborted) return;
    job.value = result.job;
    issue.value = "";
    if (action) {
      await nextTick();
      if (document.activeElement === document.body) statusRegion.value?.focus({ preventScroll: true });
    }
  } catch (reason) {
    if (active.signal.aborted) return;
    if (reason instanceof WorkspaceError && (reason.status === 401 || reason.status === 419)) {
      stop();
      emit("expired");
      return;
    }
    issueCanRefresh.value = !(reason instanceof WorkspaceError && reason.status === 404);
    issue.value = !issueCanRefresh.value ? (semester.value ? "Semester planning details are no longer available." : "File processing details are no longer available.")
      : reason instanceof WorkspaceError ? reason.message : "Could not retrieve progress.";
  } finally {
    if (!active.signal.aborted) {
      loadedVersion = version;
      working.value = undefined;
      if (props.active && !issue.value && inProgress.value) {
        timer = setTimeout(() => void load(), 1250);
      }
    }
  }
}
watch([() => props.active, () => props.version], ([active, version]) => {
  if (active) {
    if (loadedVersion !== version || (!issue.value && inProgress.value)) void load();
  } else {
    if (working.value) loadedVersion = undefined;
    stop();
  }
}, { immediate: true });
onUnmounted(stop);
</script>

<template>
  <div class="tuki-intake-status">
    <p v-if="!issue || issueCanRefresh" ref="statusRegion" tabindex="-1" role="status">{{ label }}</p>
    <template v-if="issue">
      <p class="tuki-intake-issue" role="alert">{{ issue }}</p>
      <button v-if="issueCanRefresh" type="button" :disabled="working === 'refresh'" @click="load('refresh')">
        {{ working === 'refresh' ? 'Refreshing…' : 'Refresh progress' }}
      </button>
    </template>
    <button v-else-if="job.status === 'failed' && job.retryable" type="button" :disabled="working === 'retry'" @click="load('retry')">
      {{ working === 'retry' ? 'Restarting…' : semester ? 'Retry semester planning' : 'Retry file processing' }}
    </button>
    <TukiPlanOptions v-else-if="job.status === 'ready' && plan" :plan="plan" :busy="staging"
      :selectable="planSelectable && !pending && !job.awaitingDecision" @select="(id, event) => emit('select', id, event)" />
    <ul v-else-if="job.status === 'ready' && files.length" class="tuki-intake-files" aria-label="File findings">
      <li v-for="file in files" :key="file.attachment.id">
        <strong>{{ file.attachment.name }}</strong>
        <p v-if="file.findings.rowCount">{{ file.findings.rowCount }} {{ file.findings.rowCount === 1 ? 'row' : 'rows' }} found</p>
        <p v-if="file.findings.message">{{ file.findings.message }}</p>
        <ul v-if="purpose(file) === 'summary'" aria-label="Source summary">
          <li v-for="(line, index) in summary(file)" :key="index">{{ line }}</li>
        </ul>
        <button v-if="canReview(file)" type="button"
          :aria-label="'Review rows from ' + file.attachment.name" @click="reviewFile(file)">Review rows</button>
      </li>
    </ul>
    <p v-if="pending && reviewAvailable && job.status === 'ready' && files.some(file => file.findings.rowCount)">
      Approve or decline the pending Tuki proposal before staging more rows.
    </p>
  </div>
</template>

<style scoped>
.tuki-intake-status { margin-block: 6px; padding: 6px 8px; border: 1px solid var(--app-line); border-radius: 8px; background: var(--app-soft); font-size: 13px; }
.tuki-intake-status p { margin: 0; }
.tuki-intake-status button { margin-block-start: 5px; min-height: 36px; }
.tuki-intake-issue { color: var(--app-danger); }
.tuki-intake-files { display: grid; gap: 6px; margin: 6px 0 0; padding: 0; list-style: none; overflow-wrap: anywhere; }
</style>
