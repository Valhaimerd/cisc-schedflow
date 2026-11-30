import { rooms } from "../../../../lib/rooms";
import { isDateInTerm } from "../academic-terms";
import { assessmentDate, assessmentDateLabel, dayOfWeek, scheduleEnd, timeRange, weekDays, type PreviewCard, type PreviewEntry, type ScheduledEntry, type ScheduleSlot } from "../preview-schedule";
import { venueName } from "./fixtures";

export type ScheduleBlockState = "Confirmed external" | "Confirmed conflict";
type Resource = "room" | "instructor" | "section" | "proctor";
type Conflict = { entry: PreviewEntry; resource: Resource; label: string; date?: string };
export type ClassSuspension = { date: string; placementIds: readonly string[] };
export type ScheduleConflictContext = { term: number; suspensions: readonly ClassSuspension[];
  calendar?: { startsOn: string; endsOn: string; confirmed: boolean }; nonTeachingDates?: readonly string[] };
const resourceNames: Record<Resource, string> = { room: "venue", instructor: "instructor", section: "section", proctor: "proctor" };
const resourceList = new Intl.ListFormat("en", { type: "conjunction" });

export function externalEntryForCard(card: PreviewCard, part: number, { day, start, date }: ScheduleSlot, venue: { id: string; name: string }): ScheduledEntry | undefined {
  const minutes = card.parts[part];
  if (!minutes) return;
  const { id, mode, subject, subjectId, sectionId, componentId, externalSubject, label, instructor, section, students, lab } = card;
  return {
    id: `${id}-${part}`, cardId: id, part, mode, source: "partner", externalStatus: "confirmed",
    subject, subjectId, sectionId, componentId, externalSubject, label, instructor, section, students, lab, roomId: venue.id, roomLabel: venue.name || "Venue to confirm",
    day, start, end: start + minutes / 60,
    ...(mode === "exam" ? { date, assessmentType: card.assessmentType, proctor: card.proctor } : {}),
  };
}

export function externalPlacementIssue(entry: ScheduledEntry, timetable: readonly ScheduledEntry[], context?: ScheduleConflictContext) {
  if (entry.end > scheduleEnd) return "This card would run past 7:00 PM. Choose an earlier start.";
  const conflicts = scheduleConflicts(entry, timetable, context);
  const duplicate = conflicts.find(({ entry: other }) => other.source === "partner" && entry.start === other.start && entry.end === other.end
    && entry.roomId === other.roomId && resourceKey(entry.instructor) === resourceKey(other.instructor)
    && resourceKey(entry.section) === resourceKey(other.section) && sameResource(entry.subject, other.subject));
  if (duplicate) return `This external booking is already on the timetable. ${bookingDetails(duplicate.entry)}.`;
  return describePlacementConflicts(conflicts);
}

export function updateExternalPlacements(cards: readonly PreviewCard[], previousIds: ReadonlySet<string>, entries: ScheduledEntry[], context?: ScheduleConflictContext) {
  const group = entries.filter(({ cardId }) => previousIds.has(cardId));
  if (!group.length) return { entries, issue: "" };
  const updates = new Map<string, ScheduledEntry>();
  for (const entry of group) {
    const card = cards.find(({ id }) => id === entry.cardId);
    if (!card) return { entries, issue: "Unplace the affected booking before removing its card or piece." };
    const fixedVenue = card.externalVenue?.id ?? card.roomId;
    if (fixedVenue ? fixedVenue !== entry.roomId : !rooms.some(({ id }) => id === entry.roomId)) {
      return { entries, issue: "Unplace the affected bookings before changing the venue." };
    }
    const updated = externalEntryForCard(card, entry.part, entry, { id: entry.roomId, name: entryVenue(entry) });
    if (!updated) return { entries, issue: "Unplace the affected booking before removing its card or piece." };
    updates.set(entry.id, { ...updated, id: entry.id });
  }

  const proposed = entries.map((entry) => updates.get(entry.id) ?? entry);
  for (const entry of group) {
    const updated = updates.get(entry.id)!;
    const allocationChanged = entry.end !== updated.end || entry.roomId !== updated.roomId
      || resourceKey(entry.instructor) !== resourceKey(updated.instructor) || resourceKey(entry.section) !== resourceKey(updated.section);
    const issue = allocationChanged ? externalPlacementIssue(updated, proposed, context) : "";
    if (issue) return { entries, issue: `${updated.subject} · ${updated.section}. ${issue}` };
  }
  return { entries: proposed, issue: "" };
}

export function resourceKey(value: string) {
  return value.trim().replace(/\s+/g, " ").toLowerCase();
}

