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

export type ScheduleVersions = {
  termId: string;
  registrar: boolean;
  faculty?: FacultySession | null;
  publicAvailable: boolean;
  releaseId: string | null;
  editor?: { revision: number; term: LiveTerm };
};

export type WorkspaceRead<T> =
  | { state: "idle" | "loading"; data?: undefined }
  | { state: "ready" | "refreshing"; data: T }
  | { state: "error"; data?: T; message: string };

export type EditorTerm = {
  term: LiveTerm; revision: number; setup: ClassSetup; catalog: ClassCatalog;
  cards: PreviewCard[]; entries: ScheduledEntry[]; suspensions: ClassSuspension[];
  nonTeachingDates: string[];
  locked: boolean; externalLocked: boolean;
};

export type ScheduleReleaseReview = {
  revision: number;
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

export async function scheduleRequest<T>(path: string, options?: { method?: string; body?: unknown; csrf?: string; signal?: AbortSignal }): Promise<T> {
  const response = await fetch(`/schedules/${path}`, {
    credentials: "same-origin",
    method: options?.method ?? "GET",
    signal: options?.signal,
    headers: {
      Accept: "application/json",
      ...(options?.body === undefined ? {} : { "Content-Type": "application/json" }),
      ...(options?.csrf ? { "X-CSRF-TOKEN": options.csrf } : {}),
    },
    body: options?.body === undefined ? undefined : JSON.stringify(options.body),
  });
  if (!response.ok) {
    const error = await response.json().catch(() => ({}));
    throw new WorkspaceError(error.message || "The schedule is unavailable. Try again.", response.status, error.errors);
  }
  return response.json() as Promise<T>;
}
