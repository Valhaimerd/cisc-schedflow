import { assessmentCardForPair, assessmentPairFor, assessmentPairIssue, type AssessmentCatalog } from "./assessment-catalog";
import { catalog as roster } from "./card-builder-catalog";
import { externalEntryForCard, scheduleConflicts } from "./class-schedule/external-schedule";
import { offMapVenues } from "./class-schedule/fixtures";
import { examProctorAllowed, isCiscExamVenue } from "./exam-card-rules";
import { dayOfWeek, type AssessmentType, type PreviewCard, type ScheduledEntry } from "./preview-schedule";
import { placementShapeIssue, roomEntryForCard } from "./schedule-placement";

type AssessmentBooking = {
  sectionId: string;
  subjectId: string;
  type: AssessmentType;
  minutes: number;
  date: string;
  start: number;
  roomId: string;
  proctor: string;
};

// Dates, durations, venues and proctors are fictional. Teaching assignments come from the placed class cards.
const bookings: readonly AssessmentBooking[] = [
  { sectionId: "bsit1a", subjectId: "curriculum:itcc43", type: "Exam", minutes: 90, date: "2026-11-30", start: 13, roomId: "g1", proctor: "Alex Reyes" },
  { sectionId: "bsit1b", subjectId: "curriculum:itcc41", type: "Exam", minutes: 90, date: "2026-12-01", start: 11, roomId: "g2", proctor: "Sam Flores" },
  { sectionId: "bsit1c", subjectId: "curriculum:itcc41", type: "Exam", minutes: 90, date: "2026-12-01", start: 16, roomId: "g3", proctor: "Sam Flores" },
  { sectionId: "bsit2a", subjectId: "curriculum:itcc47", type: "Exam", minutes: 90, date: "2026-12-02", start: 14, roomId: "g2", proctor: "Jamie Lim" },
  { sectionId: "bsaccy1a", subjectId: "service:gee22", type: "Exam", minutes: 90, date: "2026-12-03", start: 9, roomId: "g3", proctor: "Morgan Cruz" },
  { sectionId: "bsce2a", subjectId: "service:esc31", type: "Exam", minutes: 90, date: "2026-12-04", start: 8, roomId: "science-204", proctor: "Jamie Lim" },
  { sectionId: "bsit1a", subjectId: "curriculum:itcc43a", type: "Practical", minutes: 120, date: "2026-12-04", start: 14, roomId: "g4", proctor: "Alex Reyes" },
  { sectionId: "bsit1a", subjectId: "curriculum:pe31", type: "Practical", minutes: 60, date: "2026-12-05", start: 9, roomId: "tennis-yard", proctor: "Riley Dizon" },
];

export function buildPrototypeAssessments(catalog: AssessmentCatalog, classEntries: readonly ScheduledEntry[], term: number) {
  const cards: PreviewCard[] = [];
  const entries: ScheduledEntry[] = [];
  const context = { term, suspensions: [] };
  for (const { sectionId, subjectId, type, minutes, date, start, roomId, proctor } of bookings) {
    const pair = assessmentPairFor(catalog, sectionId, subjectId);
    if (!pair) throw new Error(`Missing prototype assessment pairing ${sectionId} / ${subjectId}.`);
    const venue = offMapVenues.find(({ id }) => id === roomId);
    const id = `assessment-${sectionId}-${subjectId.split(":").at(-1)}-${type.toLowerCase()}`;
    const card = assessmentCardForPair(pair, { id, type, minutes, proctor, venue, catalogProctor: roster.faculty.some(({ name }) => name === proctor) });
    const slot = { date, day: dayOfWeek(date), start };
    const entry = venue ? externalEntryForCard(card, 0, slot, venue) : roomEntryForCard(card, 0, slot, roomId);
    if (!entry || (!venue && !isCiscExamVenue(roomId)) || !examProctorAllowed(roomId, proctor)
      || assessmentPairIssue(catalog, card) || placementShapeIssue(entry, card, term)
      || scheduleConflicts(entry, [...classEntries, ...entries], context).length) {
      throw new Error(`Invalid prototype assessment placement ${id}.`);
    }
    cards.push(card);
    entries.push(entry);
  }
  return { cards, entries };
}
