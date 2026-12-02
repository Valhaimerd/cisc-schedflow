<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onDeactivated, shallowRef, useTemplateRef, watch } from "vue";
import { assessmentDateLabel, scheduleRoomName, timeRange, weekDays, type PreviewEntry } from "./preview-schedule";
import { scheduleRequest, WorkspaceError, type EditorTerm, type EditorVersion, type ScheduleReleaseReview } from "./schedule-workspace-api";
import WorkspaceNavIcon from "./WorkspaceNavIcon.vue";
import WorkspacePanelStatus from "./WorkspacePanelStatus.vue";
import { dialogBackdrop } from "./dialog-backdrop";

type Publication = { termId: string; revision: number; releaseId: string; created: boolean };
const props = defineProps<{
  termId: string; termLabel: string; csrf: string; disabled: boolean; loadingSnapshot?: boolean;
  revision?: number; releaseId?: string | null; checkFreshness: (force?: boolean) => Promise<boolean>;
  proposal?: EditorVersion["proposal"];
}>();
const emit = defineEmits<{ published: [result: Publication]; cleared: [draft: EditorTerm]; expired: [] }>();
const launcher = useTemplateRef<HTMLButtonElement>("launcher");
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const cancelButton = useTemplateRef<HTMLButtonElement>("cancelButton");
const review = shallowRef<ScheduleReleaseReview>();
const issue = shallowRef("");
const updatedNotice = shallowRef("");
const loading = shallowRef(false);
const saving = shallowRef(false);
const backdrop = dialogBackdrop(close, () => loading.value || saving.value);
const clearing = shallowRef(false);
let reviewRequest: AbortController | undefined;
const reviewKey = computed(() => JSON.stringify([props.termId, props.revision, props.releaseId, props.proposal?.id, props.proposal?.version]));
const launcherLabel = computed(() => props.proposal ? "Review publication readiness" : "Publish");
let acceptedKey: string | undefined;

const actionsAllowed = computed(() => !props.proposal && !review.value?.proposal && !loading.value && !saving.value && !props.disabled);
const canPublish = computed(() => actionsAllowed.value && !!review.value && !review.value.blockers.length
  && review.value.revision !== review.value.published?.revision);
const canClear = computed(() => actionsAllowed.value && !!review.value?.canClearEdits && review.value.hasScheduleEdits);
const changeKinds = ["added", "changed", "removed"] as const;
const changeLabels = { added: "+ Added", changed: "↔ Changed", removed: "− Removed" };
const changeOrder = { removed: 0, changed: 1, added: 2 };
const changes = computed(() => (review.value?.changes ?? []).flatMap(({ before, after }) => {
  const meeting = after ?? before;
  if (!meeting) return [];
  const kind: typeof changeKinds[number] = before && after ? "changed" : after ? "added" : "removed";
  return [{ kind, meeting, details: bookingDetails(meeting), comparison: before && after ? compareMeetings(before, after) : undefined }];
}).sort((a, b) => changeOrder[a.kind] - changeOrder[b.kind]));
const changeGroups = computed(() => [
  { mode: "schedule", title: "Class Schedule" },
  { mode: "exam", title: "Reserved Schedule" },
].map((group) => ({
  ...group,
  changes: changes.value.filter(({ meeting }) => meeting.mode === group.mode),
})).filter(({ changes }) => changes.length));
const changeSummary = computed(() => changeKinds.map((kind) => {
  const count = changes.value.filter((change) => change.kind === kind).length;
  return count ? `${count} ${kind}` : "";
}).filter(Boolean).join(" · "));
const status = computed(() => {
  const candidate = review.value;
  if (!candidate) return;
  if (candidate.blockers.length) return { tone: "blocked", label: "Publishing blocked" };
  if (candidate.revision === candidate.published?.revision) {
    return { tone: "neutral", label: "Already published", message: "The guest timetable already uses this revision." };
  }
  if (!changes.value.length) {
    return { tone: "neutral", label: "No guest timetable changes", message: "Publishing records this revision. The guest timetable stays the same." };
  }
  const timetable = changeGroups.value.length === 2
    ? "both timetables"
    : changeGroups.value[0]?.mode === "schedule" ? "Class Schedule" : "Reserved Schedule";
  return { tone: "ready", label: "Ready to publish", message: `Publishing updates ${timetable} for this term.` };
});

