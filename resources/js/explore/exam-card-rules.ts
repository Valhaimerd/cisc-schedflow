import { rooms } from "../../../lib/rooms";
import { ciscFaculty } from "./class-schedule/external-resources";
import { resourceKey, sameResource } from "./class-schedule/external-schedule";
import type { PreviewCard, PreviewEntry } from "./preview-schedule";

export function isCiscExamVenue(value: string) {
  const key = resourceKey(value);
  return rooms.some(({ id, name }) => key === id || key === resourceKey(name));
}

export function assessmentExternalVenue(card: Pick<PreviewCard, "examVenue">) {
  const venue = card.examVenue;
  return venue?.id && !isCiscExamVenue(venue.id) && !isCiscExamVenue(venue.name) ? venue : undefined;
}

export function examProctorAllowed(roomId: string, proctor: string, faculty = ciscFaculty) {
  return !proctor || (!!roomId && !isCiscExamVenue(roomId)) || faculty.some((name) => sameResource(name, proctor));
}

export function examProctorNames(entries: readonly Pick<PreviewEntry, "instructor" | "proctor">[], faculty = ciscFaculty) {
  return examResourceNames([...faculty, ...entries.flatMap(({ instructor, proctor }) => [instructor, proctor ?? ""])]);
}

export function examResourceNames(names: readonly string[]) {
  return [...new Map(names.filter((name) => resourceKey(name)).map((name) => [resourceKey(name), name])).values()].sort();
}
