import type { PreviewTerm } from "./academic-terms";
import type { ClassCatalog, ClassSetup } from "./class-builder";
import type { ClassSuspension } from "./class-schedule/external-schedule";
import type { PreviewCard, ScheduledEntry } from "./preview-schedule";

export type LiveTerm = PreviewTerm & {
  id: string;
  startsOn: string;
  endsOn: string;
  confirmed: boolean;
  closed: boolean;
  canFinalize: boolean;
};

export type LiveTerms = { current: PreviewTerm; terms: LiveTerm[]; registrar: boolean };

export type EditorTerm = {
  term: LiveTerm; revision: number; setup: ClassSetup; catalog: ClassCatalog;
  cards: PreviewCard[]; entries: ScheduledEntry[]; suspensions: ClassSuspension[];
  nonTeachingDates: string[];
  locked: boolean; externalLocked: boolean;
};

export class WorkspaceError extends Error {
  constructor(message: string, readonly status: number) {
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
    throw new WorkspaceError(error.message || "The schedule is unavailable. Try again.", response.status);
  }
  return response.json() as Promise<T>;
}