onBeforeUnmount(() => reviewRequest?.abort());
onDeactivated(() => {
  reviewRequest?.abort();
  dialog.value?.close();
});
watch(reviewKey, () => {
  if (loading.value || saving.value || !dialog.value?.open) return;
  if (review.value) {
    updatedNotice.value = "The draft or published release changed. Review the latest changes before confirming.";
    if (clearing.value) void changeConfirmation(false);
  }
  void loadReview();
});

function bookingDetails(entry: PreviewEntry) {
  return {
    day: entry.mode === "exam" ? assessmentDateLabel(entry) : weekDays[entry.day],
    time: timeRange(entry),
    venue: entry.roomLabel || scheduleRoomName(entry.roomId),
    identity: [entry.subject, entry.label, entry.section].filter(Boolean).join(" · "),
    assessmentType: entry.assessmentType ?? "No assessment type",
    labSection: entry.lab?.baseSection ? `Lab for ${entry.lab.baseSection}` : "No lab group",
  };
}

function compareMeetings(before: PreviewEntry, after: PreviewEntry) {
  const previous = bookingDetails(before);
  const next = bookingDetails(after);
  const fields = (["identity", "day", "time", "venue", "assessmentType", "labSection"] as const)
    .filter((field) => field === "day" || field === "time" || field === "venue" || previous[field] !== next[field]);
  return [
    { label: "Currently public", values: previous },
    { label: review.value?.source === "pending" ? "Pending Tuki review" : "After publishing", values: next },
  ].map(({ label, values }) => ({
    label,
    fields: fields.map((field) => ({ value: values[field], changed: previous[field] !== next[field] })),
  }));
}

function errorMessage(error: unknown) {
  if (error instanceof WorkspaceError && error.status === 401) {
    emit("expired");
    return "Your registrar session expired. Log in to continue.";
  }
  return error instanceof Error ? error.message : "The schedule could not be updated. Try again.";
}

async function loadReview(force = false, check = true) {
  reviewRequest?.abort();
  const request = new AbortController();
  reviewRequest = request;
  loading.value = true;
  try {
    if (check && !(await props.checkFreshness(force))) {
      throw new Error("Couldn’t check the current revision. Try again.");
    }
    if (request.signal.aborted) return;
    const key = reviewKey.value;
    if (!force && acceptedKey === key && review.value) return;
    const source = props.proposal ? "?source=pending" : "";
    const candidate = await scheduleRequest<ScheduleReleaseReview>(`terms/${props.termId}/release${source}`, { signal: request.signal });
    if (request.signal.aborted) return;
    if (reviewKey.value !== key) {
      void loadReview();
      return;
    }
    review.value = candidate;
    acceptedKey = candidate.revision === props.revision
      && candidate.proposal?.id === props.proposal?.id && candidate.proposal?.version === props.proposal?.version
      && (props.releaseId === undefined || props.releaseId === (candidate.published?.id ?? null)) ? key : undefined;
  } catch (error) {
    if (!request.signal.aborted) {
      review.value = undefined;
      issue.value = errorMessage(error);
    }
  } finally {
    if (reviewRequest === request) loading.value = false;
  }
}

function open() {
  if (props.disabled) return;
  issue.value = "";
  updatedNotice.value = "";
  clearing.value = false;
  dialog.value?.showModal();
  void loadReview();
}

function close() {
  reviewRequest?.abort();
  dialog.value?.close();
  launcher.value?.focus();
}

async function changeConfirmation(value: boolean) {
  clearing.value = value;
  await nextTick();
  cancelButton.value?.focus();
}

