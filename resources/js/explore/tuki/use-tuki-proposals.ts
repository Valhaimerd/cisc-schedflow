import { computed, onUnmounted, shallowRef } from "vue";
import type { PreviewCard, ScheduledEntry } from "../preview-schedule";
import { scheduleRequest, WorkspaceError } from "../schedule-workspace-api";

export type TukiDecision = "approve" | "decline";
type ProposalIdentity = { id: string; chatId: string; termId: string; version: number; status: "pending" | "approved" | "declined" };
type ProposalChange = { before: ScheduledEntry | null; tuki: ScheduledEntry | null; current: ScheduledEntry | null };
type SubjectSnapshot = { code: string; name: string; units: number; labMinutes?: number | null };
type PlanSummary = {
  optionId: string; section: string | null; requested: number; scheduled: number; alreadyPlaced: number; newlyPlaced: number;
  outstanding: { cardId: string; part: number; label: string; section: string; reason: string }[];
  movedBookingIds: string[];
};
export type TransferEvidence = {
  kind: "pdf" | "txt" | "csv"; name: string; chatId: string; attachmentId: string; available?: boolean;
  line?: number; row?: number; page?: number; region?: { x: number; y: number; width: number; height: number };
  interval?: { start: string; end: string | null }; cells?: Record<string, string>;
};
export type ProposalReview = ProposalIdentity & {
  baseRevision: number; stale: boolean; closed: boolean; createdAt: string; canRefresh?: boolean;
  plan?: PlanSummary;
  subjectChanges?: { id: string; before: SubjectSnapshot | null; tuki: SubjectSnapshot | null; current: SubjectSnapshot | null;
    terms: { id: string; year: number; semester: number }[] }[];
  receipt?: { decidedAt: string } | null;
  changes: ProposalChange[]; cardChanges?: { before: PreviewCard | null; tuki: PreviewCard | null; current: PreviewCard | null }[];
  setupChanges?: { id: string; label: string; before: string | null; tuki: string | null; current: string | null }[];
  transfers?: { id: string; actor: "registrar" | "tuki"; recordedAt: string; source?: { issuer: string; venue: string; version: string } | null;
    changes: { id: string; dataset: string; row: string | number; action: string; evidence?: TransferEvidence }[] }[];
  adjustments: { actor: string; recordedAt: string; changes?: { before: ScheduledEntry | null; after: ScheduledEntry | null }[] }[];
};
type ProposalList = { pending: ProposalIdentity | ProposalReview | null; history: ProposalReview[] };

function completeReview(row: ProposalIdentity | null): row is ProposalReview {
  return !!row && "changes" in row;
}

export function useTukiProposals(props: { termId: string; csrf: string; prepareWrite?: () => Promise<number | null> },
  changed: () => void, expired: () => void) {
  const list = shallowRef<ProposalList>({ pending: null, history: [] });
  const pending = computed(() => list.value.pending);
  const history = computed(() => list.value.history);
  const shown = shallowRef<ProposalReview | null>(null);
  const busy = shallowRef(false);
  const issue = shallowRef("");
  let request: AbortController | undefined;
  let latestRead: Promise<boolean> | undefined;
  let loaded = false;
  let reportReadError = false;
  let retry: { key: string; id: string } | undefined;
  let mounted = true;
  const path = "terms/" + encodeURIComponent(props.termId) + "/tuki/proposals";

  function fail(error: unknown) {
    if (error instanceof WorkspaceError && [401, 419].includes(error.status)) expired();
    issue.value = error instanceof Error ? error.message : "Couldn’t load the proposal.";
  }

  function reload(report = false) {
    loaded = false;
    reportReadError = report || (!!request && reportReadError);
    request?.abort();
    const active = new AbortController();
    request = active;
    return latestRead = readList(active);
  }

  function ensure() {
    if (request) return latestRead;
    if (!loaded) return reload();
  }

  function refreshIfStarted() {
    if (latestRead) void reload();
  }

  async function readList(active: AbortController): Promise<boolean> {
    try {
      const result = await scheduleRequest<ProposalList>(path, { signal: active.signal });
      if (!mounted) return false;
      // A Review action can use the newer refresh if its request was superseded.
      if (active.signal.aborted) return latestRead ?? false;
      const before = completeReview(pending.value) ? pending.value : null;
      list.value = result;
      loaded = true;
      const after = completeReview(pending.value) ? pending.value : null;
      if (before?.id !== after?.id || before?.version !== after?.version) changed();
      return true;
    } catch (error) {
      if (!mounted) return false;
      if (active.signal.aborted) return latestRead ?? false;
      if (reportReadError) fail(error);
      return false;
    } finally {
      if (request === active) request = undefined;
    }
  }

  async function inspect(target?: ProposalReview) {
    issue.value = "";
    if (!target) {
      if (!(await reload(true))) return;
      target = completeReview(pending.value) ? pending.value : undefined;
    }
    if (!target && !history.value.length) return;
    shown.value = target ?? history.value[0];
  }

  async function act(decision: TukiDecision | "refresh") {
    const reviewed = shown.value;
    if (!reviewed || reviewed.status !== "pending" || busy.value) return;
    busy.value = true;
    issue.value = "";
    try {
      // Closing a dirty builder can create a newer version. The server checks the version actually reviewed.
      if (props.prepareWrite && await props.prepareWrite() === null) {
        issue.value = "Save your open Schedule Builder edits before deciding.";
        return;
      }
      const key = [reviewed.id, reviewed.version, decision].join("/");
      if (retry?.key !== key) retry = { key, id: crypto.randomUUID() };
      const suffix = decision === "refresh" ? "refresh" : "decision";
      if (decision === "refresh") {
        const result = await scheduleRequest<{ pending: ProposalReview }>(path + "/" + reviewed.id + "/" + suffix, {
          method: "POST", csrf: props.csrf, body: { version: reviewed.version },
        });
        shown.value = result.pending;
      } else {
        await scheduleRequest(path + "/" + reviewed.id + "/" + suffix, {
          method: "POST", csrf: props.csrf, body: { version: reviewed.version, decision, requestId: retry.id },
        });
        shown.value = null;
      }
      retry = undefined;
      await reload(true);
    } catch (error) {
      if (!mounted) return;
      fail(error);
      if (error instanceof WorkspaceError && error.status === 409) {
        await reload();
        shown.value = completeReview(pending.value) ? pending.value
          : history.value.find(item => item.id === reviewed.id) ?? reviewed;
      }
    } finally {
      busy.value = false;
    }
  }

  function close() {
    if (busy.value) return;
    shown.value = null;
    issue.value = "";
  }

  onUnmounted(() => { mounted = false; request?.abort(); });
  return { pending, history, shown, busy, issue, close, ensure, refreshIfStarted, inspect, act };
}
