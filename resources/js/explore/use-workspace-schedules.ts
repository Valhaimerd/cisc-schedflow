import { onUnmounted, shallowReactive, shallowRef } from "vue";
import { termOrder, type PreviewTerm } from "./academic-terms";
import {
  sameEditorVersion, scheduleRequest, WorkspaceError, type EditorTerm, type EditorVersion, type PublishedSchedule,
  type ScheduleVersions, type WorkspaceRead,
} from "./schedule-workspace-api";

function scheduleReads<T>(path: (id: string) => string, onError: (error: unknown, id: string) => boolean,
  accepts: (data: T, id: string, current?: T) => boolean) {
  const states = shallowReactive(new Map<string, WorkspaceRead<T>>());
  const requests = new Map<string, { controller: AbortController; result: Promise<T | undefined> }>();
  const stale = new Set<string>();
  const state = (id?: string): WorkspaceRead<T> => (id ? states.get(id) : undefined) ?? { state: "idle" };

  function cancel(id: string) {
    requests.get(id)?.controller.abort();
    requests.delete(id);
  }

  function invalidate(id: string) {
    cancel(id);
    const data = state(id).data;
    states.set(id, data ? { state: "ready", data } : { state: "idle" });
    stale.add(id);
  }

  function accept(id: string, data: T) {
    cancel(id);
    stale.delete(id);
    states.set(id, { state: "ready", data });
  }

  function fail(id: string, message: string) {
    states.set(id, { state: "error", data: state(id).data, message });
  }

  function ensure(id: string, force = false): Promise<T | undefined> {
    const pending = requests.get(id);
    if (pending) return pending.result;
    const current = state(id);
    if (!force && !stale.has(id) && current.state !== "idle") return Promise.resolve(current.data);

    const controller = new AbortController();
    states.set(id, current.data ? { state: "refreshing", data: current.data } : { state: "loading" });
    const result = scheduleRequest<T>(path(id), { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        if (!accepts(data, id, current.data)) {
          stale.delete(id);
          if (current.data) states.set(id, { state: "ready", data: current.data });
          else fail(id, "Couldn’t load the schedule.");
          return current.data;
        }
        accept(id, data);
        return data;
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted && !onError(error, id)) {
          stale.delete(id);
          fail(id, current.data ? "Couldn’t refresh. Showing the last loaded schedule." : "Couldn’t load the schedule.");
        }
        return undefined;
      })
      .finally(() => {
        if (requests.get(id)?.controller === controller) requests.delete(id);
      });
    requests.set(id, { controller, result });
    return result;
  }

  function drop(id: string) {
    cancel(id);
    states.delete(id);
    stale.delete(id);
  }

  return { states, state, accept, ensure, invalidate, fail, drop, clear: () => states.forEach((_, id) => drop(id)) };
}

export function useWorkspaceSchedules(onExpired: () => void, onPublicUnavailable: () => void) {
  const published = scheduleReads<PublishedSchedule>((id) => `terms/${id}/weekly?mode=all`, (error, id) => {
    if (!(error instanceof WorkspaceError && error.status === 404)) return false;
    published.drop(id);
    onPublicUnavailable();
    return true;
  }, (data, id) => data.termId === id);
  const editor = scheduleReads<EditorTerm>((id) => `terms/${id}/editor`, (error) => {
    if (!(error instanceof WorkspaceError && error.status === 401)) return false;
    onExpired();
    return true;
  }, (data, id, current) => data.term.id === id && !olderEditor(data, current));
  const releases = shallowReactive(new Map<string, string | null>());
  const editorVersions = shallowReactive(new Map<string, EditorVersion>());
  const sessionGeneration = shallowRef(0);
  const checkedAt = new Map<string, number>();
  let versionRequest: { id: string; controller: AbortController; result: Promise<ScheduleVersions | undefined> } | undefined;

  function cancelVersionCheck() {
    versionRequest?.controller.abort();
    versionRequest = undefined;
  }

  function resetPrivate() {
    cancelVersionCheck();
    checkedAt.clear();
    sessionGeneration.value++;
    editor.clear();
    published.clear();
    releases.clear();
    editorVersions.clear();
  }

  function rememberEditorVersion(id: string, version: EditorVersion) {
    const known = editorVersions.get(id);
    if (known && (sameEditorVersion(version, known) || olderEditor(version, known))) return;
    editorVersions.set(id, { revision: version.revision, proposal: version.proposal });
  }

  function acceptEditor(draft: EditorTerm) {
    const current = editor.state(draft.term.id).data;
    if (olderEditor(draft, current)) return;
    cancelVersionCheck();
    editor.accept(draft.term.id, draft);
    rememberEditorVersion(draft.term.id, draft);
  }

  function invalidatePublished(id: string, releaseId: string | null) {
    releases.set(id, releaseId);
    if (published.state(id).data?.releaseId !== releaseId) published.invalidate(id);
  }

  async function ensurePublished(id: string, force = false) {
    const snapshot = await published.ensure(id, force);
    if (snapshot && published.state(id).data === snapshot) {
      releases.set(id, snapshot.releaseId);
      if (!checkedAt.has(id)) checkedAt.set(id, Date.now());
    }
    return snapshot;
  }

  async function ensureEditor(id: string, force = false) {
    const snapshot = await editor.ensure(id, force);
    if (snapshot && editor.state(id).data === snapshot) {
      if (!checkedAt.has(id)) checkedAt.set(id, Date.now());
      rememberEditorVersion(id, snapshot);
    }
    return snapshot;
  }

  function invalidateLaterEditors(term: PreviewTerm) {
    // A pending read can also contain the old catalog.
    editor.states.forEach((record, id) => {
      if (!record.data || termOrder(record.data.term) > termOrder(term)) editor.invalidate(id);
    });
  }

  function revalidate(id: string, { force = false } = {}) {
    if (versionRequest?.id === id) return versionRequest.result;
    if (!force && Date.now() - (checkedAt.get(id) ?? 0) < 60_000) return;
    cancelVersionCheck();
    const controller = new AbortController();
    checkedAt.set(id, Date.now());
    const result = scheduleRequest<ScheduleVersions>(`terms/${id}/versions`, { signal: controller.signal })
      .then((versions) => {
        if (controller.signal.aborted || versions.termId !== id) return;
        checkedAt.set(id, Date.now());
        if (versions.editor) rememberEditorVersion(id, versions.editor);
        if (versions.publicAvailable) invalidatePublished(id, versions.releaseId);
        else published.drop(id);
        return versions;
      })
      .finally(() => {
        if (versionRequest?.controller === controller) versionRequest = undefined;
      });
    versionRequest = { id, controller, result };
    return result;
  }

  onUnmounted(() => {
    cancelVersionCheck();
    published.clear();
    editor.clear();
  });

  return {
    published, editor, ensurePublished, ensureEditor, acceptEditor, invalidatePublished, invalidateLaterEditors,
    resetPrivate, revalidate, cancelVersionCheck, sessionGeneration, releases, editorVersions,
  };
}

function olderEditor(incoming: EditorVersion, current?: EditorVersion) {
  if (!current) return false;
  return incoming.revision < current.revision || (!!current.proposal && incoming.proposal?.id === current.proposal.id
    && incoming.proposal.version < current.proposal.version);
}