function cancel() {
  if (saving.value) return;
  if (clearing.value) void changeConfirmation(false);
  else close();
}

async function confirm() {
  const candidate = review.value;
  const discard = clearing.value;
  if (!candidate || !(discard ? canClear.value : canPublish.value)) return;
  saving.value = true;
  issue.value = "";
  updatedNotice.value = "";
  try {
    if (discard) {
      const draft = await scheduleRequest<EditorTerm>(`terms/${props.termId}/commands`, {
        method: "POST", csrf: props.csrf,
        body: { action: "clear-unpublished", expectedRevision: candidate.revision, input: { publishedReleaseId: candidate.published?.id } },
      });
      emit("cleared", draft);
    } else {
      const result = await scheduleRequest<Publication>(`terms/${props.termId}/release`, {
        method: "POST", csrf: props.csrf, body: { expectedRevision: candidate.revision },
      });
      emit("published", result);
    }
    review.value = undefined;
    acceptedKey = undefined;
    close();
  } catch (error) {
    const message = errorMessage(error);
    const code = error instanceof WorkspaceError ? error.status : undefined;
    if (code === 409 || (code === 422 && !discard)) {
      if (code === 409) updatedNotice.value = message;
      void changeConfirmation(false);
      await loadReview(true, false);
      if (code === 422 && review.value && !review.value.blockers.length) issue.value = message;
    } else if (code === undefined || code >= 500) {
      review.value = undefined;
      acceptedKey = undefined;
      issue.value = "Couldn’t verify the result. Reload the review before trying again.";
      if (discard) void changeConfirmation(false);
    } else {
      issue.value = message;
    }
  } finally {
    saving.value = false;
    if (dialog.value?.open) {
      await nextTick();
      cancelButton.value?.focus();
    }
  }
}
</script>

