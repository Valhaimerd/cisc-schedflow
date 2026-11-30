import type { PreviewTerm } from "../academic-terms";
import { catalog } from "../card-builder-catalog";
import { classCatalogFor, classSubjectDefinitions, defaultClassSetup, resolveClassOffering, subjectCodeKey } from "../class-builder";
import type { PreviewCard, ScheduledEntry, ScheduleSlot } from "../preview-schedule";
import { roomEntryForCard } from "../schedule-placement";
import { classCardProblem, instructorNames, isMappedRoom } from "./external-resources";
import { externalEntryForCard } from "./external-schedule";
import { offMapVenues } from "./fixtures";

type Meeting = Pick<ScheduleSlot, "day" | "start"> & { roomId: string };
type Assignment = {
  subjectId: string;
  sectionId: string;
  instructor: string;
  meeting: Meeting;
  lab?: Meeting;
};

// Subject and section IDs come from the catalogs. The assignments and times are fictional.
const assignments: readonly Assignment[] = [
  { subjectId: "curriculum:itcc43", sectionId: "bsit1a", instructor: "Alex Reyes",
    meeting: { roomId: "g1", day: 0, start: 9 }, lab: { roomId: "g4", day: 4, start: 10.5 } },
  { subjectId: "curriculum:itcc41", sectionId: "bsit1b", instructor: "Sam Flores",
    meeting: { roomId: "g2", day: 1, start: 8 }, lab: { roomId: "g4", day: 2, start: 13 } },
  { subjectId: "curriculum:itcc41", sectionId: "bsit1c", instructor: "Sam Flores",
    meeting: { roomId: "g3", day: 1, start: 13 }, lab: { roomId: "s2", day: 3, start: 13 } },
  { subjectId: "curriculum:itcc47", sectionId: "bsit2a", instructor: "Jamie Lim",
    meeting: { roomId: "g2", day: 2, start: 10.5 }, lab: { roomId: "g4", day: 3, start: 10.5 } },
  { subjectId: "service:gee22", sectionId: "bsaccy1a", instructor: "Morgan Cruz",
    meeting: { roomId: "g3", day: 2, start: 9 }, lab: { roomId: "s1", day: 4, start: 13 } },
  { subjectId: "service:esc31", sectionId: "bsce2a", instructor: "Jamie Lim",
    meeting: { roomId: "science-204", day: 1, start: 13 } },
  { subjectId: "curriculum:pe31", sectionId: "bsit1a", instructor: "Riley Dizon",
    meeting: { roomId: "tennis-yard", day: 2, start: 15 } },
];

export function buildPrototypeClassSchedule(term: PreviewTerm) {
  const termCatalog = classCatalogFor(term, defaultClassSetup(true), classSubjectDefinitions, "schedule");
  const cards: PreviewCard[] = [];
  const entries: ScheduledEntry[] = [];

  function addMeeting(card: PreviewCard, { roomId, day, start }: Meeting) {
    const external = offMapVenues.find(({ id }) => id === roomId);
    const venue = external && { id: external.id, name: external.name };
    const placedCard = venue ? { ...card, externalVenue: venue } : card;
    const problem = classCardProblem(placedCard, termCatalog);
    const entry = venue ? externalEntryForCard(placedCard, 0, { day, start }, venue)
      : isMappedRoom(roomId) ? roomEntryForCard(placedCard, 0, { day, start }, roomId) : undefined;
    if (problem || !entry) throw new Error(`Invalid prototype class ${card.id}. ${problem || `Venue or duration is missing for ${roomId}.`}`);
    cards.push(placedCard);
    entries.push(entry);
  }

  for (const { subjectId, sectionId, instructor, meeting, lab } of assignments) {
    const section = termCatalog.sections.find(({ id }) => id === sectionId);
    const offering = resolveClassOffering(termCatalog, subjectId, sectionId, "schedule");
    if (!section || offering.status !== "eligible" || !instructorNames.includes(instructor)) {
      throw new Error(`Invalid prototype class assignment ${subjectId} / ${sectionId} / ${instructor}.`);
    }
    const { subject } = offering;
    const facultyId = catalog.faculty.find(({ name }) => name === instructor)?.id ?? "";
    const id = `sample-class-${sectionId}-${subjectCodeKey(subject.code)}`;
    const lecture: PreviewCard = {
      id, mode: "schedule", subjectId, subject: subject.name, label: subject.code, instructor, sectionId,
      section: section.name, students: section.students, parts: [subject.minutes], externalSubject: subject.external,
      components: { faculty: facultyId, subject: subjectId, section: sectionId },
      manualFields: facultyId ? [] : ["faculty"],
      requiredLabComponentIds: subject.labComponentId ? [subject.labComponentId] : undefined,
    };
    if (!!lab !== !!subject.labComponentId) throw new Error(`Lab assignment does not match ${subject.code}.`);
    addMeeting(lecture, meeting);

    if (lab && subject.labComponentId) {
      const component = resolveClassOffering(termCatalog, subject.labComponentId, sectionId, "schedule");
      if (component.status !== "eligible") throw new Error(component.reason);
      const labId = `${id}-lab-1`;
      addMeeting({
        ...lecture, id: labId, subject: component.subject.name, label: component.subject.code, students: null,
        parts: [component.subject.minutes], componentId: component.subject.id, requiredLabComponentIds: undefined,
        lab: { lectureId: id, baseSection: section.name, groupId: labId },
      }, lab);
    }
  }

  return { cards, entries };
}
