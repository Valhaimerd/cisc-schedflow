import { isDateInTerm } from "./academic-terms";
import { dayOfWeek, scheduleEnd, scheduleStarts, weekDays, type PreviewCard, type ScheduledEntry, type ScheduleSlot } from "./preview-schedule";

export function roomEntryForCard(card: PreviewCard, part: number, slot: ScheduleSlot, roomId: string): ScheduledEntry | undefined {
  const minutes = card.parts[part];
  if (!minutes) return;
  const { id, mode, subject, label, instructor, section, lab, assessmentType, proctor, students, subjectId, sectionId, componentId, externalSubject } = card;
  return { ...slot, id: `placement-${id}-${part}`, cardId: id, part, roomId, mode, subject, label, instructor, section, lab,
    assessmentType, proctor, students, subjectId, sectionId, componentId, externalSubject, end: slot.start + minutes / 60 };
}

export function placementShapeIssue(entry: ScheduledEntry, card: PreviewCard | undefined, term: number, bounds?: { startsOn: string; endsOn: string; confirmed: boolean }) {
  if (!card) return `Unknown card ${entry.cardId}.`;
  if (entry.mode !== card.mode) return "The booking and card use different schedule types.";
  if (!weekDays[entry.day] || !scheduleStarts.includes(entry.start)) return "Choose a valid timetable slot.";
  const minutes = card.parts[entry.part];
  if (!minutes || entry.end !== entry.start + minutes / 60) return "The booking duration must match the available card part.";
  if (entry.end > scheduleEnd) return "This card would run past 7:00 PM. Choose an earlier start.";
  if (!entry.roomId.trim()) return "Choose a venue for this booking.";
  if (entry.mode !== "exam") return "";

  const date = entry.date ?? "";
  const timestamp = Date.parse(date);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !Number.isFinite(timestamp)
    || new Date(timestamp).toISOString().slice(0, 10) !== date || dayOfWeek(date) !== entry.day) {
    return "Choose a valid assessment date.";
  }
  if (bounds && !bounds.confirmed) return "Choose a term with a confirmed assessment calendar.";
  return isDateInTerm(date, term, bounds) ? "" : "Choose an assessment date in the selected term.";
}