<template>
  <button ref="launcher" type="button" class="overlay-toggle workspace-icon-control publish-launcher" :aria-label="launcherLabel" aria-haspopup="dialog"
    :disabled="disabled" :data-loading="loadingSnapshot || loading || undefined" @click="open">
    <WorkspaceNavIcon name="publish" :label="launcherLabel" />
  </button>
  <dialog ref="dialog" class="publish-dialog" aria-labelledby="publish-heading" v-on="backdrop" @cancel.prevent="cancel">
    <div class="publish-layout">
      <header>
        <h2 id="publish-heading">{{ clearing ? "Clear unpublished edits?" : proposal ? launcherLabel : "Review and publish" }}</h2>
        <p class="publish-meta">{{ termLabel }}</p>
        <p v-if="review && !clearing" class="publish-revisions">
          {{ review.published ? `Public revision ${review.published.revision}` : "First publication" }}
          <span aria-hidden="true"> → </span>
          {{ review.source === "pending" ? `Pending Tuki review · version ${review.proposal?.version}` : `Draft revision ${review.revision}` }}
        </p>
      </header>
      <div class="publish-body">
        <div v-if="issue" role="alert" class="publish-status" data-tone="blocked">
          <strong>{{ review ? "Action needs attention" : "Review unavailable" }}</strong>
          <p>{{ issue }}</p>
        </div>
        <WorkspacePanelStatus v-if="loading" message="Loading the schedule review…" loading />
        <template v-else-if="review">
          <WorkspacePanelStatus v-if="saving" :message="clearing ? 'Clearing unpublished edits…' : 'Publishing the reviewed revision…'" loading />
          <template v-if="clearing">
            <div class="publish-status" data-tone="blocked">
              <strong>Restore the draft from published revision {{ review.published?.revision }}?</strong>
              <p>This restores schedule cards, placements, and suspensions for this term.</p>
            </div>
            <p>The guest timetable stays the same. Your catalog, headcounts, and term settings stay in place.</p>
          </template>
          <template v-else>
            <div v-if="updatedNotice" class="publish-status" data-tone="neutral" role="alert">
              <strong>Review updated</strong>
              <p>{{ updatedNotice }}</p>
            </div>
            <div v-if="status && !saving" class="publish-status" :data-tone="status.tone" role="status">
              <strong>{{ status.label }}</strong>
              <p v-if="status.message">{{ status.message }}</p>
              <ul v-if="review.blockers.length" class="publish-blockers">
                <li v-for="blocker in review.blockers" :key="blocker">{{ blocker }}</li>
              </ul>
            </div>
            <section v-if="changeGroups.length" aria-labelledby="publish-changes">
              <div class="publish-changes-heading">
                <h3 id="publish-changes">Guest timetable changes</h3>
                <span class="publish-meta">{{ changeSummary }}</span>
              </div>
              <details v-for="group in changeGroups" :key="group.mode" class="publish-change-group" open>
                <summary>{{ group.title }} <span class="publish-meta">{{ group.changes.length }} {{ group.changes.length === 1 ? "change" : "changes" }}</span></summary>
                <ul>
                  <li v-for="change in group.changes" :key="change.meeting.id" class="publish-change">
                    <span class="publish-change-tag" :data-kind="change.kind">{{ changeLabels[change.kind] }}</span>
                    <div>
                      <p><strong>{{ change.meeting.subject }}</strong> <span class="publish-meta">{{ [change.meeting.label, change.meeting.section].filter(Boolean).join(" · ") }}</span></p>
                      <dl v-if="change.comparison" class="publish-comparison">
                        <div v-for="column in change.comparison" :key="column.label">
                          <dt>{{ column.label }}</dt>
                          <dd>
                            <template v-for="(field, index) in column.fields" :key="index">
                              <span v-if="index" aria-hidden="true"> · </span><span :class="{ 'publish-field-changed': field.changed }">{{ field.value }}</span>
                            </template>
                          </dd>
                        </div>
                      </dl>
                      <p v-else class="publish-meeting">{{ change.details.day }} · {{ change.details.time }} · {{ change.details.venue }}</p>
                    </div>
                  </li>
                </ul>
              </details>
            </section>
            <p v-if="review.unplacedCards" class="publish-private">
              <strong>Stays private</strong> <span>{{ review.unplacedCards }} unplaced {{ review.unplacedCards === 1 ? "card" : "cards" }}</span>
            </p>
            <p v-if="!review.canClearEdits && !review.proposal" class="publish-meta">Clear edits requires an editable term and a restorable published draft.</p>
          </template>
        </template>
        <button v-else type="button" class="overlay-toggle publish-retry" @click="issue = ''; loadReview(true)">Retry</button>
      </div>
      <footer class="publish-actions">
        <button v-if="!clearing" type="button" class="overlay-toggle publish-clear" :disabled="!canClear" @click="changeConfirmation(true)">Clear edits</button>
        <button ref="cancelButton" type="button" class="overlay-toggle" :disabled="saving" autofocus @click="cancel">Cancel</button>
        <button v-if="clearing" type="button" class="overlay-toggle publish-danger" :disabled="!canClear" @click="confirm">{{ saving ? "Clearing edits…" : "Confirm clear edits" }}</button>
        <button v-else type="button" class="overlay-toggle publish-primary" :disabled="!canPublish" @click="confirm">{{ saving && !loading ? "Publishing…" : "Confirm publish" }}</button>
      </footer>
    </div>
  </dialog>
</template>

<style scoped>
.publish-launcher {
  min-height: 44px;
  border: 0;
  border-inline-start: 1px solid var(--line);
  border-radius: 7px;
  background: transparent;
}

