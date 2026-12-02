import type { PreviewTerm } from "./academic-terms";
import type { ClassCatalog, ClassSetup } from "./class-builder";
import type { ClassSuspension } from "./class-schedule/external-schedule";
import type { PreviewCard, PreviewEntry, ScheduledEntry } from "./preview-schedule";

export type LiveTerm = PreviewTerm & {
  id: string;
  startsOn: string;
  endsOn: string;
  confirmed: boolean;
  closed: boolean;
  canFinalize: boolean;
};

export type FacultySession = { id: string };
export type StaffSession = { registrar: boolean; faculty?: FacultySession | null; csrfToken: string };
export type LiveTerms = { current: PreviewTerm; terms: LiveTerm[]; registrar: boolean; faculty?: FacultySession | null; planningTerms?: LiveTerm[]; facultyEnabled?: boolean };

export type PublishedSchedule = { termId: string; releaseId: string | null; entries: PreviewEntry[] };

export type EditorVersion = { revision: number; proposal?: { id: string; version: number } };

export function sameEditorVersion(left: EditorVersion, right: EditorVersion) {
  return left.revision === right.revision
    && left.proposal?.id === right.proposal?.id && left.proposal?.version === right.proposal?.version;
}

export function editorCommandVersion({ revision, proposal }: EditorVersion) {
  return { expectedRevision: revision, ...(proposal ? { proposal } : {}) };
}

export type ScheduleVersions = {
  termId: string;
  registrar: boolean;
  faculty?: FacultySession | null;
  publicAvailable: boolean;
  releaseId: string | null;
  editor?: EditorVersion & { term: LiveTerm };
};

export type WorkspaceRead<T> =
  | { state: "idle" | "loading"; data?: undefined }
  | { state: "ready" | "refreshing"; data: T }
  | { state: "error"; data?: T; message: string };

export type EditorTerm = EditorVersion & {
  term: LiveTerm; setup: ClassSetup; catalog: ClassCatalog;
  cards: PreviewCard[]; entries: ScheduledEntry[]; suspensions: ClassSuspension[];
  nonTeachingDates: string[];
  locked: boolean; externalLocked: boolean;
};

export type ScheduleReleaseReview = {
  revision: number;
  source?: "draft" | "pending";
  proposal?: EditorVersion["proposal"] | null;
  published: { id: string; revision: number } | null;
  changes: { before: PreviewEntry | null; after: PreviewEntry | null }[];
  unplacedCards: number;
  blockers: string[];
  canClearEdits: boolean;
  hasScheduleEdits: boolean;
};

export class WorkspaceError extends Error {
  constructor(message: string, readonly status: number, readonly fields: Record<string, string[]> = {}) {
    super(message);
  }
}

type RequestOptions = { method?: string; body?: unknown; csrf?: string; signal?: AbortSignal; accept?: string };
export async function scheduleResponse(path: string, options?: RequestOptions): Promise<Response> {
  const response = await fetch(`/schedules/${path}`, {
    credentials: "same-origin",
    method: options?.method ?? "GET",
    signal: options?.signal,
    headers: {
      Accept: options?.accept ?? "application/json",
      ...(options?.body === undefined ? {} : { "Content-Type": "application/json" }),
      ...(options?.csrf ? { "X-CSRF-TOKEN": options.csrf } : {}),
    },
    body: options?.body === undefined ? undefined : JSON.stringify(options.body),
  });
  if (!response.ok) {
    const error = await response.json().catch(() => ({}));
    throw new WorkspaceError(error.message || "The schedule is unavailable. Try again.", response.status, error.errors);
  }
  return response;
}

export async function scheduleRequest<T>(path: string, options?: RequestOptions): Promise<T> {
  const response = await scheduleResponse(path, options);
  return response.json() as Promise<T>;
}