export function entryVenue(entry: PreviewEntry) {
  return entry.roomLabel ?? venueName(entry.roomId);
}

export function sameResource(first: string, second: string) {
  return !!resourceKey(first) && resourceKey(first) === resourceKey(second);
}

export function matchesSection(entry: Pick<PreviewEntry, "section" | "lab">, section: string) {
  return sameResource(entry.section, section) || sameResource(entry.lab?.baseSection ?? "", section);
}

function sectionsOverlap(entry: PreviewEntry, other: PreviewEntry) {
  if (entry.lab && other.lab) return sameResource(entry.section, other.section);
  if (entry.sectionId && other.sectionId) return entry.sectionId === other.sectionId;
  return matchesSection(entry, other.section) || matchesSection(other, entry.section);
}

export function scheduleConflicts(entry: PreviewEntry, timetable: readonly PreviewEntry[], context?: ScheduleConflictContext): Conflict[] {
  const conflicts: Conflict[] = [];
  for (const other of timetable) {
    if (entry.id === other.id || entry.day !== other.day || entry.start >= other.end || other.start >= entry.end) continue;
    let date: string | undefined;
    if (entry.mode !== other.mode) {
      if (!context) continue;
      const assessment = entry.mode === "exam" ? entry : other;
      const meeting = entry.mode === "schedule" ? entry : other;
      date = assessment.date;
      if (!date || !isDateInTerm(date, context.term, context.calendar) || dayOfWeek(date) !== meeting.day || context.nonTeachingDates?.includes(date)
        || context.suspensions.some((item) => item.date === date && item.placementIds.includes(meeting.id))) continue;
    } else if (entry.mode === "exam" && assessmentDate(entry) !== assessmentDate(other)) continue;
    if (sameResource(entry.roomId, other.roomId)) conflicts.push({ entry: other, resource: "room", label: entryVenue(entry), date });
    if (sameResource(entry.instructor, other.instructor)) conflicts.push({ entry: other, resource: "instructor", label: entry.instructor, date });
    if (sectionsOverlap(entry, other)) conflicts.push({ entry: other, resource: "section", label: entry.section, date });
    if (entry.mode === "exam" || other.mode === "exam") {
      const proctor = entry.proctor ?? "";
      if (sameResource(proctor, other.proctor ?? "") || sameResource(proctor, other.instructor)) {
        conflicts.push({ entry: other, resource: "proctor", label: proctor, date });
      } else if (sameResource(entry.instructor, other.proctor ?? "")) {
        conflicts.push({ entry: other, resource: "proctor", label: entry.instructor, date });
      }
    }
  }
  return conflicts;
}

export function bookingDetails(entry: PreviewEntry) {
  const day = entry.mode === "exam" ? assessmentDateLabel(entry) : weekDays[entry.day];
  return [entry.section, entry.subject, entry.instructor, entry.proctor && `Proctor ${entry.proctor}`, entryVenue(entry), `${day} ${timeRange(entry)}`]
    .filter(Boolean).join(" · ");
}

export function describeConflict({ entry, label }: Conflict) {
  return `${label} · ${bookingDetails(entry)}`;
}

export function describePlacementConflicts(conflicts: readonly Conflict[]) {
  if (!conflicts.length) return "";
  const byBooking = new Map<PreviewEntry, { reasons: string[]; date?: string }>();
  for (const { entry, resource, label, date } of conflicts) {
    const { reasons } = byBooking.get(entry) ?? { reasons: [] };
    reasons.push(`${resourceNames[resource]} ${label}`);
    byBooking.set(entry, { reasons, date });
  }
  const messages = Array.from(byBooking, ([entry, { reasons, date }]) => {
    const names = resourceList.format(reasons);
    const resources = names[0].toUpperCase() + names.slice(1);
    const details = date && entry.mode === "schedule" ? bookingDetails({ ...entry, mode: "exam", date }) : bookingDetails(entry);
    return `${resources} ${reasons.length === 1 ? "is" : "are"} already booked. ${details}.`;
  });
  return `Placement blocked. ${messages.join("\n")} Choose an available time or resolve the conflicting booking.`;
}

export function blockStates(entries: readonly PreviewEntry[]) {
  const states = new Map<string, ScheduleBlockState>();
  const external = entries.filter((entry) => entry.externalStatus);
  for (const entry of external) states.set(entry.id, "Confirmed external");
  if (!external.length) return states;

  for (const entry of entries) {
    if (entry.source === "partner") continue;
    if (scheduleConflicts(entry, external).length) states.set(entry.id, "Confirmed conflict");
  }
  return states;
}