.publish-dialog {
  --publish-muted: var(--app-muted);
  --publish-soft: var(--app-inset);
  --publish-positive: var(--app-positive-surface);
  --publish-negative: var(--app-danger);
  --publish-warning: light-dark(#fff1e9, #4d3029);
  box-sizing: border-box;
  width: min(880px, calc(100% - 32px));
  max-height: calc(100dvh - 32px);
  padding: 0;
  border: 1px solid var(--line);
  border-radius: 12px;
  color: var(--ink);
  background: var(--app-surface);
}

.publish-dialog::backdrop { background: var(--app-backdrop); }
.publish-layout { display: flex; flex-direction: column; max-height: inherit; }
.publish-layout :is(h2, h3, p, ul, dl, dd) { margin: 0; }
.publish-layout h2 { font-size: 1.25rem; }
.publish-layout h3 { font-size: 1rem; }
.publish-layout > :is(header, div, footer) { padding: 14px clamp(12px, 3vw, 22px); }
.publish-layout > :is(header, footer) { flex-shrink: 0; }
.publish-layout header { border-bottom: 1px solid var(--line); }
.publish-layout header .publish-meta { margin-top: 3px; }
.publish-layout .publish-revisions { margin-top: 7px; }
.publish-meta, .publish-revisions { color: var(--publish-muted); font-size: .8125rem; }
.publish-body { display: grid; gap: 14px; overflow: auto; min-height: 0; overscroll-behavior: contain; scrollbar-gutter: stable; }
.publish-status { padding: 10px 12px; border-radius: 7px; background: var(--publish-soft); overflow-wrap: anywhere; }
.publish-status[data-tone="ready"] { background: var(--publish-positive); }
.publish-status[data-tone="blocked"] { background: var(--publish-warning); color: var(--publish-negative); }
.publish-status p { margin-top: 3px; }
.publish-status .publish-blockers { margin-top: 4px; padding-inline-start: 1.25rem; }
.publish-changes-heading { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: 4px 12px; padding-bottom: 6px; }
.publish-change-group { border-top: 1px solid var(--line); }
.publish-change-group summary { padding-block: 8px; font-weight: 750; cursor: pointer; }
.publish-change-group summary span { margin-inline-start: 6px; font-weight: 500; }
.publish-change-group ul { list-style: none; padding: 0 0 7px; }
.publish-change { display: grid; grid-template-columns: minmax(0, 6.4rem) minmax(0, 1fr); gap: 4px 10px; padding-block: 5px; overflow-wrap: anywhere; }
.publish-change-tag { justify-self: start; align-self: start; padding: 2px 7px; border-radius: 4px; background: var(--publish-soft); font-size: .75rem; font-weight: 750; }
.publish-change-tag[data-kind="added"] { background: var(--publish-positive); }
.publish-change-tag[data-kind="removed"] { background: var(--publish-warning); color: var(--publish-negative); }
.publish-change .publish-meta { padding-inline-start: 4px; }
.publish-change .publish-meeting { margin-top: 2px; color: var(--publish-muted); }
.publish-change .publish-comparison { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 6px 12px; margin-top: 6px; }
.publish-comparison > div { background: var(--publish-soft); border-radius: 6px; padding: 6px 9px; }
.publish-comparison dt { font-size: .8125rem; font-weight: 750; }
.publish-comparison dd { color: var(--publish-muted); }
.publish-field-changed { color: var(--ink); font-weight: 750; }
.publish-private { padding-top: 9px; border-top: 1px solid var(--line); }
.publish-private span { margin-inline-start: 6px; color: var(--publish-muted); }
.publish-actions { display: flex; justify-content: flex-end; flex-wrap: wrap; align-items: center; gap: 8px; border-top: 1px solid var(--line); }
.publish-actions button:disabled { background: var(--app-disabled); color: var(--app-disabled-text); cursor: default; }
.publish-clear { margin-inline-end: auto; }
.publish-clear:enabled { color: var(--publish-negative); }
.publish-primary:enabled { background: var(--app-action); color: var(--app-on-action); }
.publish-danger:enabled { background: var(--app-danger-action); color: var(--app-on-danger-action); }
.publish-retry { justify-self: start; }

@media (max-width: 480px) {
  .publish-change { grid-template-columns: 1fr; padding-block: 7px; }
}
</style>
