import { rooms } from "../../../lib/rooms";
import { isDateInTerm, termOrder, type PreviewTerm, type TermDateBounds } from "./academic-terms";
import { entryVenue, matchesSection } from "./class-schedule/external-schedule";
import { dayOfWeek, mondayOf, type PreviewEntry, type TimetableMode } from "./preview-schedule";
import { WorkspaceError } from "./schedule-workspace-api";

export type ResourceScope = "venue" | "section" | "faculty";
export type TransferMode = TimetableMode | "all";
export type TransferSource = "published" | "draft" | "pending";
export type TransferSelection = { scope: ResourceScope; key: string; week: string };
export type IntakeTransfer = {
  chatId: string; jobId: string; attachmentId: string; requestId?: string; name: string;
  kind: "csv" | "txt" | "pdf"; dataset?: Dataset; columns?: string[];
};
export type TransferOption = { key: string; label: string };
export type TransferPreview = {
  source: TransferSource;
  version: string | null;
  proposalVersion?: number;
  publishedAt: string | null;
  term: PreviewTerm & TermDateBounds;
  options: Record<ResourceScope, TransferOption[]>;
  groups: { key: string; label: string; entries: PreviewEntry[] }[];
  mode: TransferMode;
  week: string | null;
  entryCount: number;
};

export const datasets = {
  programs: "Programs", sections: "Sections", subjects: "Custom subjects",
  class_cards: "Class cards", class_placements: "Class placements",
  assessment_cards: "Assessment cards", assessment_placements: "Assessment placements",
} as const;
export type Dataset = keyof typeof datasets;

const campusStamp = new Intl.DateTimeFormat("en-PH", { month: "short", day: "numeric", year: "numeric", timeZone: "Asia/Manila" });
export function transferVersionLabel(report: TransferPreview, fixture: boolean) {
  if (fixture) return "Preview timetable";
  if (report.source === "draft") return `Draft · revision ${report.version}`;
  if (report.source === "pending") return `Pending Tuki review · version ${report.proposalVersion}`;
  return report.publishedAt ? `Published ${campusStamp.format(new Date(report.publishedAt))}` : "Published";
}

export function transferUrl(term: string, endpoint: string, query?: URLSearchParams) {
  return `/schedules/terms/${encodeURIComponent(term)}/transfer/${endpoint}${query?.size ? `?${query}` : ""}`;
}

export async function transferRequest(url: string, init?: RequestInit) {
  const headers = new Headers(init?.headers);
  headers.set("Accept", "application/json");
  const response = await fetch(url, { ...init, headers, credentials: "same-origin", cache: "no-store" });
  if (!response.ok) {
    const error = await response.json().catch(() => ({}));
    const firstError = Object.values(error.errors || {}).flat()[0];
    throw new WorkspaceError(typeof firstError === "string" ? firstError : error.message || "The request failed. Try again.", response.status);
  }
  return response;
}

export async function downloadTransfer(url: string, fallbackName: string, signal?: AbortSignal) {
  const response = await transferRequest(url, { signal });
  const blob = await response.blob();
  if (signal?.aborted) return;
  const filename = response.headers.get("Content-Disposition")?.match(/filename="?([^";]+)"?/i)?.[1] || fallbackName;
  saveTransferBlob(blob, filename.replace(/[/\\]/g, "-"));
}

export function saveTransferBlob(blob: Blob, filename: string) {
  const address = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = address;
  link.download = filename;
  document.body.append(link);
  link.click();
  link.remove();
  window.setTimeout(() => URL.revokeObjectURL(address), 30_000);
}

export function fixturePreview(entries: PreviewEntry[], term: PreviewTerm & TermDateBounds, mode: TransferMode,
  scope: ResourceScope | "all", keys: string[], week: string): TransferPreview {
  const available = entries.filter((entry) => (mode === "all" || entry.mode === mode)
    && (entry.mode !== "exam" || isDateInTerm(entry.date ?? "", termOrder(term), term)));
  const venues = new Map(rooms.map((room) => [room.id, room.name]));
  for (const entry of available) venues.set(entry.roomId, entryVenue(entry));
  const sections = [...new Set(available.flatMap((entry) => [entry.section, entry.lab?.baseSection ?? ""]).filter(Boolean))].sort();
  const options = {
    venue: [...venues].map(([key, label]) => ({ key, label })), section: sections.map((key) => ({ key, label: key })), faculty: [],
  };
  const groups = scope === "all" ? [] : options[scope].filter(({ key }) => keys.includes(key)).map(({ key, label }) => ({
    key, label, entries: available.filter((entry) => (scope === "venue" ? entry.roomId === key : matchesSection(entry, key))
      && (!week || entry.mode !== "exam" || (!!entry.date && mondayOf(entry.date) === week)))
      .map((entry) => ({ ...entry, day: entry.mode === "exam" && entry.date ? dayOfWeek(entry.date) : entry.day,
        instructor: "", proctor: undefined })),
  }));
  return { source: "published", version: "fixture", publishedAt: null, term, options, groups, mode, week,
    entryCount: groups.reduce((count, group) => count + group.entries.length, 0) };
}
